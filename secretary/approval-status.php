<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('secretary');

$tab = (string)input('tab', 'all');
$tabs = ['all' => 'All', 'pending_approval' => 'Pending approval', 'returned' => 'Returned', 'published' => 'Published', 'draft' => 'Draft'];
if (!isset($tabs[$tab])) $tab = 'all';
$counts = [];
foreach (q_all('SELECT status, COUNT(*) AS n FROM programs GROUP BY status') as $r) {
    $counts[$r['status']] = (int)$r['n'];
}
$counts['all'] = array_sum($counts);

$programs = q_all(
    'SELECT p.*,
            (SELECT r.action FROM program_reviews r WHERE r.program_id = p.program_id ORDER BY r.created_at DESC, r.review_id DESC LIMIT 1) AS last_action,
            (SELECT r.created_at FROM program_reviews r WHERE r.program_id = p.program_id ORDER BY r.created_at DESC, r.review_id DESC LIMIT 1) AS last_action_at
       FROM programs p' . ($tab !== 'all' ? ' WHERE p.status = ?' : '') . '
      ORDER BY COALESCE(p.updated_at, p.created_at) DESC',
    $tab !== 'all' ? [$tab] : []
);

page_start([
    'title' => 'Program approval status',
    'subtitle' => 'Follow each program from encoding to the Captain’s decision.',
    'active' => 'approval-status',
]);
?>
<nav class="tabs" aria-label="Filter by status">
  <?php foreach ($tabs as $k => $label): ?>
    <a class="<?= $tab === $k ? 'is-active' : '' ?>" href="?tab=<?= e($k) ?>"><?= e($label) ?><span class="count"><?= (int)($counts[$k] ?? 0) ?></span></a>
  <?php endforeach; ?>
</nav>
<div class="card card-flush">
  <?php if (!$programs): ?>
    <?= empty_state('Nothing here', 'No programs have this status right now.', 'stamp') ?>
  <?php else: ?>
  <div class="table-wrap"><table class="table stack-sm">
    <thead><tr><th>Program</th><th>Status</th><th>Submitted</th><th>Latest decision</th><th>Captain remarks</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($programs as $p): ?>
      <tr>
        <td data-label="Program"><span class="cell-title"><?= e($p['title']) ?></span><span class="cell-sub"><?= e(money($p['amount'])) ?> · <?= e(fmt_period($p['start_date'], $p['end_date'])) ?></span></td>
        <td data-label="Status"><?= program_status_badge($p['status']) ?></td>
        <td data-label="Submitted"><?= e(fmt_datetime($p['submitted_at'])) ?></td>
        <td data-label="Latest decision"><?php if ($p['last_action'] === 'approved'): ?>Approved <?= e(fmt_date($p['last_action_at'])) ?><?php elseif ($p['last_action'] === 'returned'): ?>Returned <?= e(fmt_date($p['last_action_at'])) ?><?php elseif ($p['last_action'] === 'submitted'): ?><span class="muted">Awaiting decision</span><?php else: ?><span class="muted">Not submitted</span><?php endif; ?></td>
        <td data-label="Remarks" class="muted" style="max-width:300px"><?= e($p['captain_remarks'] ?: '—') ?></td>
        <td data-label="" class="t-right"><a class="btn btn-outline btn-sm" href="<?= e(url('secretary/program-view.php?id=' . (int)$p['program_id'])) ?>">Open</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
<?php page_end();
