<?php
/**
 * Guided application: 1 Program  2 Personal information  3 Requirements (upload + OCR)  4 Application status
 */
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('resident');

$step = max(1, min(4, input_int('step', 1)));
$appId = input_int('id');
$app = null;
if ($appId) {
    $app = find_application($appId);
    if (!$app || (int)$app['resident_id'] !== (int)$user['user_id']) {
        not_found('Application not found.');
    }
}
$programId = $app ? (int)$app['program_id'] : input_int('program');

$openPrograms = array_values(array_filter(
    q_all("SELECT * FROM programs WHERE status = 'published' ORDER BY end_date ASC"),
    fn($p) => program_period_state($p) === 'open'
));
if (!$app && !$programId && $openPrograms) {
    $programId = (int)$openPrograms[0]['program_id'];
}
$program = $programId ? find_program($programId) : null;
if ($program && $program['status'] !== 'published') {
    $program = null; // unapproved programs are never offered
}

// One application per resident per program
if (!$app && $program) {
    $existing = q_val('SELECT application_id FROM applications WHERE resident_id = ? AND program_id = ?', [(int)$user['user_id'], $programId]);
    if ($existing) {
        flash('info', 'You already have an application for this program.');
        redirect('resident/application.php?id=' . (int)$existing);
    }
}
$editable = $app ? application_is_editable($app) : ($program && program_period_state($program) === 'open');
if ($app && in_array($step, [2, 3], true) && !$editable) {
    redirect('resident/application.php?id=' . $appId);
}
if ($step >= 3 && !$app) {
    redirect('resident/apply.php?program=' . $programId . '&step=' . ($program ? 2 : 1));
}

$fields = criteria_fields();
$errors = [];

if (is_post()) {
    verify_csrf();
    $action = (string)input('action');

    if ($action === 'personal') {
        if (!$program || program_period_state($program) !== 'open') {
            flash('error', 'This program is not accepting applications today.');
            redirect('resident/programs.php');
        }
        $d = [
            'first_name' => str_limit((string)input('first_name'), 60),
            'middle_name' => str_limit((string)input('middle_name'), 60),
            'last_name' => str_limit((string)input('last_name'), 60),
            'birthdate' => (string)input('birthdate'),
            'gender' => (string)input('gender'),
            'civil_status' => (string)input('civil_status'),
            'contact_no' => str_limit((string)input('contact_no'), 20),
            'barangay' => str_limit((string)input('barangay'), 100),
            'municipality' => str_limit((string)input('municipality'), 100),
            'province' => str_limit((string)input('province'), 100),
            'address' => str_limit((string)input('address'), 255),
            'monthly_income' => str_replace(',', '', (string)input('monthly_income')),
            'household_size' => (string)input('household_size'),
            'sector' => (string)input('sector', 'None'),
            'employment_status' => (string)input('employment_status'),
        ];
        if ($d['first_name'] === '') $errors['first_name'] = 'Enter your first name.';
        if ($d['last_name'] === '') $errors['last_name'] = 'Enter your last name.';
        if (!valid_date($d['birthdate']) || $d['birthdate'] >= today()) $errors['birthdate'] = 'Enter a valid date of birth.';
        if (!in_array($d['gender'], $fields['gender']['options'], true)) $errors['gender'] = 'Select your gender.';
        if (!in_array($d['civil_status'], $fields['civil_status']['options'], true)) $errors['civil_status'] = 'Select your civil status.';
        if (!preg_match('/^[0-9+\-\s()]{7,20}$/', $d['contact_no'])) $errors['contact_no'] = 'Enter a valid contact number.';
        if ($d['barangay'] === '') $errors['barangay'] = 'Enter your barangay.';
        if ($d['municipality'] === '') $errors['municipality'] = 'Enter your municipality or city.';
        if ($d['province'] === '') $errors['province'] = 'Enter your province.';
        if ($d['address'] === '') $errors['address'] = 'Enter your complete address.';
        if (!is_numeric($d['monthly_income']) || (float)$d['monthly_income'] < 0 || (float)$d['monthly_income'] > 10000000) $errors['monthly_income'] = 'Enter your total monthly household income (0 if none).';
        if (!ctype_digit($d['household_size']) || (int)$d['household_size'] < 1 || (int)$d['household_size'] > 40) $errors['household_size'] = 'Enter the number of household members (1–40).';
        if (!in_array($d['sector'], $fields['sector']['options'], true)) $errors['sector'] = 'Select a sector.';
        if (!in_array($d['employment_status'], $fields['employment_status']['options'], true)) $errors['employment_status'] = 'Select your employment status.';

        if (!$errors) {
            $vals = [
                $d['first_name'], $d['middle_name'] ?: null, $d['last_name'], $d['birthdate'], $d['gender'], $d['civil_status'],
                $d['contact_no'], $d['barangay'], $d['municipality'], $d['province'], $d['address'], (float)$d['monthly_income'], (int)$d['household_size'], $d['sector'], $d['employment_status'],
            ];
            $ts = now();
            if ($app) {
                q('UPDATE applications SET first_name = ?, middle_name = ?, last_name = ?, birthdate = ?, gender = ?, civil_status = ?, contact_no = ?, barangay = ?, municipality = ?, province = ?, address = ?, monthly_income = ?, household_size = ?, sector = ?, employment_status = ?, updated_at = ?
                    WHERE application_id = ? AND status IN (\'draft\', \'needs_correction\')', array_merge($vals, [$ts, $appId]));
                log_activity('application_updated', 'application', $appId, 'personal information');
                redirect('resident/apply.php?id=' . $appId . '&step=3');
            }
            try {
                $newId = tx(function () use ($user, $programId, $vals, $ts) {
                    q('INSERT INTO applications (resident_id, program_id, status, first_name, middle_name, last_name, birthdate, gender, civil_status, contact_no, barangay, municipality, province, address, monthly_income, household_size, sector, employment_status, created_at, updated_at)
                       VALUES (?, ?, \'draft\', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', array_merge([(int)$user['user_id'], $programId], $vals, [$ts, $ts]));
                    $id = last_id();
                    q('UPDATE applications SET reference_no = ? WHERE application_id = ?', [next_reference_no($id), $id]);
                    return $id;
                });
                log_activity('application_created', 'application', $newId);
                redirect('resident/apply.php?id=' . $newId . '&step=3');
            } catch (PDOException $e) {
                if (!is_duplicate_key($e)) throw $e;
                $dup = q_val('SELECT application_id FROM applications WHERE resident_id = ? AND program_id = ?', [(int)$user['user_id'], $programId]);
                flash('info', 'You already have an application for this program.');
                redirect('resident/application.php?id=' . (int)$dup);
            }
        }
        remember_old($d);
        $step = 2;
    }

    if ($action === 'submit' && $app) {
        try {
            $r = submit_for_validation($appId, (int)$user['user_id']);
            flash($r['queue_no'] ? 'success' : 'warning', $r['queue_no']
                ? 'All requirements satisfied. You are No. ' . $r['queue_no'] . ' in the FCFS verification queue.'
                : 'Your application satisfied ' . $r['passed'] . ' of ' . $r['total'] . ' requirements. Correct the flagged items and resubmit.');
            redirect('resident/apply.php?id=' . $appId . '&step=4');
        } catch (DomainException $e) {
            flash('error', $e->getMessage());
            redirect('resident/apply.php?id=' . $appId . '&step=3');
        }
    }
}

// Values for the personal information form
$src = $app ?: [
    'first_name' => $user['first_name'], 'middle_name' => $user['middle_name'], 'last_name' => $user['last_name'],
    'birthdate' => $user['birthdate'], 'gender' => $user['gender'], 'civil_status' => $user['civil_status'],
    'contact_no' => $user['contact_no'], 'barangay' => $user['barangay'] ?: (count(org_coverage()) === 1 ? org_coverage()[0] : ''),
    'municipality' => ($user['municipality'] ?? '') ?: org()['municipality'], 'province' => ($user['province'] ?? '') ?: org()['province'], 'address' => $user['address'],
    'monthly_income' => '', 'household_size' => '', 'sector' => 'None', 'employment_status' => '',
];
$val = function (string $k) use ($src) {
    $o = old($k, null);
    return $o !== null ? $o : ($src[$k] ?? '');
};

$titles = [1 => 'Select a program', 2 => 'Personal information', 3 => 'Upload requirements', 4 => 'Application status'];
page_start([
    'title' => $titles[$step],
    'subtitle' => $program ? $program['title'] . ($app ? ', application ' . $app['reference_no'] : '') : 'Apply for a cash assistance program',
    'active' => 'programs',
]);
?>
<div class="card stepper" aria-label="Application steps">
  <?php foreach ([1 => 'Program', 2 => 'Personal information', 3 => 'Upload requirements', 4 => 'Application status'] as $n => $label):
      $cls = $n < $step ? 'is-done' : ($n === $step ? 'is-current' : ''); ?>
    <div class="step <?= $cls ?>"<?= $n === $step ? ' aria-current="step"' : '' ?>>
      <span class="step-dot"><?= $n < $step ? icon('check', 16) : $n ?></span><span><?= e($label) ?></span>
    </div>
  <?php endforeach; ?>
</div>

<?php if ($step === 1): ?>
  <?php if (!$openPrograms): ?>
    <div class="card"><?= empty_state('No programs are open right now', 'Programs appear here once the Barangay Captain approves them and their application period starts.', 'megaphone', '<a class="btn btn-outline" href="' . e(url('resident/programs.php')) . '">See all programs</a>') ?></div>
  <?php else: ?>
  <div class="card">
    <div class="row-between"><h2>Choose a program</h2><span class="badge badge-success">Open now</span></div>
    <form class="form-grid mt-3" method="get">
      <div class="field span-2"><label for="program">Cash assistance program</label>
        <select class="select" id="program" name="program" data-autosubmit>
          <?php foreach ($openPrograms as $op): ?><option value="<?= (int)$op['program_id'] ?>"<?= (int)$op['program_id'] === $programId ? ' selected' : '' ?>><?= e($op['title']) ?></option><?php endforeach; ?>
        </select></div>
    </form>
    <?php if ($program): $criteria = program_criteria($programId); $docs = program_documents($programId); ?>
      <div class="form-grid mt-2">
        <div class="field"><span class="label">Assistance category</span><input class="input" value="<?= e($program['category']) ?>" readonly></div>
        <div class="field"><span class="label">Assistance amount</span><input class="input" value="<?= e(money($program['amount'])) ?>" readonly></div>
        <div class="field"><span class="label">Application period</span><input class="input" value="<?= e(fmt_period($program['start_date'], $program['end_date'])) ?>" readonly></div>
        <div class="field"><span class="label">Beneficiary slots</span><input class="input" value="<?= $program['slots'] ? (int)$program['slots'] . ' (first come, first served after verification)' : 'No limit' ?>" readonly></div>
        <div class="field span-2"><span class="label">Program description</span><div class="input" style="height:auto;padding:12px 14px;background:var(--surface-2);color:var(--text-2)"><?= nl2br(e($program['description'])) ?></div></div>
      </div>
      <h3 class="mt-3 mb-2">Eligibility requirements</h3>
      <?= render_requirements($criteria, $docs, (string)($program['residency_requirement'] ?? 'none')) ?>
      <div class="form-actions">
        <a class="btn btn-ghost" href="<?= e(url('resident/programs.php')) ?>">Cancel</a>
        <a class="btn btn-primary" href="<?= e(url('resident/apply.php?program=' . $programId . '&step=2')) ?>">Apply Now<?= icon('arrow-right', 16) ?></a>
      </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>

<?php elseif ($step === 2): ?>
  <?php if (!$program || !$editable): ?>
    <div class="card"><?= empty_state('This program is not open', 'Choose a program that is currently accepting applications.', 'megaphone', '<a class="btn btn-primary" href="' . e(url('resident/apply.php')) . '">Choose a program</a>') ?></div>
  <?php else:
      $err = fn(string $k) => isset($errors[$k]) ? '<span class="field-error">' . e($errors[$k]) . '</span>' : '';
      $cls = fn(string $k) => isset($errors[$k]) ? ' has-error' : '';
      ?>
  <form class="card" method="post" novalidate>
    <?= csrf_field() ?><input type="hidden" name="action" value="personal">
    <div class="row-between"><h2>Personal information</h2><span class="tiny muted" data-tip="Compared with the text read from your documents"><?= icon('info', 14) ?> Match your valid ID</span></div>
    <?php if ($errors): ?><div class="alert alert-danger mt-2 shake"><?= icon('alert-circle', 18) ?><span>Check the highlighted fields.</span></div><?php endif; ?>
    <div class="form-grid cols-3 mt-3">
      <div class="field<?= $cls('first_name') ?>"><label for="first_name">First name<span class="req">*</span></label><input class="input" id="first_name" name="first_name" value="<?= e($val('first_name')) ?>" required><?= $err('first_name') ?></div>
      <div class="field"><label for="middle_name">Middle name</label><input class="input" id="middle_name" name="middle_name" value="<?= e($val('middle_name')) ?>"></div>
      <div class="field<?= $cls('last_name') ?>"><label for="last_name">Last name<span class="req">*</span></label><input class="input" id="last_name" name="last_name" value="<?= e($val('last_name')) ?>" required><?= $err('last_name') ?></div>
      <div class="field<?= $cls('birthdate') ?>"><label for="birthdate">Date of birth<span class="req">*</span></label><input class="input" type="date" id="birthdate" name="birthdate" max="<?= e(today()) ?>" value="<?= e($val('birthdate')) ?>" required><?= $err('birthdate') ?></div>
      <div class="field<?= $cls('gender') ?>"><label for="gender">Gender<span class="req">*</span></label><select class="select" id="gender" name="gender"><option value="">Select gender</option><?php foreach ($fields['gender']['options'] as $o): ?><option<?= $val('gender') === $o ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?></select><?= $err('gender') ?></div>
      <div class="field<?= $cls('civil_status') ?>"><label for="civil_status">Civil status<span class="req">*</span></label><select class="select" id="civil_status" name="civil_status"><option value="">Select civil status</option><?php foreach ($fields['civil_status']['options'] as $o): ?><option<?= $val('civil_status') === $o ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?></select><?= $err('civil_status') ?></div>
      <div class="field<?= $cls('contact_no') ?>"><label for="contact_no">Contact number<span class="req">*</span></label><input class="input" id="contact_no" name="contact_no" value="<?= e($val('contact_no')) ?>" placeholder="+63 9XX XXX XXXX"><?= $err('contact_no') ?></div>
      <div class="field<?= $cls('employment_status') ?>"><label for="employment_status">Employment status<span class="req">*</span></label><select class="select" id="employment_status" name="employment_status"><option value="">Select employment status</option><?php foreach ($fields['employment_status']['options'] as $o): ?><option<?= $val('employment_status') === $o ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?></select><?= $err('employment_status') ?></div>
      <div class="field<?= $cls('sector') ?>"><label for="sector">Sector</label><select class="select" id="sector" name="sector"><?php foreach ($fields['sector']['options'] as $o): ?><option<?= ($val('sector') ?: 'None') === $o ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?></select><?= $err('sector') ?></div>
      <div class="field span-all mt-1"><div class="row-between"><h3>Address</h3><span id="covBadge" aria-live="polite"></span></div></div>
      <div class="field span-all<?= $cls('address') ?>"><label for="address">House no., street, purok<span class="req">*</span></label><input class="input" id="address" name="address" value="<?= e($val('address')) ?>" placeholder="e.g. Purok 3, Sitio Lahug"><?= $err('address') ?></div>
      <div class="field<?= $cls('barangay') ?>"><label for="barangay">Barangay<span class="req">*</span></label><input class="input" id="barangay" name="barangay" value="<?= e($val('barangay')) ?>" list="covList" autocomplete="off"><datalist id="covList"><?php foreach (org_coverage() as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist><?= $err('barangay') ?></div>
      <div class="field<?= $cls('municipality') ?>"><label for="municipality">Municipality / city<span class="req">*</span></label><input class="input" id="municipality" name="municipality" value="<?= e($val('municipality')) ?>"><?= $err('municipality') ?></div>
      <div class="field<?= $cls('province') ?>"><label for="province">Province<span class="req">*</span></label><input class="input" id="province" name="province" value="<?= e($val('province')) ?>"><?= $err('province') ?></div>
    </div>
    <div class="form-grid mt-3">
      <div class="field<?= $cls('monthly_income') ?>"><label for="monthly_income">Monthly household income<span class="req">*</span></label><div class="input-group"><span class="prefix">₱</span><input class="input num" id="monthly_income" name="monthly_income" inputmode="decimal" value="<?= e($val('monthly_income') === '' || $val('monthly_income') === null ? '' : number_format((float)$val('monthly_income'), 2, '.', '')) ?>" placeholder="e.g. 8000.00"></div><?= $err('monthly_income') ?: '<span class="field-hint">Total income of everyone in your household.</span>' ?></div>
      <div class="field<?= $cls('household_size') ?>"><label for="household_size">Household members<span class="req">*</span></label><input class="input num" id="household_size" name="household_size" inputmode="numeric" value="<?= e((string)$val('household_size')) ?>" placeholder="e.g. 5"><?= $err('household_size') ?></div>
    </div>
    <div class="form-actions">
      <a class="btn btn-outline" href="<?= e(url($app ? 'resident/application.php?id=' . $appId : 'resident/apply.php?program=' . $programId)) ?>"><?= icon('arrow-left', 16) ?>Previous</a>
      <button class="btn btn-primary" type="submit">Save and Continue<?= icon('arrow-right', 16) ?></button>
    </div>
  </form>
  <?php if (($program['residency_requirement'] ?? 'none') !== 'none' && org_configured()): ?>
  <script>
  (function () {
    var cov = <?= json_encode(['b' => array_map('place_norm', org_coverage()), 'm' => place_norm(org()['municipality']), 'p' => place_norm(org()['province']), 'txt' => coverage_text()]) ?>;
    var norm = function (s) { return String(s || '').toUpperCase().replace(/[^A-Z0-9Ñ ]+/g, ' ').replace(/^(BARANGAY|BRGY|BGY|MUNICIPALITY OF|CITY OF|PROVINCE OF)\s+/, '').replace(/\s+(CITY|MUNICIPALITY|PROVINCE)$/, '').replace(/\s+/g, ' ').trim(); };
    var b = document.getElementById('barangay'), m = document.getElementById('municipality'), p = document.getElementById('province'), out = document.getElementById('covBadge');
    function upd() {
      if (!b.value.trim() || !m.value.trim() || !p.value.trim()) { out.innerHTML = ''; return; }
      var ok = cov.b.indexOf(norm(b.value)) !== -1 && norm(m.value) === cov.m && norm(p.value) === cov.p;
      out.innerHTML = ok ? '<span class="badge badge-success">Within service coverage</span>' : '<span class="badge badge-danger" data-tip="Served: ' + cov.txt.replace(/"/g, '') + '">Outside service coverage</span>';
    }
    [b, m, p].forEach(function (i) { i.addEventListener('input', upd); });
    upd();
  })();
  </script>
  <?php endif; ?>
  <?php endif; ?>

<?php elseif ($step === 3):
    $reqDocs = program_documents($programId);
    $docs = application_documents($appId);
    ?>
  <?php if ($app['status'] === 'needs_correction'): ?>
    <div class="alert alert-warning mb-3"><?= icon('alert-triangle', 18) ?><div><strong>Correct and resubmit before <?= e(fmt_date($app['end_date'])) ?></strong>Your application stays outside the FCFS queue until every requirement is satisfied. Replace the flagged documents, then resubmit.</div></div>
  <?php endif; ?>
  <div class="grid grid-main">
    <div class="card">
      <div class="row-between"><h2>Upload requirements</h2>
        <span class="engine-line" id="engineLine"><span class="dot"></span><span>OCR engine not loaded</span></span></div>
      <div class="doc-grid mt-3" id="docGrid">
        <?php foreach ($reqDocs as $rd): $d = $docs[(int)$rd['req_doc_id']] ?? null; ?>
          <div class="doc-card" data-doc-card data-req="<?= (int)$rd['req_doc_id'] ?>" data-name="<?= e($rd['document_name']) ?>"
               data-doc='<?= e(json_encode($d ? ['id' => (int)$d['app_doc_id'], 'name' => $d['original_name'], 'mime' => $d['mime_type'], 'size_label' => format_bytes((int)$d['file_size']), 'sha256' => $d['file_hash'], 'ocr_status' => $d['ocr_status'], 'confidence' => $d['ocr_confidence'] !== null ? (float)$d['ocr_confidence'] : null, 'url' => url('file.php?id=' . (int)$d['app_doc_id'])] : null)) ?>'>
            <div class="doc-card-head">
              <div><h3><?= e($rd['document_name']) ?></h3><p><?= e($rd['description'] ?: 'JPG, PNG, WEBP or PDF, up to ' . format_bytes((int)config('upload.max_bytes'))) ?></p></div>
              <span data-doc-badge></span>
            </div>
            <div data-doc-body></div>
            <input type="file" hidden accept="<?= e(implode(',', array_keys((array)config('upload.allowed')))) ?>" data-file-input aria-label="Upload <?= e($rd['document_name']) ?>">
          </div>
        <?php endforeach; ?>
      </div>
      <div class="info-note mt-3"><?= icon('info', 16) ?><span>OCR only reads your documents. At 100% you join the FCFS queue for the Secretary’s verification.</span></div>
      <div class="form-actions">
        <a class="btn btn-outline" href="<?= e(url('resident/apply.php?id=' . $appId . '&step=2')) ?>"><?= icon('arrow-left', 16) ?>Previous</a>
        <form method="post" id="submitForm" data-confirm="confirmSubmission">
          <?= csrf_field() ?><input type="hidden" name="action" value="submit">
          <button class="btn btn-primary" type="submit"><?= icon('send', 16) ?><?= $app['status'] === 'needs_correction' ? 'Resubmit' : 'Submit Application' ?></button>
        </form>
      </div>
    </div>

    <aside class="card tint" id="summaryPanel" aria-live="polite">
      <div class="row-between"><h2>Pre-check</h2><span class="tiny muted" data-tip="The official check runs when you submit">Live preview</span></div>
      <div id="summaryBody" class="mt-2">
        <div class="skeleton skeleton-line" style="width:80%"></div><div class="skeleton skeleton-line" style="width:65%"></div><div class="skeleton skeleton-line" style="width:72%"></div><div class="skeleton skeleton-line" style="width:50%"></div>
      </div>
    </aside>
  </div>

  <!-- Confirm submission -->
  <div class="modal" id="confirmSubmission" aria-hidden="true" role="dialog" aria-labelledby="csTitle">
    <div class="modal-panel">
      <div class="modal-head"><div><h2 id="csTitle">Submit your application?</h2><p>At 100% you join the FCFS queue.</p></div><button class="icon-btn" type="button" data-modal-close aria-label="Close"><?= icon('x', 18) ?></button></div>
      <div class="modal-body">
        <dl class="kv kv-box">
          <dt>Program</dt><dd><?= e($program['title']) ?></dd>
          <dt>Documents uploaded</dt><dd id="csDocs">—</dd>
          <dt>Requirements satisfied (preview)</dt><dd id="csPct">—</dd>
        </dl>
        <p class="tiny muted mt-2" id="csNote"></p>
      </div>
      <div class="modal-foot"><button class="btn btn-outline" type="button" data-modal-close>Review again</button><button class="btn btn-primary" type="button" data-confirm-submit><?= icon('send', 16) ?>Submit</button></div>
    </div>
  </div>

  <!-- OCR scanner -->
  <div class="modal" id="scannerModal" aria-hidden="true" role="dialog" aria-labelledby="scanTitle">
    <div class="modal-panel scanner-panel">
      <div class="scanner" id="scanner">
        <div class="scan-stage">
          <div class="scan-doc" id="scanDoc"><div class="doc-placeholder"><?= icon('file-text', 48) ?></div><div class="scan-boxes" id="scanBoxes"></div><div class="scan-line" id="scanLine"></div></div>
          <div class="scan-corners"><i></i><i></i><i></i><i></i></div>
          <span class="scan-badge"><span class="live"></span><span id="scanBadge">Ready</span></span>
        </div>
        <div class="scan-side">
          <div class="row-between"><h2 id="scanTitle">Scan Document</h2><button class="icon-btn" type="button" id="scanClose" aria-label="Close scanner"><?= icon('x', 18) ?></button></div>
          <div class="scan-file"><?= icon('file-text', 22) ?><div style="min-width:0"><strong id="scanFileName">—</strong><small id="scanFileMeta">—</small></div></div>
          <div class="scan-status">
            <div class="ring"><svg viewBox="0 0 84 84"><circle class="ring-track" cx="42" cy="42" r="36" fill="none" stroke-width="7"/><circle class="ring-fill" id="ringFill" cx="42" cy="42" r="36" fill="none" stroke-width="7" stroke-dasharray="226.2" stroke-dashoffset="226.2"/><circle class="ring-spin" cx="42" cy="42" r="36" fill="none" stroke-width="3" stroke-dasharray="30 196"/></svg><div class="ring-text" id="ringText"></div></div>
            <div class="scan-msg"><strong id="scanStage">Waiting for a document</strong><span id="scanMessage">Choose a file to begin.</span></div>
          </div>
          <div>
            <div class="scan-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="scanBarWrap"><span id="scanBar"></span></div>
            <div class="scan-bar-meta"><span id="scanBarLabel">Not started</span><b id="scanBarPct"></b></div>
          </div>
          <ol class="stage-list" id="stageList"></ol>
          <div class="scan-result" id="scanResult"></div>
        </div>
      </div>
    </div>
  </div>
  <script>
    window.AYUDA_APP = <?= json_encode(['id' => $appId, 'status' => $app['status']]) ?>;
    window.AYUDA_OCR = <?= json_encode(ocr_client_config(), JSON_UNESCAPED_SLASHES) ?>;
  </script>
  <?php page_end(['js/ocr-scanner.js']); return; ?>

<?php else: /* step 4 */
    $pos = $app['status'] === 'in_queue' ? queue_position($appId) : null;
    $last = latest_validation($appId);
    $crit = array_filter($last['checks'], fn($c) => $c['check_type'] === 'criterion');
    $docChecks = array_filter($last['checks'], fn($c) => $c['check_type'] === 'document');
    $resChecks = array_values(array_filter($last['checks'], fn($c) => $c['check_type'] === 'residency'));
    $ocrDone = count(array_filter(application_documents($appId), fn($d) => $d['ocr_status'] === 'completed'));
    $full = (int)$app['passed_checks'] === (int)$app['total_checks'] && (int)$app['total_checks'] > 0;
    ?>
  <div class="card">
    <div class="row-between">
      <div><h2><?= $app['status'] === 'draft' ? 'Application not yet submitted' : ($full ? 'Application submitted' : 'Application needs correction') ?></h2>
        <p class="muted tiny mt-1"><?= $full ? 'You are in the FCFS verification queue.' : ($app['status'] === 'draft' ? 'Upload your requirements, then submit.' : 'Fix the flagged items before ' . e(fmt_date($app['end_date'])) . '.') ?></p></div>
      <?= app_status_badge($app['status']) ?>
    </div>
    <div class="grid grid-2 mt-3">
      <div>
        <div class="row-between mb-2"><h3>Application progress</h3><span class="tiny muted">Reference <?= e($app['reference_no']) ?></span></div>
        <?= render_app_timeline($app) ?>
      </div>
      <div class="stack">
        <div class="card tint">
          <h3>Compliance result</h3>
          <div class="row mt-2" style="align-items:flex-end;gap:14px"><span class="big-pct<?= $full ? '' : ' is-warn' ?>" data-count="<?= e((string)(float)$app['compliance_pct']) ?>"><?= e(pct($app['compliance_pct'])) ?></span><span class="muted tiny" style="max-width:22ch"><?= (int)$app['passed_checks'] ?> of <?= (int)$app['total_checks'] ?> configured requirements satisfied</span></div>
          <div class="mt-2"><?= progress_bar((float)$app['compliance_pct']) ?></div>
          <ul class="result-list">
            <li><?= icon($crit && count(array_filter($crit, fn($c) => $c['passed'])) === count($crit) ? 'check-circle' : 'alert-circle', 16) ?>Eligibility criteria passed: <?= count(array_filter($crit, fn($c) => $c['passed'])) ?> of <?= count($crit) ?></li>
            <li><?= icon('file-check', 16) ?>Required documents verified: <?= count(array_filter($docChecks, fn($c) => $c['passed'])) ?> of <?= count($docChecks) ?></li>
            <li><?= icon('scan-text', 16) ?>OCR text extracted: <?= $ocrDone ?> of <?= count($docChecks) ?></li>
            <?php foreach ($resChecks as $rc): ?><li><?= icon($rc['passed'] ? 'home-check' : 'alert-circle', 16) ?>Residency: <?= $rc['passed'] ? 'address in coverage' : e(lcfirst((string)$rc['remarks'])) ?></li><?php endforeach; ?>
          </ul>
        </div>
        <?php if ($app['queue_no']): ?>
        <div class="card">
          <h3>FCFS queue</h3>
          <div class="row mt-2" style="justify-content:space-between;align-items:flex-end">
            <div><span class="big-queue">#<?= (int)$app['queue_no'] ?></span><p class="muted tiny">Queue number<?= $pos ? ', position ' . $pos . ' in line' : '' ?></p></div>
            <div style="text-align:right"><p class="muted tiny">Queued on</p><strong><?= e(fmt_datetime($app['queued_at'])) ?></strong></div>
          </div>
          <p class="tiny muted mt-2">Order is automatic and cannot be bypassed.</p>
        </div>
        <?php endif; ?>
      </div>
    </div>
    <div class="form-actions">
      <a class="btn btn-outline" href="<?= e(url('resident/application.php?id=' . $appId)) ?>"><?= icon('file-search', 16) ?>View Details</a>
      <?php if (application_is_editable($app)): ?>
        <a class="btn btn-primary" href="<?= e(url('resident/apply.php?id=' . $appId . '&step=3')) ?>"><?= icon('upload', 16) ?>Correct and Resubmit</a>
      <?php else: ?>
        <a class="btn btn-primary" href="<?= e(url('resident/application.php?id=' . $appId)) ?>"><?= icon('route', 16) ?>Track Application</a>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>
<?php page_end();
