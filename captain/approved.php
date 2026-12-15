<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('captain');

$programs = q_all(
    "SELECT p.*, u.full_name AS approved_by_name, e.full_name AS encoded_by_name,
            (SELECT COUNT(*) FROM applications a WHERE a.program_id = p.program_id) AS app_count
       FROM programs p
       LEFT JOIN users u ON u.user_id = p.approved_by
       JOIN users e ON e.user_id = p.encoded_by
      WHERE p.status = 'published' ORDER BY p.approved_at DESC"
);

page_start([
    'title' => 'Approved programs',
    'subtitle' => 'Every program you have approved, with the date and remarks of the approval.',
    'active' => 'approved',
]);
?>
<div class="card card-flush">
  <?php if (!$programs): ?>
    <?= empty_state('No approved programs yet', 'Programs you approve will be listed here.', 'file-check', '<a class="btn btn-primary" href="' . e(url('captain/approvals.php')) . '">Go to program approval</a>') ?>
  <?php else: ?>
  <div class="table-wrap"><table class="table stack-sm">
    <thead><tr><th>Program</th><th>Amount</th><th>Slots</th><th>Encoded by</th><th>Approved</th><th>Remarks</th><th class="t-right"></th></tr></thead>
    <tbody>
    <?php foreach ($programs as $p): ?>
      <tr>
        <td data-label="Program"><span class="cell-title"><?= e($p['title']) ?></span><span class="cell-sub"><?= e($p['category']) ?></span></td>
        <td data-label="Amount" class="num"><?= e(money($p['amount'])) ?></td>
        <td data-label="Slots" class="num"><?= $p['slots'] ? (int)$p['slots'] : 'No limit' ?></td>
        <td data-label="Encoded by"><?= e($p['encoded_by_name']) ?></td>
        <td data-label="Approved"><?= e(fmt_datetime($p['approved_at'])) ?><span class="cell-sub">by <?= e($p['approved_by_name'] ?: '—') ?></span></td>
        <td data-label="Remarks" class="muted"><?= e($p['captain_remarks'] ?: '—') ?></td>
        <td data-label="" class="t-right"><a class="btn btn-outline btn-sm" href="<?= e(url('captain/review.php?id=' . (int)$p['program_id'])) ?>" data-remote="modal"><?= icon('eye', 15) ?>Details</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
<?php page_end();
