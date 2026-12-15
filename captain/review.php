<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('captain');

$id = input_int('id');
$program = find_program($id) ?? not_found('Program not found.');
$criteria = program_criteria($id);
$docs = program_documents($id);
$error = null;

if (is_post()) {
    verify_csrf();
    $action = (string)input('action');
    $remarks = trim(str_limit((string)input('remarks'), 2000));
    try {
        tx(function () use ($id, $action, $remarks, $user) {
            $p = q_one('SELECT * FROM programs WHERE program_id = ?' . DB::forUpdate(), [$id]);
            if (!$p || $p['status'] !== 'pending_approval') {
                throw new DomainException('This program is no longer waiting for approval.');
            }
            $ts = now();
            if ($action === 'approve') {
                if (!empty($p['end_date']) && $p['end_date'] < today()) {
                    throw new DomainException('The application period has already ended. Return the program so the Secretary can update the dates.');
                }
                q("UPDATE programs SET status = 'published', approved_by = ?, approved_at = ?, captain_remarks = ?, updated_at = ? WHERE program_id = ?", [(int)$user['user_id'], $ts, $remarks ?: null, $ts, $id]);
                q("INSERT INTO program_reviews (program_id, user_id, action, remarks, created_at) VALUES (?, ?, 'approved', ?, ?)", [$id, (int)$user['user_id'], $remarks ?: null, $ts]);
                notify((int)$p['encoded_by'], 'Program approved and published', '“' . $p['title'] . '” was approved by the Barangay Captain and is now visible to residents.', 'secretary/program-view.php?id=' . $id, 'success');
                $residents = q_all("SELECT user_id FROM users WHERE role = 'resident' AND is_active = 1");
                foreach ($residents as $r) {
                    notify((int)$r['user_id'], 'New program: ' . $p['title'], 'Applications are accepted ' . fmt_period($p['start_date'], $p['end_date']) . '.', 'resident/program.php?id=' . $id, 'info');
                }
                log_activity('program_approved', 'program', $id, $p['title']);
            } elseif ($action === 'return') {
                if (mb_strlen($remarks) < 5) {
                    throw new DomainException('Write remarks so the Secretary knows what to revise.');
                }
                q("UPDATE programs SET status = 'returned', captain_remarks = ?, updated_at = ? WHERE program_id = ?", [$remarks, $ts, $id]);
                q("INSERT INTO program_reviews (program_id, user_id, action, remarks, created_at) VALUES (?, ?, 'returned', ?, ?)", [$id, (int)$user['user_id'], $remarks, $ts]);
                notify((int)$p['encoded_by'], 'Program returned for revision', '“' . $p['title'] . '”: ' . $remarks, 'secretary/program-form.php?id=' . $id, 'danger');
                log_activity('program_returned', 'program', $id, $remarks);
            } else {
                throw new DomainException('Choose approve or return.');
            }
        });
        flash('success', $action === 'approve' ? 'Program approved and published to residents.' : 'Program returned to the Secretary for revision.');
        redirect('captain/approvals.php');
    } catch (DomainException $e) {
        $error = $e->getMessage();
    }
}

$pending = $program['status'] === 'pending_approval';

if (is_partial()) {
    partial_head($program['title'], 'Encoded by ' . $program['encoded_by_name'] . ($program['submitted_at'] ? ', ' . time_ago($program['submitted_at']) : ''));
    ?>
    <form method="post" action="<?= e(url('captain/review.php?id=' . $id)) ?>">
      <?= csrf_field() ?>
      <div class="modal-body">
        <div class="grid grid-3" style="gap:10px">
          <div class="pipe-step no-arrow"><span>Amount</span><strong style="font-size:20px"><?= e(money($program['amount'])) ?></strong></div>
          <div class="pipe-step no-arrow"><span>Period</span><strong style="font-size:15px"><?= e(fmt_period($program['start_date'], $program['end_date'])) ?></strong></div>
          <div class="pipe-step no-arrow"><span>Slots</span><strong style="font-size:20px"><?= $program['slots'] ? (int)$program['slots'] : 'No limit' ?></strong></div>
        </div>
        <p class="mt-3"><?= nl2br(e($program['description'])) ?></p>
        <div class="row mt-2"><?= program_status_badge($program['status']) ?><span class="badge badge-brand"><?= icon('home-check', 13) ?><?= e(residency_modes()[$program['residency_requirement']][0]) ?></span></div>
        <div class="mt-3"><?= render_requirements($criteria, $docs, (string)($program['residency_requirement'] ?? 'none')) ?></div>
        <?php if ($pending): ?>
          <div class="field mt-3"><label for="remarksP">Remarks</label><textarea class="textarea" id="remarksP" name="remarks" placeholder="Required when returning"></textarea></div>
        <?php endif; ?>
      </div>
      <div class="modal-foot">
        <?php if ($pending): ?>
          <button class="btn btn-danger-outline" type="submit" name="action" value="return" data-tip="Send back with your remarks"><?= icon('undo', 16) ?>Return</button>
          <button class="btn btn-primary" type="submit" name="action" value="approve" data-tip="Residents can see it right away"><?= icon('check-circle', 16) ?>Approve &amp; Publish</button>
        <?php else: ?>
          <button class="btn btn-outline" type="button" data-modal-close>Close</button>
        <?php endif; ?>
      </div>
    </form>
    <?php
    exit;
}
page_start([
    'title' => 'Review program: ' . $program['title'],
    'subtitle' => 'Encoded by ' . $program['encoded_by_name'] . ($program['submitted_at'] ? ', submitted ' . fmt_datetime($program['submitted_at']) : '') . '.',
    'active' => 'approvals',
    'back' => ['captain/approvals.php', 'Program approval'],
]);
?>
<?php if ($error): ?><div class="alert alert-danger mb-3"><?= icon('alert-circle', 18) ?><span><?= e($error) ?></span></div><?php endif; ?>
<?php if (!$pending): ?><div class="alert alert-brand mb-3"><?= icon('info', 18) ?><span>This program is <?= e(strtolower(program_status_meta($program['status'])[0])) ?>. No decision is needed.</span></div><?php endif; ?>

<div class="grid grid-main">
  <div class="card">
    <div class="detail-hero">
      <div>
        <p class="muted tiny">Assistance amount</p>
        <div class="big-amount"><?= e(money($program['amount'])) ?></div>
        <p class="muted"><?= $program['slots'] ? (int)$program['slots'] . ' beneficiary slots' : 'No slot limit' ?> · <?= e($program['category']) ?></p>
      </div>
      <dl class="kv" style="min-width:260px">
        <dt>Application period</dt><dd><?= e(fmt_period($program['start_date'], $program['end_date'])) ?></dd>
        <dt>Status</dt><dd><?= program_status_badge($program['status']) ?></dd>
        <?php if ($program['slots']): ?><dt>Total budget</dt><dd><?= e(money((float)$program['amount'] * (int)$program['slots'])) ?></dd><?php endif; ?>
      </dl>
    </div>
    <hr>
    <h3 class="mb-2">Description</h3>
    <p><?= nl2br(e($program['description'])) ?></p>
    <?php if ($program['assistance_details']): ?><h3 class="mt-3 mb-2">Assistance details</h3><p><?= nl2br(e($program['assistance_details'])) ?></p><?php endif; ?>
    <h3 class="mt-3 mb-2">Eligibility requirements</h3>
    <?= render_requirements($criteria, $docs, (string)($program['residency_requirement'] ?? 'none')) ?>
  </div>
  <div class="stack">
    <?php if ($pending): ?>
    <form class="card" method="post" id="reviewForm">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="approve">
      <h2>Your decision</h2>
      <p class="muted tiny mt-1">Approving publishes the program to residents immediately. Returning sends it back to the Secretary with your remarks.</p>
      <div class="field mt-2"><label for="remarks">Captain remarks</label><textarea class="textarea" id="remarks" name="remarks" placeholder="Optional when approving, required when returning"><?= e((string)input('remarks')) ?></textarea></div>
      <div class="stack mt-3" style="gap:10px">
        <button class="btn btn-primary btn-block" type="button" data-modal-open="confirmApprove"><?= icon('check-circle', 18) ?>Approve and publish</button>
        <button class="btn btn-danger-outline btn-block" type="button" data-modal-open="confirmReturn"><?= icon('undo', 18) ?>Return to Secretary</button>
      </div>
    </form>
    <?php endif; ?>
    <div class="card">
      <h2 class="mb-2">Approval history</h2>
      <?= render_review_history($id) ?>
    </div>
  </div>
</div>

<?php if ($pending): ?>
<div class="modal" id="confirmApprove" aria-hidden="true" role="dialog">
  <div class="modal-panel">
    <div class="modal-head"><div><h2>Approve and publish?</h2><p>Residents will see “<?= e($program['title']) ?>” and can apply from <?= e(fmt_date($program['start_date'])) ?>.</p></div><button class="icon-btn" type="button" data-modal-close aria-label="Close"><?= icon('x', 18) ?></button></div>
    <div class="modal-foot"><button class="btn btn-outline" type="button" data-modal-close>Cancel</button><button class="btn btn-primary" type="button" data-review-submit="approve"><?= icon('check-circle', 16) ?>Approve and publish</button></div>
  </div>
</div>
<div class="modal" id="confirmReturn" aria-hidden="true" role="dialog">
  <div class="modal-panel">
    <div class="modal-head"><div><h2>Return to the Secretary?</h2><p>Your remarks are sent with the program so it can be revised.</p></div><button class="icon-btn" type="button" data-modal-close aria-label="Close"><?= icon('x', 18) ?></button></div>
    <div class="modal-foot"><button class="btn btn-outline" type="button" data-modal-close>Cancel</button><button class="btn btn-danger" type="button" data-review-submit="return"><?= icon('undo', 16) ?>Return program</button></div>
  </div>
</div>
<script>
document.addEventListener('click', function (e) {
  var b = e.target.closest('[data-review-submit]');
  if (!b) return;
  var f = document.getElementById('reviewForm');
  if (b.dataset.reviewSubmit === 'return' && document.getElementById('remarks').value.trim().length < 5) {
    window.Ayuda.closeModal(b.closest('.modal'));
    window.Ayuda.toast('Write remarks so the Secretary knows what to revise.', 'warning');
    document.getElementById('remarks').focus();
    return;
  }
  f.querySelector('[name=action]').value = b.dataset.reviewSubmit;
  b.classList.add('is-loading');
  f.submit();
});
</script>
<?php endif; ?>
<?php page_end();
