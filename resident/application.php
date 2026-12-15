<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('resident');

$id = input_int('id');
$app = find_application($id);
if (!$app || (int)$app['resident_id'] !== (int)$user['user_id']) {
    not_found('Application not found.');
}

if (is_post() && input('action') === 'resubmit') {
    verify_csrf();
    try {
        $r = submit_for_validation($id, (int)$user['user_id']);
        flash($r['queue_no'] ? 'success' : 'warning', $r['queue_no']
            ? 'All requirements satisfied. You are No. ' . $r['queue_no'] . ' in the FCFS verification queue.'
            : 'Still ' . $r['passed'] . ' of ' . $r['total'] . ' requirements satisfied. Check the remarks below.');
    } catch (DomainException $e) {
        flash('error', $e->getMessage());
    }
    redirect('resident/application.php?id=' . $id);
}

$editable = application_is_editable($app);
$last = latest_validation($id);
$reqDocs = program_documents((int)$app['program_id']);
$docs = application_documents($id);
$ver = q_one('SELECT v.*, u.full_name AS secretary_name FROM verifications v JOIN users u ON u.user_id = v.secretary_id WHERE v.application_id = ?', [$id]);
$pct = (float)$app['compliance_pct'];
$resCheck = array_values(array_filter($last['checks'], fn($c) => $c['check_type'] === 'residency'))[0] ?? null;
$resRec = null;
try { $resRec = q_one('SELECT * FROM residency_verifications WHERE application_id = ?', [$id]); } catch (Throwable) {}

$actions = '';
if ($editable && $app['status'] === 'draft') {
    $actions = '<a class="btn btn-primary" href="' . e(url('resident/apply.php?id=' . $id . '&step=3')) . '">' . icon('upload', 16) . 'Continue Application</a>';
}

page_start([
    'title' => $app['status'] === 'needs_correction' ? 'Application needs correction' : 'Application ' . $app['reference_no'],
    'subtitle' => $app['program_title'] . ', application ' . $app['reference_no'],
    'active' => in_array($app['status'], ['draft', 'needs_correction', 'in_queue'], true) ? 'tracking' : 'history',
    'back' => ['resident/tracking.php', 'My Applications'],
    'actions' => $actions,
]);
?>
<?php if ($app['status'] === 'needs_correction' && $editable): ?>
  <div class="alert alert-warning mb-3"><?= icon('alert-triangle', 18) ?><div><strong>Correct and resubmit before <?= e(fmt_date($app['end_date'])) ?></strong>You join the FCFS queue once every requirement is met.</div></div>
<?php elseif ($app['status'] === 'closed_incomplete'): ?>
  <div class="alert alert-danger mb-3"><?= icon('x-circle', 18) ?><div><strong>Application period ended</strong>It did not reach 100% before <?= e(fmt_date($app['end_date'])) ?>.</div></div>
<?php elseif ($app['status'] === 'approved'): ?>
  <div class="alert alert-success mb-3"><?= icon('award', 18) ?><div><strong>You are a beneficiary</strong>Wait for the release announcement of <?= e(money($app['program_amount'])) ?>. Bring your original documents.</div></div>
<?php elseif ($app['status'] === 'waitlisted'): ?>
  <div class="alert alert-warning mb-3"><?= icon('clock', 18) ?><div><strong>Endorsed and waitlisted</strong>All slots were filled by applicants ahead of you in the FCFS order.</div></div>
<?php endif; ?>

<div class="grid grid-main">
  <div class="stack">
    <div class="card" data-tabs>
      <div class="tabs-inline" role="tablist" aria-label="Application details">
        <button type="button" role="tab" aria-selected="true" aria-controls="tabChecks" id="tChecks">Checks</button>
        <button type="button" role="tab" aria-selected="false" aria-controls="tabDocs" id="tDocs">Documents <span class="badge badge-muted"><?= count($docs) ?>/<?= count($reqDocs) ?></span></button>
      </div>
      <div id="tabChecks" role="tabpanel" aria-labelledby="tChecks">
      <div class="row-between"><h2>Requirements satisfied</h2><span class="strong num" style="color:var(--<?= $pct >= 100 ? 'success' : 'warning' ?>)"><?= e(pct($pct)) ?> (<?= (int)$app['passed_checks'] ?> of <?= (int)$app['total_checks'] ?>)</span></div>
      <div class="mt-2"><?= progress_bar($pct) ?></div>
      <div class="mt-3"><?= render_checks_table($last['checks']) ?></div>
      <?php if ($last['run_no']): ?><p class="tiny muted mt-2">Run <?= (int)$last['run_no'] ?>, <?= e(fmt_datetime($app['last_validated_at'])) ?></p><?php endif; ?>
      <?php if ($editable): ?>
      <div class="form-actions">
        <div class="row">
          <a class="btn btn-outline" href="<?= e(url('resident/apply.php?id=' . $id . '&step=2')) ?>"><?= icon('pencil', 16) ?>Edit Information</a>
          <a class="btn btn-outline" href="<?= e(url('resident/apply.php?id=' . $id . '&step=3')) ?>"><?= icon('upload', 16) ?>Upload Document</a>
        </div>
        <?php if ($app['status'] === 'needs_correction'): ?>
        <form method="post" data-confirm="confirmResubmit"><?= csrf_field() ?><input type="hidden" name="action" value="resubmit"><button class="btn btn-primary" type="submit"><?= icon('refresh', 16) ?>Resubmit</button></form>
        <?php endif; ?>
      </div>
      <?php endif; ?>
      </div>

      <div id="tabDocs" role="tabpanel" aria-labelledby="tDocs" hidden>
      <?php foreach ($reqDocs as $rd): $d = $docs[(int)$rd['req_doc_id']] ?? null; ?>
        <div class="doc-chip">
          <div style="min-width:0"><strong><?= e($rd['document_name']) ?></strong>
            <small><?= $d ? e($d['original_name']) . ($d['ocr_status'] === 'completed' ? ', OCR confidence ' . e(pct($d['ocr_confidence'])) : ($d['ocr_status'] === 'failed' ? ', text not extracted' : ', not scanned')) : 'Not uploaded' ?></small></div>
          <?php if ($d): ?><button class="btn btn-ghost btn-sm" type="button" data-modal-open="doc<?= (int)$d['app_doc_id'] ?>"><?= icon('eye', 15) ?>View Details</button><?php else: ?><span class="badge badge-danger">Missing</span><?php endif; ?>
        </div>
        <?php if ($d): ?>
          <div class="modal" id="doc<?= (int)$d['app_doc_id'] ?>" aria-hidden="true" role="dialog"><div class="modal-panel wide">
            <div class="modal-head"><div><h2><?= e($rd['document_name']) ?></h2><p><?= e($d['original_name']) ?>, uploaded <?= e(fmt_datetime($d['uploaded_at'])) ?></p></div><button class="icon-btn" type="button" data-modal-close aria-label="Close"><?= icon('x', 18) ?></button></div>
            <div class="modal-body"><?= render_document_viewer($d, $rd['document_name'], true, document_name_match($app, $rd, $d), document_detail_checks($rd, $d), document_address_check($app, $rd, $d)) ?></div>
          </div></div>
        <?php endif; ?>
      <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="stack">
    <div class="card">
      <div class="row-between mb-2"><h2>Application progress</h2><?= app_status_badge($app['status']) ?></div>
      <?= render_app_timeline($app) ?>
    </div>
    <?php if ($app['queue_no']): ?>
    <div class="card">
      <h3>FCFS queue</h3>
      <div class="row mt-2" style="justify-content:space-between;align-items:flex-end">
        <span class="big-queue">#<?= (int)$app['queue_no'] ?></span>
        <div style="text-align:right"><p class="muted tiny">First reached 100% on</p><strong><?= e(fmt_datetime($app['compliant_at'])) ?></strong></div>
      </div>
      <p class="tiny muted mt-2">Order is automatic and cannot be bypassed.</p>
    </div>
    <?php endif; ?>
    <?php if ($resCheck || $resRec): ?>
    <div class="card">
      <div class="row-between"><h3>Residency</h3>
        <?php if ($resRec): ?><?= $resRec['result'] === 'verified' ? '<span class="badge badge-success">' . icon('badge-check', 12) . 'Verified</span>' : '<span class="badge badge-danger">Not verified</span>' ?>
        <?php elseif ($resCheck): ?><?= $resCheck['passed'] ? '<span class="badge badge-muted" data-tip="The Secretary verifies residency during review">Pending verification</span>' : '<span class="badge badge-warning">Needs correction</span>' ?><?php endif; ?></div>
      <div class="list-row mt-2"><span class="list-ic"><?= icon('map-pin', 16) ?></span><span class="grow"><strong><?= e(declared_address($app)) ?></strong><small><?= e($resRec ? ($resRec['remarks'] ?: ($resRec['coverage_result'] === 'within' ? 'Within service coverage' : 'Outside service coverage')) : (string)($resCheck['remarks'] ?? '')) ?></small></span></div>
    </div>
    <?php endif; ?>
    <?php if ($ver): ?>
    <div class="card">
      <h3>Secretary verification</h3>
      <dl class="kv mt-2">
        <dt>Decision</dt><dd><?= e(decision_label($ver['decision'])) ?></dd>
        <dt>Final result</dt><dd><?= result_badge($ver['final_result']) ?></dd>
        <dt>Verified on</dt><dd><?= e(fmt_datetime($ver['verified_at'])) ?></dd>
      </dl>
      <p class="mt-2" style="font-size:14px"><strong>Remarks:</strong> <?= e($ver['remarks']) ?></p>
    </div>
    <?php endif; ?>
    <div class="card">
      <h3>Applicant information</h3>
      <dl class="kv mt-2">
        <dt>Name</dt><dd><?= e(full_name_of($app)) ?></dd>
        <dt>Date of birth</dt><dd><?= e(fmt_date($app['birthdate'])) ?> (<?= (int)age_on($app['birthdate']) ?>)</dd>
        <dt>Address</dt><dd><?= e(declared_address($app)) ?></dd>
        <dt>Monthly income</dt><dd><?= e(money($app['monthly_income'])) ?></dd>
        <dt>Household</dt><dd><?= (int)$app['household_size'] ?> members</dd>
        <dt>Employment</dt><dd><?= e($app['employment_status']) ?></dd>
      </dl>
    </div>
  </div>
</div>

<div class="modal" id="confirmResubmit" aria-hidden="true" role="dialog">
  <div class="modal-panel">
    <div class="modal-head"><div><h2>Resubmit?</h2><p>Everything is checked again. At 100% you join the FCFS queue now.</p></div><button class="icon-btn" type="button" data-modal-close aria-label="Close"><?= icon('x', 18) ?></button></div>
    <div class="modal-foot"><button class="btn btn-outline" type="button" data-modal-close>Review again</button><button class="btn btn-primary" type="button" data-confirm-submit><?= icon('refresh', 16) ?>Resubmit</button></div>
  </div>
</div>
<?php page_end();
