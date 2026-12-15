<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('captain');

$pending = q_all(
    "SELECT p.*, u.full_name AS encoded_by_name,
            (SELECT COUNT(*) FROM eligibility_criteria c WHERE c.program_id = p.program_id) AS criteria_count,
            (SELECT COUNT(*) FROM required_documents d WHERE d.program_id = p.program_id) AS doc_count
       FROM programs p JOIN users u ON u.user_id = p.encoded_by
      WHERE p.status = 'pending_approval' ORDER BY p.submitted_at ASC"
);
$recent = q_all(
    "SELECT r.*, p.title FROM program_reviews r JOIN programs p ON p.program_id = r.program_id
      WHERE r.action IN ('approved','returned') ORDER BY r.created_at DESC, r.review_id DESC LIMIT 8"
);

page_start([
    'title' => 'Program approval',
    'subtitle' => 'Review programs encoded by the Secretary. Approved programs are published to residents right away.',
    'active' => 'approvals',
]);
?>
<div class="card card-flush">
  <div class="card-head"><div><h2>Programs awaiting approval</h2><p>Oldest submissions first.</p></div><span class="badge badge-warning badge-lg"><?= count($pending) ?> pending</span></div>
  <?php if (!$pending): ?>
    <?= empty_state('You are all caught up', 'There are no programs waiting for your approval.', 'stamp') ?>
  <?php else: ?>
  <div class="table-wrap"><table class="table stack-sm">
    <thead><tr><th>Program</th><th>Encoded by</th><th>Amount</th><th>Application period</th><th class="t-center">Criteria</th><th class="t-center">Documents</th><th class="t-right">Action</th></tr></thead>
    <tbody>
    <?php foreach ($pending as $p): ?>
      <tr>
        <td data-label="Program"><span class="cell-title"><?= e($p['title']) ?></span><span class="cell-sub">Submitted <?= e(time_ago($p['submitted_at'])) ?></span></td>
        <td data-label="Encoded by"><?= e($p['encoded_by_name']) ?></td>
        <td data-label="Amount" class="num"><?= e(money($p['amount'])) ?></td>
        <td data-label="Period"><?= e(fmt_period($p['start_date'], $p['end_date'])) ?></td>
        <td data-label="Criteria" class="t-center num"><?= (int)$p['criteria_count'] ?></td>
        <td data-label="Documents" class="t-center num"><?= (int)$p['doc_count'] ?></td>
        <td data-label="" class="t-right"><a class="btn btn-primary btn-sm" href="<?= e(url('captain/review.php?id=' . (int)$p['program_id'])) ?>" data-remote="modal"><?= icon('stamp', 15) ?>Review</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>

<div class="card">
  <h2 class="mb-2">Your recent decisions</h2>
  <?php if (!$recent): ?><p class="muted">No decisions recorded yet.</p><?php else: ?>
  <div class="table-wrap"><table class="table stack-sm">
    <thead><tr><th>Program</th><th>Decision</th><th>Remarks</th><th>Date</th></tr></thead>
    <tbody><?php foreach ($recent as $r): ?>
      <tr><td data-label="Program" class="cell-title"><?= e($r['title']) ?></td>
      <td data-label="Decision"><?= $r['action'] === 'approved' ? '<span class="badge badge-success">Approved</span>' : '<span class="badge badge-danger">Returned</span>' ?></td>
      <td data-label="Remarks" class="muted"><?= e($r['remarks'] ?: '—') ?></td>
      <td data-label="Date"><?= e(fmt_datetime($r['created_at'])) ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</div>
<?php page_end();
