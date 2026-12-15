<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('secretary');

$id = input_int('id');
$program = $id ? find_program($id) : null;
if ($id && !$program) {
    not_found('Program not found.');
}
if ($program && !in_array($program['status'], ['draft', 'returned'], true)) {
    flash('warning', 'This program is ' . strtolower(program_status_meta($program['status'])[0]) . ' and can no longer be edited.');
    redirect('secretary/program-view.php?id=' . $id);
}

$fields = criteria_fields();
$errors = [];
$submitProblems = [];

$data = [
    'title' => $program['title'] ?? '',
    'category' => $program['category'] ?? 'Financial Assistance',
    'amount' => $program['amount'] ?? '',
    'slots' => $program['slots'] ?? '',
    'start_date' => $program['start_date'] ?? '',
    'end_date' => $program['end_date'] ?? '',
    'description' => $program['description'] ?? '',
    'assistance_details' => $program['assistance_details'] ?? '',
    'residency_requirement' => $program['residency_requirement'] ?? (org_configured() ? 'coverage' : 'none'),
];
$criteriaRows = $program ? array_map(fn($c) => ['field' => $c['field_name'], 'operator' => $c['operator'], 'value' => $c['required_value']], program_criteria($id)) : [];
$docRows = $program ? array_map(fn($d) => ['name' => $d['document_name'], 'description' => $d['description'], 'keywords' => $d['keywords'], 'check_name' => (int)$d['check_name'], 'is_residency_proof' => (int)($d['is_residency_proof'] ?? 0), 'details' => DocumentDetails::rules($d['detail_checks'] ?? null)], program_documents($id)) : [];
$modes = residency_modes();
$detailsOn = detail_checks_available();

if (is_post()) {
    verify_csrf();
    $action = input('action') === 'submit' ? 'submit' : 'save';
    $data = [
        'title' => str_limit((string)input('title'), 150),
        'category' => in_array(input('category'), program_categories(), true) ? (string)input('category') : 'Financial Assistance',
        'amount' => (string)input('amount'),
        'slots' => (string)input('slots'),
        'start_date' => (string)input('start_date'),
        'end_date' => (string)input('end_date'),
        'description' => str_limit((string)input('description'), 5000),
        'assistance_details' => str_limit((string)input('assistance_details'), 5000),
        'residency_requirement' => isset($modes[(string)input('residency_requirement')]) ? (string)input('residency_requirement') : 'none',
    ];
    if ($data['title'] === '') $errors['title'] = 'Enter the program title.';
    $amount = str_replace(',', '', $data['amount']);
    if ($amount !== '' && (!is_numeric($amount) || (float)$amount < 0 || (float)$amount > 10000000)) $errors['amount'] = 'Enter a valid amount.';
    if ($data['slots'] !== '' && (!ctype_digit($data['slots']) || (int)$data['slots'] < 1)) $errors['slots'] = 'Enter a whole number of at least 1, or leave it blank for no limit.';
    foreach (['start_date', 'end_date'] as $k) {
        if ($data[$k] !== '' && !valid_date($data[$k])) $errors[$k] = 'Enter a valid date.';
    }

    $criteriaRows = [];
    foreach ((array)($_POST['criteria'] ?? []) as $row) {
        if (!is_array($row)) continue;
        $f = (string)($row['field'] ?? '');
        $op = (string)($row['operator'] ?? '');
        $v = trim(str_limit((string)($row['value'] ?? ''), 150));
        if ($f === '' && $v === '') continue;
        $criteriaRows[] = ['field' => $f, 'operator' => $op, 'value' => $v];
        $i = count($criteriaRows) - 1;
        if (!isset($fields[$f])) { $errors["criteria.$i"] = 'Choose a field.'; continue; }
        $type = $fields[$f]['type'];
        if (!in_array($op, operators_for_type($type), true)) { $errors["criteria.$i"] = 'Choose a valid operator for ' . $fields[$f]['label'] . '.'; continue; }
        if ($v === '') { $errors["criteria.$i"] = 'Enter the required value.'; continue; }
        if (in_array($type, ['number', 'money'], true) && !is_numeric(str_replace(',', '', $v))) { $errors["criteria.$i"] = 'Enter a number.'; continue; }
        if (in_array($type, ['number', 'money'], true)) { $criteriaRows[$i]['value'] = (string)(float)str_replace(',', '', $v); }
        if ($type === 'select') {
            $vals = $op === 'one_of' ? array_map('trim', explode(',', $v)) : [$v];
            foreach ($vals as $one) {
                if (!in_array($one, $fields[$f]['options'], true)) { $errors["criteria.$i"] = '“' . $one . '” is not a valid ' . strtolower($fields[$f]['label']) . '.'; break; }
            }
        }
    }

    $docRows = [];
    $seen = [];
    foreach ((array)($_POST['docs'] ?? []) as $row) {
        if (!is_array($row)) continue;
        $name = trim(str_limit((string)($row['name'] ?? ''), 120));
        if ($name === '') continue;
        $docRows[] = [
            'name' => $name,
            'description' => trim(str_limit((string)($row['description'] ?? ''), 255)),
            'keywords' => trim(str_limit((string)($row['keywords'] ?? ''), 255)),
            'check_name' => !empty($row['check_name']) ? 1 : 0,
            'is_residency_proof' => !empty($row['is_residency_proof']) ? 1 : 0,
            'details' => [],
        ];
        if ($detailsOn) {
            $rawDetails = array_values(array_filter((array)($row['details'] ?? []), 'is_array'));
            [$rules, $detailError] = DocumentDetails::fromForm($rawDetails);
            if ($detailError !== null) {
                $errors['docs.' . (count($docRows) - 1) . '.details'] = $detailError;
                // Show what was typed so it can be corrected
                $rules = array_map(fn($r) => ['type' => (string)($r['type'] ?? ''), 'value' => (string)($r['value'] ?? ''), 'label' => (string)($r['label'] ?? '')], $rawDetails);
            }
            $docRows[count($docRows) - 1]['details'] = $rules;
        }
        $key = mb_strtolower($name);
        if (isset($seen[$key])) $errors['docs.' . (count($docRows) - 1)] = 'This document is listed twice.';
        $seen[$key] = true;
    }

    if (!$errors) {
        $p = [
            'title' => $data['title'], 'description' => $data['description'], 'amount' => $amount === '' ? 0 : (float)$amount,
            'start_date' => $data['start_date'] ?: null, 'end_date' => $data['end_date'] ?: null,
            'residency_requirement' => $data['residency_requirement'],
        ];
        if ($action === 'submit') {
            $submitProblems = program_submit_problems($p, $criteriaRows, $docRows);
        }
        $newId = tx(function () use ($id, $program, $data, $p, $criteriaRows, $docRows, $user, $action, $submitProblems, $detailsOn) {
            $ts = now();
            $vals = [
                $data['title'], $data['category'], $data['description'], $data['assistance_details'] ?: null, $p['amount'],
                $data['slots'] === '' ? null : (int)$data['slots'], $p['start_date'], $p['end_date'], $data['residency_requirement'],
            ];
            if ($program) {
                q('UPDATE programs SET title = ?, category = ?, description = ?, assistance_details = ?, amount = ?, slots = ?, start_date = ?, end_date = ?, residency_requirement = ?, updated_at = ? WHERE program_id = ?', array_merge($vals, [$ts, $id]));
                $pid = $id;
                q('DELETE FROM eligibility_criteria WHERE program_id = ?', [$pid]);
                q('DELETE FROM required_documents WHERE program_id = ?', [$pid]);
            } else {
                q("INSERT INTO programs (encoded_by, title, category, description, assistance_details, amount, slots, start_date, end_date, residency_requirement, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'draft', ?, ?)", array_merge([(int)$user['user_id']], $vals, [$ts, $ts]));
                $pid = last_id();
            }
            foreach ($criteriaRows as $i => $c) {
                q('INSERT INTO eligibility_criteria (program_id, field_name, operator, required_value, sort_order) VALUES (?, ?, ?, ?, ?)', [$pid, $c['field'], $c['operator'], $c['value'], $i + 1]);
            }
            foreach ($docRows as $i => $d) {
                if ($detailsOn) {
                    q('INSERT INTO required_documents (program_id, document_name, description, keywords, check_name, is_residency_proof, detail_checks, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$pid, $d['name'], $d['description'] ?: null, $d['keywords'] ?: null, $d['check_name'], $d['is_residency_proof'], $d['details'] ? json_encode($d['details'], JSON_UNESCAPED_UNICODE) : null, $i + 1]);
                } else {
                    q('INSERT INTO required_documents (program_id, document_name, description, keywords, check_name, is_residency_proof, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?)', [$pid, $d['name'], $d['description'] ?: null, $d['keywords'] ?: null, $d['check_name'], $d['is_residency_proof'], $i + 1]);
                }
            }
            if ($action === 'submit' && !$submitProblems) {
                q("UPDATE programs SET status = 'pending_approval', submitted_at = ?, updated_at = ? WHERE program_id = ?", [$ts, $ts, $pid]);
                q("INSERT INTO program_reviews (program_id, user_id, action, remarks, created_at) VALUES (?, ?, 'submitted', NULL, ?)", [$pid, (int)$user['user_id'], $ts]);
                notify_role('captain', 'Program awaiting your approval', '“' . $data['title'] . '” was submitted by ' . $user['full_name'] . ' for review.', 'captain/review.php?id=' . $pid, 'warning');
                log_activity('program_submitted', 'program', $pid, $data['title']);
            } else {
                log_activity($program ? 'program_updated' : 'program_created', 'program', $pid, $data['title']);
            }
            return $pid;
        });

        if ($action === 'submit' && !$submitProblems) {
            flash('success', 'Program submitted to the Barangay Captain for approval.');
            redirect('secretary/program-view.php?id=' . $newId);
        }
        if ($action === 'submit') {
            flash('warning', 'Draft saved, but it cannot be submitted yet. Fix the items listed on the form.');
            $_SESSION['_submit_problems'] = $submitProblems;
            redirect('secretary/program-form.php?id=' . $newId);
        }
        flash('success', 'Draft saved.');
        redirect('secretary/program-form.php?id=' . $newId);
    }
}
$submitProblems = $submitProblems ?: ($_SESSION['_submit_problems'] ?? []);
unset($_SESSION['_submit_problems']);

$isEdit = (bool)$program;
page_start([
    'title' => $isEdit ? 'Edit program' : 'Encode program',
    'subtitle' => 'Details, criteria and documents are checked automatically on every application.',
    'active' => $isEdit ? 'programs' : 'encode',
    'back' => ['secretary/programs.php', 'Program management'],
]);
$err = fn(string $k) => isset($errors[$k]) ? '<span class="field-error">' . e($errors[$k]) . '</span>' : '';
$cls = fn(string $k) => isset($errors[$k]) ? ' has-error' : '';
?>
<?php if ($program && $program['status'] === 'returned' && $program['captain_remarks']): ?>
  <div class="alert alert-danger mb-3"><?= icon('undo', 18) ?><div><strong>Returned by the Barangay Captain</strong><?= e($program['captain_remarks']) ?></div></div>
<?php endif; ?>
<?php if ($submitProblems): ?>
  <div class="alert alert-warning mb-3"><?= icon('alert-triangle', 18) ?><div><strong>Complete these before submitting for approval</strong><ul style="margin:6px 0 0;padding-left:18px"><?php foreach ($submitProblems as $sp): ?><li><?= e($sp) ?></li><?php endforeach; ?></ul></div></div>
<?php endif; ?>
<?php if ($errors): ?>
  <div class="alert alert-danger mb-3 shake"><?= icon('alert-circle', 18) ?><span>Check the highlighted fields. Nothing was saved.</span></div>
<?php endif; ?>

<form method="post" id="programForm" data-confirm-when-submit="confirmSubmit" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save">
  <div class="card">
    <section class="form-section">
      <h2>Program details</h2>
      <div class="form-grid">
        <div class="field span-2<?= $cls('title') ?>"><label for="title">Program title<span class="req">*</span></label><input class="input" id="title" name="title" value="<?= e($data['title']) ?>" placeholder="e.g. Emergency Cash Assistance Program 2026" required><?= $err('title') ?></div>
        <div class="field"><label for="category">Assistance category</label>
          <select class="select" id="category" name="category"><?php foreach (program_categories() as $c): ?><option<?= $data['category'] === $c ? ' selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select></div>
        <div class="field<?= $cls('amount') ?>"><label for="amount">Assistance amount per beneficiary<span class="req">*</span></label>
          <div class="input-group"><span class="prefix">₱</span><input class="input num" id="amount" name="amount" inputmode="decimal" value="<?= e($data['amount'] === '' ? '' : number_format((float)$data['amount'], 2, '.', '')) ?>" placeholder="0.00"></div><?= $err('amount') ?></div>
        <div class="field<?= $cls('start_date') ?>"><label for="start_date">Application start date<span class="req">*</span></label><input class="input" type="date" id="start_date" name="start_date" value="<?= e($data['start_date']) ?>"><?= $err('start_date') ?></div>
        <div class="field<?= $cls('end_date') ?>"><label for="end_date">Application end date<span class="req">*</span></label><input class="input" type="date" id="end_date" name="end_date" value="<?= e($data['end_date']) ?>"><?= $err('end_date') ?></div>
        <div class="field<?= $cls('slots') ?>"><label for="slots">Number of beneficiaries (slots)</label><input class="input num" id="slots" name="slots" inputmode="numeric" value="<?= e((string)$data['slots']) ?>" placeholder="Leave blank for no limit"><?= $err('slots') ?: '<span class="field-hint">Endorsed applications fill slots in FCFS order. Extra endorsed applicants are waitlisted.</span>' ?></div>
        <div class="field"></div>
        <div class="field span-2"><label for="description">Program description<span class="req">*</span></label><textarea class="textarea" id="description" name="description" placeholder="Who the program is for and why it exists"><?= e($data['description']) ?></textarea></div>
        <div class="field span-2"><label for="assistance_details">Assistance details</label><textarea class="textarea" id="assistance_details" name="assistance_details" placeholder="How and when the assistance is released, what to bring"><?= e($data['assistance_details']) ?></textarea></div>
      </div>
    </section>

    <section class="form-section">
      <div class="row-between"><h2>Eligibility criteria</h2>
        <button class="btn btn-soft btn-sm" type="button" data-modal-open="criterionModal" data-tip="Checked against the form and OCR text"><?= icon('plus', 16) ?>Add criterion</button></div>
      <div id="criteriaList" class="mt-2">
        <?php foreach ($criteriaRows as $i => $c): ?>
          <div class="crit-row<?= isset($errors["criteria.$i"]) ? ' has-error' : '' ?>" data-row>
            <select class="select" name="criteria[<?= $i ?>][field]" data-crit-field aria-label="Field">
              <?php foreach ($fields as $fk => $fd): ?><option value="<?= e($fk) ?>"<?= $c['field'] === $fk ? ' selected' : '' ?>><?= e($fd['label']) ?></option><?php endforeach; ?>
            </select>
            <select class="select" name="criteria[<?= $i ?>][operator]" data-crit-op data-current="<?= e($c['operator']) ?>" aria-label="Operator"></select>
            <input class="input" name="criteria[<?= $i ?>][value]" value="<?= e($c['value']) ?>" data-crit-value aria-label="Required value">
            <button class="icon-btn" type="button" data-remove-row aria-label="Remove criterion"><?= icon('x', 18) ?></button>
            <?php if (isset($errors["criteria.$i"])): ?><span class="field-error" style="grid-column:1/-1"><?= e($errors["criteria.$i"]) ?></span><?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="list-empty mt-2" id="criteriaEmpty"<?= $criteriaRows ? ' hidden' : '' ?>>No criteria. Only documents and residency are checked.</div>
    </section>

    <section class="form-section">
      <div class="row-between"><h2>Residency</h2><?php if (org_configured()): ?><span class="badge badge-brand" data-tip="From Organization Settings"><?= icon('map-pin', 12) ?><?= e(coverage_text()) ?></span><?php endif; ?></div>
      <?php if (!org_configured()): ?><div class="alert alert-warning mt-2"><?= icon('alert-triangle', 18) ?><span>Service coverage is not set. The Captain sets it in Organization Settings.</span></div><?php endif; ?>
      <div class="choice-group choice-row mt-2" role="radiogroup" aria-label="Residency requirement">
        <?php foreach ($modes as $mk => [$ml, $md]): ?>
          <label class="choice"><input type="radio" name="residency_requirement" value="<?= e($mk) ?>"<?= $data['residency_requirement'] === $mk ? ' checked' : '' ?>><span><strong><?= e($ml) ?></strong><small><?= e($md) ?></small></span></label>
        <?php endforeach; ?>
      </div>
      <p class="tiny muted mt-2" id="resDocHint"<?= $data['residency_requirement'] === 'document' ? '' : ' hidden' ?>><?= icon('home-check', 14) ?> Tick <strong>Residency proof</strong> on at least one document below.</p>
    </section>

    <section class="form-section">
      <div class="row-between"><h2>Required documents</h2>
        <button class="btn btn-soft btn-sm" type="button" data-add-doc data-tip="OCR checks keywords and the applicant’s name"><?= icon('plus', 16) ?>Add document</button></div>
      <div class="row mt-2" aria-label="Quick add">
        <span class="tiny muted">Quick add:</span>
        <?php foreach (document_presets_with_org() as $pr): ?>
          <button class="badge badge-brand" style="border:0;cursor:pointer" type="button" data-preset='<?= e(json_encode($pr)) ?>'><?= icon('plus', 12) ?><?= e($pr['name']) ?></button>
        <?php endforeach; ?>
      </div>
      <div id="docList" class="mt-2">
        <?php foreach ($docRows as $i => $d): ?>
          <div class="doc-row" data-row>
            <div class="field<?= isset($errors["docs.$i"]) ? ' has-error' : '' ?>"><input class="input" name="docs[<?= $i ?>][name]" value="<?= e($d['name']) ?>" placeholder="Document name" aria-label="Document name"><?= isset($errors["docs.$i"]) ? '<span class="field-error">' . e($errors["docs.$i"]) . '</span>' : '' ?></div>
            <input class="input" name="docs[<?= $i ?>][keywords]" value="<?= e($d['keywords']) ?>" placeholder="OCR keywords, comma-separated" aria-label="OCR keywords">
            <label class="check tiny" data-tip="Applicant’s name must appear on the file"><input type="checkbox" name="docs[<?= $i ?>][check_name]" value="1"<?= $d['check_name'] ? ' checked' : '' ?>>Name must match</label>
            <label class="check tiny" data-tip="Address on this file is compared with the declared address"><input type="checkbox" name="docs[<?= $i ?>][is_residency_proof]" value="1"<?= $d['is_residency_proof'] ? ' checked' : '' ?>>Residency proof</label>
            <button class="icon-btn" type="button" data-remove-row aria-label="Remove document"><?= icon('x', 18) ?></button>
            <input type="hidden" name="docs[<?= $i ?>][description]" value="<?= e($d['description']) ?>">
            <?= $detailsOn ? render_detail_rules($i, $d['details'] ?? [], $errors["docs.$i.details"] ?? null) : '' ?>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="list-empty mt-2" id="docEmpty"<?= $docRows ? ' hidden' : '' ?>>No documents yet. Add at least one.</div>
      <?php if (!$detailsOn): ?><div class="info-note mt-2"><?= icon('info', 16) ?><span>Document detail checks (school year, semester, issue date) are off. Import <code>database/upgrade_v3.sql</code> in phpMyAdmin to turn them on.</span></div><?php endif; ?>
      <?php if ($detailsOn): ?>
        <template id="detailRowTpl"><?= render_detail_rule_row('__I__', '__J__', ['type' => 'school_year', 'value' => '', 'label' => '']) ?></template>
        <template id="docDetailsTpl"><?= render_detail_rules('__I__', []) ?></template>
        <datalist id="semesterOptions"><option value="1st Semester"><option value="2nd Semester"><option value="Summer"></datalist>
      <?php endif; ?>
    </section>

    <div class="form-actions">
      <button class="btn btn-outline" type="submit" name="action" value="save"><?= icon('file-text', 16) ?>Save Draft</button>
      <button class="btn btn-primary" type="button" data-modal-open="confirmSubmit"><?= icon('send', 16) ?>Submit for Approval</button>
    </div>
  </div>
</form>

<div class="modal" id="criterionModal" aria-hidden="true" role="dialog" aria-labelledby="critTitle">
  <div class="modal-panel">
    <div class="modal-head"><div><h2 id="critTitle">Add criterion</h2></div><button class="icon-btn modal-close" type="button" data-modal-close aria-label="Close"><?= icon('x', 18) ?></button></div>
    <div class="modal-body">
      <div class="form-grid">
        <div class="field span-2"><label for="m_field">Field</label><select class="select" id="m_field"><option value="">Select field</option><?php foreach ($fields as $fk => $fd): ?><option value="<?= e($fk) ?>"><?= e($fd['label']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="m_op">Operator</label><select class="select" id="m_op"><option value="">Select operator</option></select></div>
        <div class="field"><label for="m_val">Required value</label><input class="input" id="m_val" placeholder="Enter value" list="m_opts"><datalist id="m_opts"></datalist></div>
      </div>
      <div class="info-note mt-2"><?= icon('info', 16) ?><span id="m_hint">Checked against application entries and OCR-read text.</span></div>
    </div>
    <div class="modal-foot"><button class="btn btn-outline" type="button" data-modal-close>Cancel</button><button class="btn btn-primary" type="button" id="m_add"><?= icon('plus', 16) ?>Add criterion</button></div>
  </div>
</div>

<div class="modal" id="confirmSubmit" aria-hidden="true" role="dialog" aria-labelledby="csTitle">
  <div class="modal-panel">
    <div class="modal-head"><div><h2 id="csTitle">Submit for approval?</h2><p>Editing locks while the Captain reviews it.</p></div><button class="icon-btn" type="button" data-modal-close aria-label="Close"><?= icon('x', 18) ?></button></div>
    <div class="modal-body"><div class="info-note"><?= icon('shield-check', 16) ?><span>Residents see it only after the Captain approves and publishes it.</span></div></div>
    <div class="modal-foot"><button class="btn btn-outline" type="button" data-modal-close>Review again</button><button class="btn btn-primary" type="button" id="confirmSubmitBtn"><?= icon('send', 16) ?>Submit for approval</button></div>
  </div>
</div>

<script>
window.CRITERIA_FIELDS = <?= json_encode($fields, JSON_UNESCAPED_UNICODE) ?>;
window.DETAIL_TYPES = <?= json_encode(DocumentDetails::TYPES, JSON_UNESCAPED_UNICODE) ?>;
window.CURRENT_SCHOOL_YEAR = <?= json_encode(current_school_year()) ?>;
window.CRITERIA_OPERATORS = <?= json_encode(criteria_operators()) ?>;
window.OPS_BY_TYPE = <?= json_encode(['number' => operators_for_type('number'), 'money' => operators_for_type('money'), 'text' => operators_for_type('text'), 'select' => operators_for_type('select')]) ?>;
window.DEFAULT_BARANGAY = <?= json_encode(org_coverage()[0] ?? '') ?>;
</script>
<?php page_end(['js/program-form.js']);
