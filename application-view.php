<?php
/** Read-only application record for the Secretary and the Barangay Captain. */
require __DIR__ . '/includes/bootstrap.php';
$user = require_role('secretary', 'captain');

$id = input_int('id');
$app = find_application($id) ?? not_found('Application not found.');
$reqDocs = program_documents((int)$app['program_id']);
$docs = application_documents($id);
$last = latest_validation($id);
$runs = (int)$app['validation_runs'];
$ver = q_one('SELECT v.*, u.full_name AS secretary_name FROM verifications v JOIN users u ON u.user_id = v.secretary_id WHERE v.application_id = ?', [$id]);
$head = queue_head();
$isHead = $head && (int)$head['application_id'] === $id;

$isSec = $user['role'] === 'secretary';
$res = null;
try { $res = q_one('SELECT r.*, u.full_name AS verifier FROM residency_verifications r JOIN users u ON u.user_id = r.verified_by WHERE r.application_id = ?', [$id]); } catch (Throwable) {}

if (is_partial()) {
    partial_head(full_name_of($app), $app['reference_no'] . ', ' . $app['program_title']);
    echo '<div class="modal-body">';
    echo '<div class="row-between"><div class="row">' . app_status_badge($app['status']) . ($app['queue_no'] ? '<span class="queue-no">#' . (int)$app['queue_no'] . '</span>' : '') . '</div><span class="strong num">' . e(pct($app['compliance_pct'])) . ' (' . (int)$app['passed_checks'] . '/' . (int)$app['total_checks'] . ')</span></div>';
    echo '<div class="mt-2">' . progress_bar((float)$app['compliance_pct']) . '</div>';
    echo '<div class="divider-label">Checks</div>';
    if (!$last['checks']) echo '<p class="muted tiny">Not submitted yet.</p>';
    foreach ($last['checks'] as $c) {
        echo '<div class="list-row"><span class="grow"><strong>' . e($c['requirement_label']) . '</strong><small>' . e($c['found_value'] ?: $c['remarks']) . '</small></span>' . check_status_badge(check_display_status($c), true) . '</div>';
    }
    echo '<div class="divider-label">Documents</div>';
    foreach ($reqDocs as $rd) {
        $d = $docs[(int)$rd['req_doc_id']] ?? null;
        echo '<div class="list-row"><span class="list-ic">' . icon('file-text', 16) . '</span><span class="grow"><strong>' . e($rd['document_name']) . '</strong><small>' . ($d ? e($d['original_name']) . ($d['ocr_status'] === 'completed' ? ', OCR ' . e(pct($d['ocr_confidence'])) : '') : 'Not uploaded') . '</small></span>'
            . ($d ? '<a class="icon-btn" href="' . e(url('file.php?id=' . (int)$d['app_doc_id'])) . '" target="_blank" rel="noopener" data-tip="Open file">' . icon('external', 16) . '</a>' : '<span class="badge badge-danger">Missing</span>') . '</div>';
    }
    echo '<div class="divider-label">Applicant</div><dl class="kv"><dt>Address</dt><dd>' . e(declared_address($app)) . '</dd><dt>Income</dt><dd>' . e(money($app['monthly_income'])) . '</dd><dt>Contact</dt><dd>' . e($app['contact_no']) . '</dd>';
    if ($ver) echo '<dt>Decision</dt><dd>' . e(decision_label($ver['decision'])) . '</dd><dt>Verified</dt><dd>' . e(fmt_datetime($ver['verified_at'])) . '</dd>';
    if ($res) echo '<dt>Residency</dt><dd>' . ($res['result'] === 'verified' ? '<span class="badge badge-success">Verified</span>' : '<span class="badge badge-danger">Not verified</span>') . '</dd>';
    echo '</dl></div><div class="modal-foot"><a class="btn btn-outline" href="' . e(url('application-view.php?id=' . $id)) . '">Full record</a>';
    if ($isSec && $isHead) echo '<a class="btn btn-primary" href="' . e(url('secretary/verify.php?id=' . $id)) . '">' . icon('user-check', 16) . 'Verify</a>';
    echo '</div>';
    exit;
}
$actions = ($isSec && $isHead) ? '<a class="btn btn-primary" href="' . e(url('secretary/verify.php?id=' . $id)) . '">' . icon('user-check', 16) . 'Verify now</a>' : '';
page_start([
    'title' => full_name_of($app),
    'subtitle' => $app['reference_no'] . ', ' . $app['program_title'],
    'active' => $isSec ? 'applications' : 'results',
    'back' => $isSec ? ['secretary/applications.php', 'Application management'] : ['captain/results.php', 'Application results'],
    'actions' => $actions,
]);
?>
<?php if (!$isSec): ?>
  <div class="alert alert-brand mb-3"><?= icon('shield-check', 18) ?><span>View only. The Captain cannot change validation results, queue positions or verification records.</span></div>
<?php endif; ?>
<div class="grid grid-main">
  <div class="stack">
    <div class="card">
      <div class="row-between"><h2>Automated validation</h2><span class="strong num"><?= e(pct($app['compliance_pct'])) ?> (<?= (int)$app['passed_checks'] ?> of <?= (int)$app['total_checks'] ?>)</span></div>
      <div class="mt-2"><?= progress_bar((float)$app['compliance_pct']) ?></div>
      <div class="mt-3"><?= render_checks_table($last['checks']) ?></div>
      <p class="tiny muted mt-2"><?= $runs ?> validation <?= $runs === 1 ? 'run' : 'runs' ?> recorded<?= $app['last_validated_at'] ? ', latest on ' . e(fmt_datetime($app['last_validated_at'])) : '' ?>.</p>
    </div>
    <div class="card">
      <h2 class="mb-2">Submitted documents</h2>
      <?php foreach ($reqDocs as $rd): $d = $docs[(int)$rd['req_doc_id']] ?? null; ?>
        <div class="doc-chip">
          <div style="min-width:0"><strong><?= e($rd['document_name']) ?></strong><small><?= $d ? e($d['original_name']) . ($d['ocr_status'] === 'completed' ? ', OCR confidence ' . e(pct($d['ocr_confidence'])) : ', ' . e($d['ocr_status'])) : 'Not uploaded' ?></small></div>
          <?php if ($d): ?><button class="btn btn-outline btn-sm" type="button" data-modal-open="doc<?= (int)$d['app_doc_id'] ?>"><?= icon('eye', 15) ?>View</button><?php else: ?><span class="badge badge-danger">Missing</span><?php endif; ?>
        </div>
        <?php if ($d): ?>
          <div class="modal" id="doc<?= (int)$d['app_doc_id'] ?>" aria-hidden="true" role="dialog"><div class="modal-panel wide">
            <div class="modal-head"><div><h2><?= e($rd['document_name']) ?></h2><p><?= e($d['original_name']) ?></p></div><button class="icon-btn" type="button" data-modal-close aria-label="Close"><?= icon('x', 18) ?></button></div>
            <div class="modal-body"><?= render_document_viewer($d, $rd['document_name'], true, document_name_match($app, $rd, $d), document_detail_checks($rd, $d), document_address_check($app, $rd, $d)) ?></div>
          </div></div>
        <?php endif; ?>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="stack">
    <div class="card">
      <div class="row-between mb-2"><h2>Status</h2><?= app_status_badge($app['status']) ?></div>
      <?= render_app_timeline($app) ?>
    </div>
    <?php if ($ver): ?>
    <div class="card">
      <h2 class="mb-2">Verification record</h2>
      <dl class="kv">
        <dt>Queue no.</dt><dd>#<?= (int)$ver['queue_no'] ?></dd>
        <dt>Decision</dt><dd><?= e(decision_label($ver['decision'])) ?></dd>
        <dt>Final result</dt><dd><?= result_badge($ver['final_result']) ?></dd>
        <dt>Verified by</dt><dd><?= e($ver['secretary_name']) ?></dd>
        <dt>Verified on</dt><dd><?= e(fmt_datetime($ver['verified_at'])) ?></dd>
      </dl>
      <p class="mt-2" style="font-size:14px"><strong>Remarks:</strong> <?= e($ver['remarks']) ?></p>
      <?php if ($ver['recommendation']): ?><p class="mt-1" style="font-size:14px"><strong>Recommendation:</strong> <?= e($ver['recommendation']) ?></p><?php endif; ?>
      <p class="tiny muted mt-2"><?= icon('lock', 13) ?> Verification records are permanent and cannot be edited.</p>
    </div>
    <?php endif; ?>
    <?php if ($res): ?>
    <div class="card">
      <h2 class="mb-2">Residency verification</h2>
      <dl class="kv">
        <dt>Result</dt><dd><?= $res['result'] === 'verified' ? '<span class="badge badge-success">Verified</span>' : '<span class="badge badge-danger">Not verified</span>' ?></dd>
        <dt>Declared</dt><dd><?= e($res['declared_address']) ?></dd>
        <dt>Coverage</dt><dd><?= $res['coverage_result'] === 'within' ? 'Within' : 'Outside' ?></dd>
        <dt>Document</dt><dd><?= e($res['document_reviewed'] ?: '—') ?></dd>
        <dt>By</dt><dd><?= e($res['verifier']) ?>, <?= e(fmt_datetime($res['verified_at'])) ?></dd>
      </dl>
      <?php if ($res['remarks']): ?><p class="mt-2 tiny"><?= e($res['remarks']) ?></p><?php endif; ?>
    </div>
    <?php endif; ?>
    <div class="card">
      <h2 class="mb-2">Applicant</h2>
      <dl class="kv">
        <dt>Account</dt><dd><?= e($app['resident_name']) ?> (<?= e($app['resident_username']) ?>)</dd>
        <dt>Date of birth</dt><dd><?= e(fmt_date($app['birthdate'])) ?> (<?= (int)age_on($app['birthdate']) ?>)</dd>
        <dt>Address</dt><dd><?= e(declared_address($app)) ?></dd>
        <dt>Contact</dt><dd><?= e($app['contact_no']) ?></dd>
        <dt>Monthly income</dt><dd><?= e(money($app['monthly_income'])) ?></dd>
        <dt>Household</dt><dd><?= (int)$app['household_size'] ?> members</dd>
        <dt>Employment</dt><dd><?= e($app['employment_status']) ?></dd>
        <dt>Sector</dt><dd><?= e($app['sector']) ?></dd>
        <dt>Submitted</dt><dd><?= e(fmt_datetime($app['submitted_at'])) ?></dd>
      </dl>
    </div>
  </div>
</div>
<?php page_end();
