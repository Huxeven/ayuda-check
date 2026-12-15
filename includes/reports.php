<?php
/**
 * Report definitions. Every report is generated from live MySQL records.
 */
declare(strict_types=1);

function report_types(): array
{
    return [
        'summary'       => ['Application summary', 'Totals per program: submitted, compliant, incomplete and final results.', 'bar-chart'],
        'compliance'    => ['Compliance results', 'Automated validation outcome per application.', 'scan-text'],
        'fcfs'          => ['FCFS processing order', 'Queue order with the time each application reached 100%.', 'list-ordered'],
        'verifications' => ['Verification records', 'Secretary decisions and remarks in queue order.', 'user-check'],
        'endorsements'  => ['Endorsement records', 'Endorsed applications with recommendations.', 'badge-check'],
        'results'       => ['Final application results', 'Approved, waitlisted, not endorsed and closed applications.', 'clipboard-check'],
        'beneficiaries' => ['Final beneficiary list', 'Approved beneficiaries per program, in FCFS order.', 'award'],
    ];
}

function report_filters_from_request(): array
{
    $from = (string)input('from');
    $to = (string)input('to');
    return [
        'program' => input_int('program'),
        'from' => valid_date($from) ? $from : '',
        'to' => valid_date($to) ? $to : '',
        'q' => str_limit((string)input('q'), 80),
    ];
}

/**
 * @return array{title:string, description:string, columns:array<int,array{0:string,1:float,2?:string}>, rows:array<int,array>, totals:array<string,string|int>, date_basis:string}
 */
function build_report(string $type, array $f): array
{
    $types = report_types();
    if (!isset($types[$type])) {
        $type = 'summary';
    }
    [$title, $description] = $types[$type];

    $dateCol = match ($type) {
        'summary' => 'a.submitted_at',
        'compliance' => 'a.last_validated_at',
        'fcfs' => 'q.queued_at',
        'verifications', 'endorsements', 'beneficiaries' => 'v.verified_at',
        default => 'COALESCE(a.result_at, a.updated_at)',
    };
    $dateBasis = match ($type) {
        'summary' => 'submission date',
        'compliance' => 'last validation date',
        'fcfs' => 'date reached 100%',
        'results' => 'result date',
        default => 'verification date',
    };
    $where = ['1=1'];
    $params = [];
    if ($f['program']) { $where[] = 'a.program_id = ?'; $params[] = (int)$f['program']; }
    if ($f['from']) { $where[] = "$dateCol >= ?"; $params[] = $f['from'] . ' 00:00:00'; }
    if ($f['to']) { $where[] = "$dateCol <= ?"; $params[] = $f['to'] . ' 23:59:59'; }
    if ($f['q'] !== '') { $where[] = '(a.first_name LIKE ? OR a.last_name LIKE ? OR a.reference_no LIKE ?)'; array_push($params, "%{$f['q']}%", "%{$f['q']}%", "%{$f['q']}%"); }

    $base = 'FROM applications a JOIN programs p ON p.program_id = a.program_id
             LEFT JOIN fcfs_queue q ON q.application_id = a.application_id
             LEFT JOIN verifications v ON v.application_id = a.application_id
             LEFT JOIN users s ON s.user_id = v.secretary_id';
    $name = fn(array $r) => full_name_of($r);
    $rows = [];
    $columns = [];
    $totals = [];

    switch ($type) {
        case 'summary':
            $where[] = 'a.submitted_at IS NOT NULL';
            $data = q_all(
                "SELECT p.title, COUNT(*) AS total,
                        SUM(CASE WHEN q.queue_id IS NOT NULL THEN 1 ELSE 0 END) AS compliant,
                        SUM(CASE WHEN q.queue_id IS NULL THEN 1 ELSE 0 END) AS incomplete,
                        SUM(CASE WHEN a.status = 'in_queue' THEN 1 ELSE 0 END) AS queued,
                        SUM(CASE WHEN v.verification_id IS NOT NULL THEN 1 ELSE 0 END) AS verified,
                        SUM(CASE WHEN v.decision = 'endorsed' THEN 1 ELSE 0 END) AS endorsed,
                        SUM(CASE WHEN a.final_result = 'approved' THEN 1 ELSE 0 END) AS approved,
                        SUM(CASE WHEN a.final_result = 'waitlisted' THEN 1 ELSE 0 END) AS waitlisted,
                        SUM(CASE WHEN a.final_result = 'not_approved' THEN 1 ELSE 0 END) AS not_approved,
                        SUM(CASE WHEN a.final_result = 'approved' THEN p.amount ELSE 0 END) AS amount
                 $base WHERE " . implode(' AND ', $where) . ' GROUP BY p.program_id, p.title ORDER BY p.title',
                $params
            );
            $columns = [['Program', 3.2], ['Total', 1, 'r'], ['100% compliant', 1.3, 'r'], ['Incomplete', 1.1, 'r'], ['In queue', 1, 'r'], ['Verified', 1, 'r'], ['Endorsed', 1, 'r'], ['Approved', 1, 'r'], ['Waitlisted', 1, 'r'], ['Not approved', 1.2, 'r'], ['Amount approved', 1.6, 'r']];
            $sum = array_fill_keys(['total', 'compliant', 'incomplete', 'queued', 'verified', 'endorsed', 'approved', 'waitlisted', 'not_approved', 'amount'], 0);
            foreach ($data as $r) {
                foreach ($sum as $k => $_) $sum[$k] += (float)$r[$k];
                $rows[] = [$r['title'], (int)$r['total'], (int)$r['compliant'], (int)$r['incomplete'], (int)$r['queued'], (int)$r['verified'], (int)$r['endorsed'], (int)$r['approved'], (int)$r['waitlisted'], (int)$r['not_approved'], money($r['amount'])];
            }
            if ($data) {
                $rows[] = ['All programs', (int)$sum['total'], (int)$sum['compliant'], (int)$sum['incomplete'], (int)$sum['queued'], (int)$sum['verified'], (int)$sum['endorsed'], (int)$sum['approved'], (int)$sum['waitlisted'], (int)$sum['not_approved'], money($sum['amount'])];
            }
            $totals = ['Total applications' => (int)$sum['total'], 'Compliant (100%)' => (int)$sum['compliant'], 'Incomplete' => (int)$sum['incomplete'], 'Approved' => (int)$sum['approved']];
            break;

        case 'compliance':
            $where[] = 'a.submitted_at IS NOT NULL';
            $data = q_all("SELECT a.*, p.title AS program_title, q.queue_no $base WHERE " . implode(' AND ', $where) . ' ORDER BY a.last_validated_at DESC', $params);
            $columns = [['Reference', 1.4], ['Applicant', 2.2], ['Program', 2.6], ['Passed', 0.9, 'r'], ['Compliance', 1.1, 'r'], ['Runs', 0.7, 'r'], ['FCFS queue', 1.2], ['Last validated', 1.9], ['Status', 1.7]];
            foreach ($data as $r) {
                $rows[] = [$r['reference_no'], $name($r), $r['program_title'], $r['passed_checks'] . '/' . $r['total_checks'], pct($r['compliance_pct']), (int)$r['validation_runs'], $r['queue_no'] ? 'No. ' . $r['queue_no'] : 'Not in queue', fmt_datetime($r['last_validated_at']), app_status_meta($r['status'])[0]];
            }
            $full = count(array_filter($data, fn($r) => (int)$r['passed_checks'] === (int)$r['total_checks'] && (int)$r['total_checks'] > 0));
            $totals = ['Applications' => count($data), 'Exactly 100%' => $full, 'Below 100%' => count($data) - $full];
            break;

        case 'fcfs':
            $where[] = 'q.queue_id IS NOT NULL';
            $data = q_all("SELECT a.*, p.title AS program_title, q.queue_no, q.queued_at, v.decision, v.final_result, v.verified_at $base WHERE " . implode(' AND ', $where) . ' ORDER BY q.queue_no ASC', $params);
            $columns = [['Queue no.', 0.9, 'r'], ['Applicant', 2.3], ['Reference', 1.4], ['Program', 2.6], ['Reached 100% at', 1.9], ['Verification', 1.7], ['Verified at', 1.9]];
            foreach ($data as $r) {
                $rows[] = [(int)$r['queue_no'], $name($r), $r['reference_no'], $r['program_title'], fmt_datetime($r['queued_at']), $r['decision'] ? decision_label($r['decision']) : 'Waiting', $r['verified_at'] ? fmt_datetime($r['verified_at']) : '—'];
            }
            $totals = ['Queue entries' => count($data), 'Verified' => count(array_filter($data, fn($r) => $r['decision'])), 'Waiting' => count(array_filter($data, fn($r) => !$r['decision']))];
            break;

        case 'verifications':
        case 'endorsements':
            $where[] = 'v.verification_id IS NOT NULL';
            if ($type === 'endorsements') $where[] = "v.decision = 'endorsed'";
            $data = q_all("SELECT a.*, p.title AS program_title, v.*, s.full_name AS secretary_name $base WHERE " . implode(' AND ', $where) . ' ORDER BY v.queue_no ASC', $params);
            if ($type === 'verifications') {
                $columns = [['Queue no.', 0.9, 'r'], ['Applicant', 2.1], ['Program', 2.3], ['Decision', 1.7], ['Final result', 1.2], ['Remarks', 3.6], ['Verified by', 1.6], ['Verified at', 1.8]];
                foreach ($data as $r) {
                    $rows[] = [(int)$r['queue_no'], $name($r), $r['program_title'], decision_label($r['decision']), ucfirst(str_replace('_', ' ', $r['final_result'])), $r['remarks'], $r['secretary_name'], fmt_datetime($r['verified_at'])];
                }
                $totals = ['Verifications' => count($data), 'Endorsed' => count(array_filter($data, fn($r) => $r['decision'] === 'endorsed')), 'Not endorsed' => count(array_filter($data, fn($r) => $r['decision'] !== 'endorsed'))];
            } else {
                $columns = [['Queue no.', 0.9, 'r'], ['Applicant', 2.1], ['Program', 2.3], ['Recommendation', 3.4], ['Final result', 1.2], ['Endorsed by', 1.6], ['Endorsed on', 1.8]];
                foreach ($data as $r) {
                    $rows[] = [(int)$r['queue_no'], $name($r), $r['program_title'], $r['recommendation'] ?: $r['remarks'], ucfirst($r['final_result']), $r['secretary_name'], fmt_datetime($r['verified_at'])];
                }
                $totals = ['Endorsements' => count($data), 'Approved' => count(array_filter($data, fn($r) => $r['final_result'] === 'approved')), 'Waitlisted' => count(array_filter($data, fn($r) => $r['final_result'] === 'waitlisted'))];
            }
            break;

        case 'results':
            $where[] = "a.status IN ('approved','waitlisted','not_endorsed','closed_incomplete')";
            $data = q_all("SELECT a.*, p.title AS program_title, p.amount, q.queue_no $base WHERE " . implode(' AND ', $where) . ' ORDER BY p.title, CASE WHEN q.queue_no IS NULL THEN 1 ELSE 0 END, q.queue_no', $params);
            $columns = [['Reference', 1.4], ['Applicant', 2.3], ['Program', 2.6], ['Queue no.', 0.9, 'r'], ['Compliance', 1.1, 'r'], ['Final result', 1.8], ['Amount', 1.2, 'r'], ['Result date', 1.8]];
            foreach ($data as $r) {
                $rows[] = [$r['reference_no'], $name($r), $r['program_title'], $r['queue_no'] ? (int)$r['queue_no'] : '—', pct($r['compliance_pct']), app_status_meta($r['status'])[0], $r['status'] === 'approved' ? money($r['amount']) : '—', fmt_datetime($r['result_at'] ?: $r['updated_at'])];
            }
            $totals = ['Finished applications' => count($data), 'Approved' => count(array_filter($data, fn($r) => $r['status'] === 'approved')), 'Waitlisted' => count(array_filter($data, fn($r) => $r['status'] === 'waitlisted')), 'Not endorsed' => count(array_filter($data, fn($r) => $r['status'] === 'not_endorsed')), 'Closed incomplete' => count(array_filter($data, fn($r) => $r['status'] === 'closed_incomplete'))];
            break;

        case 'beneficiaries':
            $where[] = "a.final_result = 'approved'";
            $data = q_all("SELECT a.*, p.title AS program_title, p.amount, v.queue_no, v.verified_at, s.full_name AS secretary_name $base WHERE " . implode(' AND ', $where) . ' ORDER BY p.title, v.queue_no', $params);
            $columns = [['No.', 0.6, 'r'], ['Queue no.', 0.9, 'r'], ['Beneficiary', 2.4], ['Reference', 1.4], ['Program', 2.6], ['Address', 2.4], ['Amount', 1.2, 'r'], ['Endorsed on', 1.4], ['Signature', 1.6]];
            $amount = 0.0;
            foreach ($data as $i => $r) {
                $amount += (float)$r['amount'];
                $rows[] = [$i + 1, (int)$r['queue_no'], $name($r), $r['reference_no'], $r['program_title'], $r['address'] . ', ' . $r['barangay'], money($r['amount']), fmt_date($r['verified_at']), ''];
            }
            $totals = ['Beneficiaries' => count($data), 'Total amount' => money($amount)];
            break;
    }

    return ['type' => $type, 'title' => $title, 'description' => $description, 'columns' => $columns, 'rows' => $rows, 'totals' => $totals, 'date_basis' => $dateBasis];
}

function report_filter_text(array $f): string
{
    $parts = [];
    $parts[] = $f['program'] ? 'Program: ' . (q_val('SELECT title FROM programs WHERE program_id = ?', [(int)$f['program']]) ?? '—') : 'All programs';
    if ($f['from'] || $f['to']) {
        $parts[] = 'Period: ' . ($f['from'] ? fmt_date($f['from']) : 'start') . ' to ' . ($f['to'] ? fmt_date($f['to']) : 'today');
    }
    if ($f['q'] !== '') {
        $parts[] = 'Search: "' . $f['q'] . '"';
    }
    return implode('; ', $parts);
}

function report_pdf(array $r, array $f, array $user): string
{
    $pdf = new SimplePdf();
    $m = 34.0;
    $tw = $pdf->w - 2 * $m;
    $weights = array_sum(array_map(fn($c) => $c[1], $r['columns']));
    $widths = array_map(fn($c) => $tw * $c[1] / $weights, $r['columns']);
    $green = [7, 92, 69];
    $muted = [100, 111, 106];
    $fs = 8.0;

    $header = function () use ($pdf, $m, $tw, $r, $f, $user, $green, $muted) {
        $pdf->addPage();
        $pdf->rect($m, 28, 4, 30, $green);
        $pdf->text($m + 12, 40, 'AYUDA-CHECK', 13, true, $green);
        $pdf->text($m + 12, 54, 'Automated Cash Assistance Eligibility Checker', 8, false, $muted);
        $pdf->textRight($m + $tw, 40, org_report_line(), 9, true);
        $pdf->textRight($m + $tw, 54, 'Generated ' . fmt_datetime(now()) . ' by ' . $user['full_name'], 8, false, $muted);
        $pdf->text($m, 84, $r['title'], 15, true);
        $pdf->text($m, 99, report_filter_text($f) . ' (dates by ' . $r['date_basis'] . ')', 8.5, false, $muted);
        $pdf->line($m, 108, $m + $tw, 108, [206, 216, 211], 0.8);
        $pdf->textRight($m + $tw, $pdf->h - 18, 'Page {PAGE} of {PAGES}', 8, false, $muted);
        $pdf->text($m, $pdf->h - 18, 'Generated from AYUDA-CHECK records. OCR results assist validation only; final results follow human verification.', 7.5, false, $muted);
    };
    $tableHead = function (float $y) use ($pdf, $m, $tw, $r, $widths, $fs) {
        $pdf->rect($m, $y, $tw, 20, [238, 245, 241]);
        $x = $m;
        foreach ($r['columns'] as $i => $c) {
            $label = $pdf->wrap($c[0], $widths[$i] - 8, $fs, true, 1)[0];
            if (($c[2] ?? '') === 'r') $pdf->textRight($x + $widths[$i] - 5, $y + 13, $label, $fs, true, [70, 82, 77]);
            else $pdf->text($x + 5, $y + 13, $label, $fs, true, [70, 82, 77]);
            $x += $widths[$i];
        }
        return $y + 20;
    };

    $header();
    $y = 122.0;
    if ($r['totals']) {
        $x = $m;
        foreach ($r['totals'] as $k => $v) {
            $label = $k . ': ';
            $pdf->text($x, $y, $label, 9, false, $muted);
            $lw = $pdf->textWidth($label, 9);
            $pdf->text($x + $lw, $y, (string)$v, 9, true);
            $x += $lw + $pdf->textWidth((string)$v, 9, true) + 22;
        }
        $y += 14;
    }
    $y = $tableHead($y);
    if (!$r['rows']) {
        $pdf->text($m + 5, $y + 18, 'No records match the selected filters.', 9, false, $muted);
    }
    foreach ($r['rows'] as $ri => $row) {
        $cells = [];
        $lines = 1;
        foreach ($row as $i => $val) {
            $cells[$i] = $pdf->wrap((string)$val, $widths[$i] - 10, $fs, false, 3);
            $lines = max($lines, count($cells[$i]));
        }
        $rh = 8 + $lines * 10;
        if ($y + $rh > $pdf->h - 34) {
            $header();
            $y = $tableHead(122.0);
        }
        $isTotal = $r['type'] === 'summary' && $ri === count($r['rows']) - 1;
        if ($ri % 2 === 1 || $isTotal) $pdf->rect($m, $y, $tw, $rh, $isTotal ? [221, 245, 233] : [249, 251, 250]);
        $x = $m;
        foreach ($cells as $i => $cl) {
            foreach ($cl as $li => $txt) {
                $ty = $y + 12 + $li * 10;
                if (($r['columns'][$i][2] ?? '') === 'r') $pdf->textRight($x + $widths[$i] - 5, $ty, $txt, $fs, $isTotal);
                else $pdf->text($x + 5, $ty, $txt, $fs, $isTotal);
            }
            $x += $widths[$i];
        }
        $pdf->line($m, $y + $rh, $m + $tw, $y + $rh, [227, 233, 230], 0.4);
        $y += $rh;
    }
    if ($r['type'] === 'beneficiaries' && $r['rows']) {
        $y = min($y + 50, $pdf->h - 70);
        $pdf->line($m + 20, $y, $m + 220, $y, [120, 130, 125]);
        $pdf->text($m + 20, $y + 12, 'Prepared by: Barangay Secretary', 8.5, false, $muted);
        $pdf->line($m + $tw - 220, $y, $m + $tw - 20, $y, [120, 130, 125]);
        $pdf->text($m + $tw - 220, $y + 12, 'Noted by: Barangay Captain', 8.5, false, $muted);
    }
    return $pdf->output();
}
