<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('resident');

$status = (string)input('status');
$params = [(int)$user['user_id']];
$where = 'a.resident_id = ?';
if ($status !== '' && in_array($status, ['draft', 'needs_correction', 'in_queue', 'approved', 'waitlisted', 'not_endorsed', 'closed_incomplete'], true)) {
    $where .= ' AND a.status = ?';
    $params[] = $status;
}
$apps = q_all(
    "SELECT a.*, p.title AS program_title, p.amount, q.queue_no FROM applications a
       JOIN programs p ON p.program_id = a.program_id
       LEFT JOIN fcfs_queue q ON q.application_id = a.application_id
      WHERE $where ORDER BY a.created_at DESC",
    $params
);

page_start([
    'title' => 'Application history',
    'subtitle' => 'Every application you have made, including finished ones.',
    'active' => 'history',
]);
?>
<form class="toolbar" method="get">
  <select class="select" name="status" data-autosubmit aria-label="Status"><option value="">All statuses</option>
    <?php foreach (['draft', 'needs_correction', 'in_queue', 'approved', 'waitlisted', 'not_endorsed', 'closed_incomplete'] as $s): ?><option value="<?= $s ?>"<?= $status === $s ? ' selected' : '' ?>><?= e(app_status_meta($s)[0]) ?></option><?php endforeach; ?>
  </select>
</form>
<div class="card card-flush">
  <?php if (!$apps): ?><?= empty_state('No applications', 'Applications you submit will be listed here.', 'history') ?><?php else: ?>
  <div class="table-wrap"><table class="table stack-sm">
    <thead><tr><th>Reference</th><th>Program</th><th>Submitted</th><th>Compliance</th><th>Queue</th><th>Status</th><th></th></tr></thead>
    <tbody><?php foreach ($apps as $a): ?>
      <tr>
        <td data-label="Reference" class="cell-title num"><?= e($a['reference_no']) ?></td>
        <td data-label="Program"><?= e($a['program_title']) ?><span class="cell-sub"><?= e(money($a['amount'])) ?></span></td>
        <td data-label="Submitted"><?= e($a['submitted_at'] ? fmt_datetime($a['submitted_at']) : 'Not submitted') ?></td>
        <td data-label="Compliance"><div class="compliance"><?= progress_bar((float)$a['compliance_pct']) ?><span class="progress-label"><?= e(pct($a['compliance_pct'])) ?></span></div></td>
        <td data-label="Queue" class="num"><?= $a['queue_no'] ? '#' . (int)$a['queue_no'] : '—' ?></td>
        <td data-label="Status"><?= app_status_badge($a['status']) ?></td>
        <td data-label="" class="t-right"><a class="btn btn-outline btn-sm" href="<?= e(url('resident/application.php?id=' . (int)$a['application_id'])) ?>">Open</a></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</div>
<?php page_end();
