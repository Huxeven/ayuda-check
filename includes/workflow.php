<?php
/**
 * Application workflow: official validation runs, the 100% compliance rule,
 * FCFS queue entry, strict FCFS human verification and final results.
 *
 * Every state change happens inside a database transaction with row locks,
 * so concurrent submissions and verifications cannot corrupt the queue.
 */
declare(strict_types=1);

const EDITABLE_STATUSES = ['draft', 'needs_correction'];

/* ------------------------------------------------------------ loaders */

function find_program(int $id): ?array
{
    return q_one(
        'SELECT p.*, e.full_name AS encoded_by_name, a.full_name AS approved_by_name
           FROM programs p
           JOIN users e ON e.user_id = p.encoded_by
           LEFT JOIN users a ON a.user_id = p.approved_by
          WHERE p.program_id = ?',
        [$id]
    );
}

function program_criteria(int $programId): array
{
    return q_all('SELECT * FROM eligibility_criteria WHERE program_id = ? ORDER BY sort_order, criteria_id', [$programId]);
}

function program_documents(int $programId): array
{
    return q_all('SELECT * FROM required_documents WHERE program_id = ? ORDER BY sort_order, req_doc_id', [$programId]);
}

function find_application(int $id): ?array
{
    return q_one(
        'SELECT a.*, p.title AS program_title, p.amount AS program_amount, p.start_date, p.end_date,
                p.status AS program_status, p.slots, p.residency_requirement, u.full_name AS resident_name, u.username AS resident_username,
                q.queue_no, q.queued_at
           FROM applications a
           JOIN programs p ON p.program_id = a.program_id
           JOIN users u ON u.user_id = a.resident_id
           LEFT JOIN fcfs_queue q ON q.application_id = a.application_id
          WHERE a.application_id = ?',
        [$id]
    );
}

/** application_documents rows keyed by req_doc_id */
function application_documents(int $appId): array
{
    $out = [];
    foreach (q_all('SELECT * FROM application_documents WHERE application_id = ?', [$appId]) as $d) {
        $out[(int)$d['req_doc_id']] = $d;
    }
    return $out;
}

/** Latest recorded validation run for an application. */
function latest_validation(int $appId): array
{
    $run = (int)q_val('SELECT MAX(run_no) FROM validation_results WHERE application_id = ?', [$appId]);
    if ($run === 0) {
        return ['run_no' => 0, 'checks' => []];
    }
    return [
        'run_no' => $run,
        'checks' => q_all('SELECT * FROM validation_results WHERE application_id = ? AND run_no = ? ORDER BY check_type, result_id', [$appId, $run]),
    ];
}

function application_is_editable(array $app): bool
{
    $period = program_period_state(['start_date' => $app['start_date'], 'end_date' => $app['end_date']]);
    return in_array($app['status'], EDITABLE_STATUSES, true) && $period === 'open' && $app['program_status'] === 'published';
}

/** Close drafts/incomplete applications whose application period has ended. */
function expire_overdue_applications(): void
{
    q(
        "UPDATE applications SET status = 'closed_incomplete', updated_at = ?
          WHERE status IN ('draft', 'needs_correction')
            AND program_id IN (SELECT program_id FROM programs WHERE end_date IS NOT NULL AND end_date < ?)",
        [now(), today()]
    );
}

/** Preview of the automated checks without recording a run (used while uploading). */
function validation_preview(array $app): array
{
    $pid = (int)$app['program_id'];
    return Validator::evaluate($app, program_criteria($pid), program_documents($pid), application_documents((int)$app['application_id']), null, (string)($app['residency_requirement'] ?? 'none'));
}

/* ---------------------------------------------------- official run */

/**
 * Run the official automated validation for a resident's application.
 * - Records the checks in validation_results (new run number).
 * - 100% (passed === total) => enters the FCFS queue, timestamped at the
 *   moment full compliance is FIRST achieved.
 * - Below 100% => stays out of the queue as "needs correction".
 *
 * @return array{status:string, passed:int, total:int, pct:float, queue_no:?int}
 */
function submit_for_validation(int $appId, int $residentId): array
{
    return tx(function () use ($appId, $residentId) {
        $app = q_one('SELECT * FROM applications WHERE application_id = ?' . DB::forUpdate(), [$appId]);
        if (!$app || (int)$app['resident_id'] !== $residentId) {
            throw new DomainException('Application not found.');
        }
        if (!in_array($app['status'], EDITABLE_STATUSES, true)) {
            throw new DomainException('This application was already submitted and can no longer be changed.');
        }
        $program = q_one('SELECT * FROM programs WHERE program_id = ?', [(int)$app['program_id']]);
        if (!$program || $program['status'] !== 'published' || program_period_state($program) !== 'open') {
            throw new DomainException('The application period for this program is not open.');
        }

        $pid = (int)$program['program_id'];
        $result = Validator::evaluate($app, program_criteria($pid), program_documents($pid), application_documents($appId), null, (string)($program['residency_requirement'] ?? 'none'));
        $runNo = (int)$app['validation_runs'] + 1;
        $ts = now();

        foreach ($result['checks'] as $c) {
            q(
                'INSERT INTO validation_results
                    (application_id, run_no, check_type, criteria_id, req_doc_id, requirement_label, expected_value,
                     found_value, ocr_confidence, result_status, passed, remarks, checked_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $appId, $runNo, $c['check_type'], $c['criteria_id'], $c['req_doc_id'],
                    str_limit($c['label'], 150), str_limit((string)$c['expected'], 150), $c['found'],
                    $c['confidence'], $c['status'], $c['passed'] ? 1 : 0, $c['remarks'], $ts,
                ]
            );
        }

        $isFull = $result['full'];
        $compliantAt = $app['compliant_at'] ?: ($isFull ? $ts : null);
        $status = $isFull ? 'in_queue' : 'needs_correction';
        q(
            'UPDATE applications
                SET status = ?, compliance_pct = ?, passed_checks = ?, total_checks = ?, validation_runs = ?,
                    submitted_at = COALESCE(submitted_at, ?), last_validated_at = ?, compliant_at = ?, updated_at = ?
              WHERE application_id = ?',
            [$status, $result['pct'], $result['passed'], $result['total'], $runNo, $ts, $ts, $compliantAt, $ts, $appId]
        );

        $queueNo = null;
        if ($isFull) {
            $queueNo = enter_fcfs_queue($appId, $pid, $compliantAt);
            notify(
                $residentId,
                'Application entered the FCFS queue',
                'Your application ' . $app['reference_no'] . ' passed all automated checks (100%) and is No. ' . $queueNo . ' in the verification queue.',
                'resident/application.php?id=' . $appId,
                'success'
            );
            notify_role('secretary', 'New application in the FCFS queue', $app['first_name'] . ' ' . $app['last_name'] . ' entered the queue as No. ' . $queueNo . '.', 'secretary/queue.php', 'info');
        } else {
            notify(
                $residentId,
                'Application needs correction',
                'Your application ' . $app['reference_no'] . ' satisfied ' . $result['passed'] . ' of ' . $result['total'] . ' requirements. Correct the flagged items before ' . fmt_date($program['end_date']) . '.',
                'resident/application.php?id=' . $appId,
                'warning'
            );
        }

        log_activity('validation_run', 'application', $appId, "run {$runNo}: {$result['passed']}/{$result['total']} (" . pct($result['pct']) . ')' . ($queueNo ? " -> queue #{$queueNo}" : ''));

        return ['status' => $status, 'passed' => $result['passed'], 'total' => $result['total'], 'pct' => $result['pct'], 'queue_no' => $queueNo];
    });
}

/**
 * Append an application to the FCFS queue. Must run inside a transaction.
 * The counter row lock serializes queue numbering across concurrent requests.
 */
function enter_fcfs_queue(int $appId, int $programId, string $compliantAt): int
{
    $counter = q_one("SELECT value FROM counters WHERE name = 'fcfs_queue'" . DB::forUpdate());
    if (!$counter) {
        throw new RuntimeException('Queue counter is missing. Re-import the database.');
    }
    $existing = q_val('SELECT queue_no FROM fcfs_queue WHERE application_id = ?', [$appId]);
    if ($existing !== null) {
        return (int)$existing; // duplicate entry prevented
    }
    $next = (int)$counter['value'] + 1;
    q("UPDATE counters SET value = ? WHERE name = 'fcfs_queue'", [$next]);
    q(
        'INSERT INTO fcfs_queue (application_id, program_id, queue_no, queued_at) VALUES (?, ?, ?, ?)',
        [$appId, $programId, $next, $compliantAt]
    );
    log_activity('queue_entry', 'application', $appId, "queue #{$next} at {$compliantAt}");
    return $next;
}

/* --------------------------------------------------------- the queue */

/** Waiting (unverified) queue entries in strict FCFS order. */
function queue_waiting(?int $limit = null): array
{
    $sql = 'SELECT q.queue_no, q.queued_at, a.*, p.title AS program_title
              FROM fcfs_queue q
              JOIN applications a ON a.application_id = q.application_id
              JOIN programs p ON p.program_id = q.program_id
              LEFT JOIN verifications v ON v.application_id = q.application_id
             WHERE v.verification_id IS NULL
             ORDER BY q.queue_no ASC';
    if ($limit !== null) {
        $sql .= ' LIMIT ' . max(1, $limit);
    }
    return q_all($sql);
}

function queue_head(): ?array
{
    return queue_waiting(1)[0] ?? null;
}

function queue_position(int $appId): ?int
{
    $no = q_val('SELECT queue_no FROM fcfs_queue WHERE application_id = ?', [$appId]);
    if ($no === null) {
        return null;
    }
    if (q_val('SELECT verification_id FROM verifications WHERE application_id = ?', [$appId]) !== null) {
        return null;
    }
    return (int)q_val(
        'SELECT COUNT(*) FROM fcfs_queue q LEFT JOIN verifications v ON v.application_id = q.application_id
          WHERE v.verification_id IS NULL AND q.queue_no <= ?',
        [(int)$no]
    );
}

/* --------------------------------------------------- verification */

/**
 * Record the Secretary's human verification for the application at the
 * head of the FCFS queue. Any other application is rejected (no bypass).
 * The final result follows automatically: endorsed => Approved while the
 * program still has beneficiary slots, otherwise Waitlisted.
 */
function verify_application(int $appId, int $secretaryId, string $decision, string $remarks, string $recommendation, ?array $residency = null, bool $namesConfirmed = false): array
{
    if (!in_array($decision, ['endorsed', 'not_endorsed'], true)) {
        throw new DomainException('Choose a verification decision.');
    }
    if (mb_strlen(trim($remarks)) < 5) {
        throw new DomainException('Write verification remarks (at least 5 characters).');
    }

    return tx(function () use ($appId, $secretaryId, $decision, $remarks, $recommendation, $residency, $namesConfirmed) {
        // Serialize all queue operations
        q_one("SELECT value FROM counters WHERE name = 'fcfs_queue'" . DB::forUpdate());

        $head = q_one(
            'SELECT q.application_id, q.queue_no
               FROM fcfs_queue q
               LEFT JOIN verifications v ON v.application_id = q.application_id
              WHERE v.verification_id IS NULL
              ORDER BY q.queue_no ASC
              LIMIT 1'
        );
        if (!$head) {
            throw new DomainException('The FCFS queue is empty.');
        }
        if ((int)$head['application_id'] !== $appId) {
            log_activity('fcfs_bypass_blocked', 'application', $appId, 'attempted while head is #' . $head['queue_no']);
            throw new DomainException('Only Queue No. ' . $head['queue_no'] . ' can be verified now. FCFS order cannot be bypassed.');
        }

        $app = q_one('SELECT * FROM applications WHERE application_id = ?' . DB::forUpdate(), [$appId]);
        if (!$app || $app['status'] !== 'in_queue') {
            throw new DomainException('This application is not waiting for verification.');
        }
        $program = q_one('SELECT * FROM programs WHERE program_id = ?' . DB::forUpdate(), [(int)$app['program_id']]);

        // Residency is verified by a person, never by OCR alone
        $mode = (string)($program['residency_requirement'] ?? 'none');
        $resResult = (string)($residency['result'] ?? '');
        if ($mode !== 'none') {
            if (!in_array($resResult, ['verified', 'not_verified'], true)) {
                throw new DomainException('Record the residency verification result.');
            }
            if ($decision === 'endorsed' && $resResult !== 'verified') {
                throw new DomainException('Residency must be verified before the application can be endorsed.');
            }
        }

        // Possible name matches are never confirmed automatically: the Secretary does it
        $flagged = flagged_name_checks($appId);
        if ($flagged && $decision === 'endorsed' && !$namesConfirmed) {
            throw new DomainException('Confirm the flagged names and details against the original documents before endorsing.');
        }

        $finalResult = 'not_approved';
        $status = 'not_endorsed';
        if ($decision === 'endorsed') {
            $approved = (int)q_val("SELECT COUNT(*) FROM applications WHERE program_id = ? AND final_result = 'approved'", [(int)$program['program_id']]);
            $hasSlot = $program['slots'] === null || $approved < (int)$program['slots'];
            $finalResult = $hasSlot ? 'approved' : 'waitlisted';
            $status = $finalResult;
        }

        $ts = now();
        q(
            'INSERT INTO verifications (application_id, secretary_id, queue_no, decision, remarks, recommendation, final_result, verified_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$appId, $secretaryId, (int)$head['queue_no'], $decision, str_limit(trim($remarks), 2000), trim($recommendation) !== '' ? str_limit(trim($recommendation), 2000) : null, $finalResult, $ts]
        );
        q(
            'UPDATE applications SET status = ?, final_result = ?, result_at = ?, updated_at = ? WHERE application_id = ?',
            [$status, $finalResult, $ts, $ts, $appId]
        );
        if ($flagged) {
            log_activity($namesConfirmed ? 'names_confirmed' : 'names_flagged_not_endorsed', 'application', $appId,
                str_limit('Flagged name or details on ' . implode(', ', array_column($flagged, 'requirement_label')) . ($namesConfirmed ? ': confirmed by the Secretary against the originals.' : ': application not endorsed.'), 500));
        }
        if ($mode !== 'none') {
            $proofs = array_values(array_filter(program_documents((int)$program['program_id']), fn($d) => (int)$d['is_residency_proof'] === 1));
            q(
                'INSERT INTO residency_verifications (application_id, declared_address, declared_barangay, declared_municipality, declared_province,
                    coverage_result, ocr_evidence, document_reviewed, result, remarks, verified_by, verified_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $appId, str_limit(declared_address($app) ?: '—', 255), $app['barangay'], $app['municipality'], $app['province'],
                    address_in_coverage($app['barangay'], $app['municipality'], $app['province']) ? 'within' : 'outside',
                    residency_ocr_evidence($app, $proofs), $proofs ? str_limit(implode(', ', array_column($proofs, 'document_name')), 150) : null,
                    $resResult, trim((string)($residency['remarks'] ?? '')) ?: null, $secretaryId, $ts,
                ]
            );
            log_activity('residency_' . $resResult, 'application', $appId);
        }

        $resultText = match ($finalResult) {
            'approved'   => 'Your application was verified and endorsed. You are included in the final beneficiary list of ' . $program['title'] . '.',
            'waitlisted' => 'Your application was verified and endorsed, but all ' . (int)$program['slots'] . ' beneficiary slots of ' . $program['title'] . ' were already filled in FCFS order. You are waitlisted.',
            default      => 'Your application was reviewed by the Barangay Secretary and was not endorsed. Remarks: ' . trim($remarks),
        };
        notify((int)$app['resident_id'], 'Final result: ' . ucfirst(str_replace('_', ' ', $finalResult)), $resultText, 'resident/application.php?id=' . $appId, $finalResult === 'approved' ? 'success' : ($finalResult === 'waitlisted' ? 'warning' : 'danger'));
        if ($decision === 'endorsed') {
            notify_role('captain', 'Application endorsed', $app['first_name'] . ' ' . $app['last_name'] . ' (Queue No. ' . $head['queue_no'] . ') was endorsed for ' . $program['title'] . '.', 'captain/results.php', 'info');
        }
        log_activity('verification', 'application', $appId, "queue #{$head['queue_no']}: {$decision} -> {$finalResult}");

        return ['final_result' => $finalResult, 'queue_no' => (int)$head['queue_no']];
    });
}

/* -------------------------------------------------- program workflow */

function program_submit_problems(array $p, array $criteria, array $docs): array
{
    $errors = [];
    if (trim((string)$p['title']) === '') {
        $errors[] = 'Enter the program title.';
    }
    if (trim((string)$p['description']) === '') {
        $errors[] = 'Enter the program description.';
    }
    if ((float)$p['amount'] <= 0) {
        $errors[] = 'Enter an assistance amount greater than zero.';
    }
    if (empty($p['start_date']) || empty($p['end_date'])) {
        $errors[] = 'Set the application start and end dates.';
    } elseif ($p['end_date'] < $p['start_date']) {
        $errors[] = 'The application end date must be on or after the start date.';
    } elseif ($p['end_date'] < today()) {
        $errors[] = 'The application end date has already passed.';
    }
    if (count($docs) === 0) {
        $errors[] = 'Add at least one required document.';
    }
    $mode = (string)($p['residency_requirement'] ?? 'none');
    if ($mode !== 'none' && !org_configured()) {
        $errors[] = 'Residency is required, but the service coverage is not set yet (Organization Settings).';
    }
    if ($mode === 'document' && !array_filter($docs, fn($d) => !empty($d['is_residency_proof']))) {
        $errors[] = 'Mark at least one document as Residency proof.';
    }
    return $errors;
}

function next_reference_no(int $appId): string
{
    return sprintf('AC-%s-%05d', date('Y'), $appId);
}

/** OCR lines from the residency-proof documents that mention the declared barangay or municipality. */
function residency_ocr_evidence(array $app, array $proofDocs): ?string
{
    $docs = application_documents((int)$app['application_id']);
    $needles = array_filter([place_norm($app['barangay'] ?? ''), place_norm($app['municipality'] ?? '')]);
    $hits = [];
    foreach ($proofDocs as $rd) {
        $d = $docs[(int)$rd['req_doc_id']] ?? null;
        if (!$d || $d['ocr_status'] !== 'completed') continue;
        foreach (preg_split('/\n/', (string)$d['ocr_text']) ?: [] as $line) {
            $n = norm_text($line);
            foreach ($needles as $nd) {
                if ($nd !== '' && Validator::fuzzyFind($n, $nd, (float)config('validation.fuzzy_threshold', 0.8))['found']) {
                    $hits[] = trim($line);
                    break;
                }
            }
            if (count($hits) >= 2) break 2;
        }
    }
    return $hits ? str_limit(implode(' | ', array_unique($hits)), 255) : null;
}
