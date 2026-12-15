<?php
/**
 * Human verification and endorsement, strictly in FCFS order.
 * Only the application at the head of the queue can be opened for verification.
 */
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('secretary');

$head = queue_head();
$id = input_int('id');

if (is_post()) {
    verify_csrf();
    $appId = input_int('application_id');
    if (empty($_POST['documents_reviewed'])) {
        flash('error', 'Tick “I reviewed every document” before saving.');
        redirect('secretary/verify.php?id=' . $appId);
    }
    try {
        $residency = ['result' => (string)input('residency_result'), 'remarks' => str_limit((string)input('residency_remarks'), 1000)];
        $r = verify_application($appId, (int)$user['user_id'], (string)input('decision'), (string)input('remarks'), (string)input('recommendation'), $residency, !empty($_POST['names_confirmed']));
        $msg = [
            'approved' => 'Queue No. ' . $r['queue_no'] . ' endorsed and approved.',
            'waitlisted' => 'Queue No. ' . $r['queue_no'] . ' endorsed. Slots are full, so the applicant is waitlisted.',
            'not_approved' => 'Queue No. ' . $r['queue_no'] . ' recorded as not endorsed.',
        ][$r['final_result']];
        flash('success', $msg);
        redirect(queue_head() ? 'secretary/verify.php' : 'secretary/queue.php');
    } catch (DomainException $e) {
        flash('error', $e->getMessage());
        redirect(str_contains($e->getMessage(), 'bypassed') ? 'secretary/queue.php' : 'secretary/verify.php?id=' . $appId);
    }
}

if (!$head) {
    page_start(['title' => 'Verification', 'active' => 'verify']);
    echo '<div class="card">' . empty_state('No one to verify', 'Applications appear here once they reach 100%.', 'user-check', '<a class="btn btn-outline" href="' . e(url('secretary/queue.php')) . '">Open Queue</a>') . '</div>';
    page_end();
    exit;
}
if (!$id) {
    redirect('secretary/verify.php?id=' . (int)$head['application_id']);
}
if ($id !== (int)$head['application_id']) {
    $other = q_one('SELECT q.queue_no FROM fcfs_queue q WHERE q.application_id = ?', [$id]);
    log_activity('fcfs_bypass_blocked', 'application', $id, 'opened while head is #' . $head['queue_no']);
    page_start(['title' => 'Verification', 'active' => 'verify']);
    echo '<div class="card">' . empty_state(
        $other ? 'Queue No. ' . (int)$other['queue_no'] . ' is locked' : 'Not waiting for verification',
        'Verify Queue No. ' . (int)$head['queue_no'] . ' (' . full_name_of($head) . ') first. FCFS order cannot be bypassed.',
        'lock',
        '<a class="btn btn-primary" href="' . e(url('secretary/verify.php?id=' . (int)$head['application_id'])) . '">Go to No. ' . (int)$head['queue_no'] . '</a>'
    ) . '</div>';
    page_end();
    exit;
}

$app = find_application($id);
$reqDocs = program_documents((int)$app['program_id']);
$docs = application_documents($id);
$last = latest_validation($id);
$position = queue_position($id);
$program = find_program((int)$app['program_id']);
$approvedCount = (int)q_val("SELECT COUNT(*) FROM applications WHERE program_id = ? AND final_result = 'approved'", [(int)$app['program_id']]);
$slotsLeft = $program['slots'] ? max(0, (int)$program['slots'] - $approvedCount) : -1;
$resMode = (string)$program['residency_requirement'];
$proofs = array_values(array_filter($reqDocs, fn($d) => (int)$d['is_residency_proof'] === 1));
$inCoverage = address_in_coverage($app['barangay'], $app['municipality'], $app['province']);
$evidence = $resMode !== 'none' ? residency_ocr_evidence($app, $proofs ?: $reqDocs) : null;
$flaggedNames = flagged_name_checks($id);
$nameMatches = [];
$detailMatches = [];
foreach ($reqDocs as $rd) {
    $nameMatches[(int)$rd['req_doc_id']] = document_name_match($app, $rd, $docs[(int)$rd['req_doc_id']] ?? null);
    $detailMatches[(int)$rd['req_doc_id']] = document_detail_checks($rd, $docs[(int)$rd['req_doc_id']] ?? null);
}

page_start([
    'title' => 'Verify Queue No. ' . (int)$app['queue_no'],
    'subtitle' => full_name_of($app) . ', ' . $app['program_title'],
    'active' => 'verify',
    'actions' => '<span class="badge badge-info badge-lg" data-tip="Position ' . (int)$position . ' in line">' . icon('list-ordered', 15) . 'Next in queue</span>'
        . '<button class="btn btn-primary" type="button" data-modal-open="decisionModal">' . icon('badge-check', 17) . 'Record Decision</button>',
]);
?>
<div class="grid grid-main-r">
  <div class="stack">
    <div class="card">
      <div class="card-head"><h2>Applicant</h2><span class="badge badge-success"><?= e(pct($app['compliance_pct'])) ?> compliant</span></div>
      <dl class="kv">
        <dt>Reference</dt><dd><?= e($app['reference_no']) ?></dd>
        <dt>Born</dt><dd><?= e(fmt_date($app['birthdate'])) ?> (<?= (int)age_on($app['birthdate']) ?>)</dd>
        <dt>Address</dt><dd><?= e(declared_address($app)) ?></dd>
        <dt>Contact</dt><dd><?= e($app['contact_no']) ?></dd>
        <dt>Monthly income</dt><dd><?= e(money($app['monthly_income'])) ?></dd>
        <dt>Household</dt><dd><?= (int)$app['household_size'] ?> members</dd>
        <dt>Employment, sector</dt><dd><?= e($app['employment_status']) ?>, <?= e($app['sector']) ?></dd>
        <dt>Reached 100%</dt><dd><?= e(fmt_datetime($app['compliant_at'])) ?></dd>
        <dt>Slots</dt><dd><?= $program['slots'] ? $approvedCount . ' of ' . (int)$program['slots'] . ' filled' : 'No limit' ?></dd>
      </dl>
    </div>
    <div class="card">
      <h2 class="mb-2">Documents</h2>
      <?php foreach ($reqDocs as $rd): $d = $docs[(int)$rd['req_doc_id']] ?? null; ?>
        <div class="doc-chip">
          <div style="min-width:0"><strong><?= e($rd['document_name']) ?><?= (int)$rd['is_residency_proof'] ? ' <span class="badge badge-brand">Residency</span>' : '' ?></strong><small><?= $d ? e($d['original_name']) . ', OCR ' . e(pct($d['ocr_confidence'] ?? 0)) : 'Not uploaded' ?></small><?= name_match_badge($nameMatches[(int)$rd['req_doc_id']] ?? null) ?> <?= details_badge($detailMatches[(int)$rd['req_doc_id']] ?? null) ?></div>
          <?php if ($d): ?><button class="btn btn-outline btn-sm" type="button" data-modal-open="doc<?= (int)$d['app_doc_id'] ?>"><?= icon('eye', 15) ?>Review</button><?php endif; ?>
        </div>
        <?php if ($d): ?>
          <div class="modal" id="doc<?= (int)$d['app_doc_id'] ?>" aria-hidden="true" role="dialog"><div class="modal-panel wide">
            <div class="modal-head"><div><h2><?= e($rd['document_name']) ?></h2><p>Original beside OCR text</p></div><button class="icon-btn" type="button" data-modal-close aria-label="Close"><?= icon('x', 18) ?></button></div>
            <div class="modal-body"><?= render_document_viewer($d, $rd['document_name'], true, $nameMatches[(int)$rd['req_doc_id']] ?? null, $detailMatches[(int)$rd['req_doc_id']] ?? null, document_address_check($app, $rd, $d)) ?></div>
          </div></div>
        <?php endif; ?>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="card">
    <div class="card-head"><h2>Automated checks</h2><span class="tiny muted">Assistive only</span></div>
    <?= render_checks_table($last['checks']) ?>
  </div>
</div>

<div class="modal" id="decisionModal" aria-hidden="true" role="dialog" aria-labelledby="decTitle">
  <form class="modal-panel" method="post" id="verifyForm">
    <div class="modal-head"><div><h2 id="decTitle">Record decision</h2><p>Queue No. <?= (int)$app['queue_no'] ?>, <?= e(full_name_of($app)) ?></p></div><button class="icon-btn" type="button" data-modal-close aria-label="Close"><?= icon('x', 18) ?></button></div>
    <div class="modal-body stack" style="gap:16px">
      <?= csrf_field() ?>
      <input type="hidden" name="application_id" value="<?= $id ?>">
      <?php if ($resMode !== 'none'): ?>
        <div>
          <span class="label">Residency</span>
          <div class="residency-box mt-1">
            <dl class="kv tiny">
              <dt>Declared</dt><dd><?= e(declared_address($app)) ?></dd>
              <dt>Coverage</dt><dd><?= $inCoverage ? '<span class="badge badge-success">Within service coverage</span>' : '<span class="badge badge-danger">Outside service coverage</span>' ?></dd>
              <dt>On document</dt><dd><?= e($evidence ?: 'Address not found by OCR') ?></dd>
            </dl>
            <div class="grid grid-2" style="gap:8px">
              <label class="choice"><input type="radio" name="residency_result" value="verified" required><span><strong>Verified</strong><small>I checked the original document</small></span></label>
              <label class="choice"><input type="radio" name="residency_result" value="not_verified"><span><strong>Not verified</strong><small>Evidence does not support it</small></span></label>
            </div>
            <input class="input" name="residency_remarks" placeholder="Residency note (optional)">
          </div>
        </div>
      <?php endif; ?>
      <?php if ($flaggedNames):
          $anyName = (bool)array_filter($flaggedNames, fn($fc) => check_display_status($fc) === 'possible_match');
          $anyDetail = (bool)array_filter($flaggedNames, fn($fc) => array_filter($detailMatches[(int)$fc['req_doc_id']] ?? [], fn($dt) => $dt['status'] === 'possible'));
          $what = $anyName && $anyDetail ? 'names and details' : ($anyDetail ? 'details' : 'names'); ?>
        <div>
          <span class="label"><?= e(ucfirst($what)) ?> to confirm</span>
          <div class="residency-box mt-1">
            <?php foreach ($flaggedNames as $fc):
                $nm = $nameMatches[(int)$fc['req_doc_id']] ?? null;
                $nameFlag = $nm && $nm['status'] === 'possible';
                $dts = array_filter($detailMatches[(int)$fc['req_doc_id']] ?? [], fn($dt) => $dt['status'] === 'possible'); ?>
              <div class="list-row"><span class="list-ic"><?= icon('alert-triangle', 16) ?></span><span class="grow"><strong><?= e($fc['requirement_label']) ?></strong>
                <?php if ($nameFlag): ?><small>Name · Application: <?= e($nm['registered']) ?> · Document: “<?= e((string)$nm['found']) ?>”</small>
                  <?php if ($nm['reasons']): ?><small><?= e(ucfirst(implode('; ', $nm['reasons']))) ?></small><?php endif; ?><?php endif; ?>
                <?php foreach ($dts as $dt): ?><small><?= e($dt['label']) ?> · needs <?= e($dt['expected']) ?>: <?= e($dt['reason']) ?></small><?php endforeach; ?>
                <?php if (!$nameFlag && !$dts): ?><small><?= e($fc['remarks']) ?></small><?php endif; ?></span></div>
            <?php endforeach; ?>
            <label class="check"><input type="checkbox" name="names_confirmed" value="1" id="namesConfirmed">I compared these <?= e($what) ?> with the original documents and they are correct for the applicant</label>
          </div>
        </div>
      <?php endif; ?>
      <div>
        <span class="label">Decision</span>
        <div class="grid grid-2 mt-1" style="gap:8px">
          <label class="choice" id="endorseChoice"><input type="radio" name="decision" value="endorsed" required><span><strong>Endorse</strong><small><?= $slotsLeft === 0 ? 'Slots full: will be waitlisted' : 'Approved as beneficiary' ?></small></span></label>
          <label class="choice"><input type="radio" name="decision" value="not_endorsed"><span><strong>Not endorse</strong><small>Failed human review</small></span></label>
        </div>
        <span class="field-hint" id="endorseHint" hidden>Endorse needs verified residency.</span>
        <span class="field-hint" id="namesHint" hidden>Endorse needs the flagged items confirmed.</span>
      </div>
      <div class="field"><label for="remarks">Remarks<span class="req">*</span></label><textarea class="textarea" id="remarks" name="remarks" required minlength="5" rows="3" placeholder="What you checked"></textarea></div>
      <div class="field"><label for="recommendation">Recommendation</label><input class="input" id="recommendation" name="recommendation" placeholder="Optional note for the Captain"></div>
      <label class="check"><input type="checkbox" name="documents_reviewed" value="1" required>I reviewed every document</label>
    </div>
    <div class="alert alert-warning" id="confirmLine" style="margin:0 24px 12px" hidden><?= icon('alert-triangle', 18) ?><span></span></div>
    <div class="modal-foot"><span class="notice-lock"><?= icon('lock', 14) ?>Saved permanently</span><button class="btn btn-primary" type="submit" id="saveDecision"><?= icon('badge-check', 16) ?><span>Save Decision</span></button></div>
  </form>
</div>
<script>
(function () {
  var f = document.getElementById('verifyForm');
  function sync() {
    var r = f.querySelector('input[name="residency_result"]:checked');
    var block = r && r.value === 'not_verified';
    var e = f.querySelector('input[name="decision"][value="endorsed"]');
    e.disabled = block;
    if (block && e.checked) { e.checked = false; f.querySelector('input[name="decision"][value="not_endorsed"]').checked = true; }
    document.getElementById('endorseChoice').style.opacity = block ? '.5' : '';
    document.getElementById('endorseHint').hidden = !block;
    // Flagged names: required only when endorsing
    var nc = document.getElementById('namesConfirmed');
    if (nc) {
      var endorsing = e.checked;
      nc.required = endorsing;
      document.getElementById('namesHint').hidden = !(endorsing && !nc.checked);
    }
  }
  f.addEventListener('change', sync);

  // Two-step save: the first click shows what will be recorded, the second saves it
  var btn = document.getElementById('saveDecision'), line = document.getElementById('confirmLine'), armed = false;
  var who = <?= json_encode(full_name_of($app) . ' (Queue No. ' . (int)$app['queue_no'] . ')') ?>;
  function disarm() { armed = false; line.hidden = true; btn.querySelector('span').textContent = 'Save Decision'; }
  f.addEventListener('change', disarm);
  f.addEventListener('submit', function (ev) {
    if (armed) { btn.classList.add('is-loading'); return; }
    ev.preventDefault();
    delete f.dataset.submitting; // first click only previews the decision
    btn.classList.remove('is-loading');
    var d = f.querySelector('input[name="decision"]:checked').value === 'endorsed' ? 'Endorse' : 'Not endorse';
    line.querySelector('span').textContent = d + ' ' + who + '? This cannot be changed later.';
    line.hidden = false;
    btn.querySelector('span').textContent = 'Confirm ' + d;
    armed = true;
  });
})();
</script>
<?php page_end();
