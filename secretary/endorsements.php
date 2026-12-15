<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('secretary');

$decision = (string)input('decision');
$params = [];
$where = '1=1';
if (in_array($decision, ['endorsed', 'not_endorsed'], true)) { $where = 'v.decision = ?'; $params[] = $decision; }
$rows = q_all(
    "SELECT v.*, a.first_name, a.middle_name, a.last_name, a.reference_no, p.title AS program_title, u.full_name AS secretary_name
       FROM verifications v
       JOIN applications a ON a.application_id = v.application_id
       JOIN programs p ON p.program_id = a.program_id
       JOIN users u ON u.user_id = v.secretary_id
      WHERE $where ORDER BY v.queue_no ASC",
    $params
);

page_start([
    'title' => 'Endorsement and recommendation records',
    'subtitle' => 'Every human verification decision, in FCFS order. These records are permanent and cannot be edited.',
    'active' => 'endorsements',
    'actions' => '<a class="btn btn-outline" href="' . e(url('reports.php?type=endorsements')) . '">' . icon('bar-chart', 16) . 'Report</a>',
]);
?>
<form class="toolbar" method="get">
  <select class="select" name="decision" data-autosubmit aria-label="Decision"><option value="">All decisions</option><option value="endorsed"<?= $decision === 'endorsed' ? ' selected' : '' ?>>Endorsed for approval</option><option value="not_endorsed"<?= $decision === 'not_endorsed' ? ' selected' : '' ?>>Not endorsed</option></select>
</form>
<div class="card card-flush">
  <?php if (!$rows): ?><?= empty_state('No verification records yet', 'Decisions you record from the FCFS queue appear here.', 'badge-check') ?><?php else: ?>
  <div class="table-wrap"><table class="table stack-sm">
    <thead><tr><th>Queue no.</th><th>Applicant</th><th>Program</th><th>Decision</th><th>Final result</th><th>Remarks and recommendation</th><th>Verified</th></tr></thead>
    <tbody><?php foreach ($rows as $v): ?>
      <tr>
        <td data-label="Queue no."><span class="queue-no"><?= (int)$v['queue_no'] ?></span></td>
        <td data-label="Applicant"><a class="cell-title" href="<?= e(url('application-view.php?id=' . (int)$v['application_id'])) ?>" data-remote="drawer"><?= e(full_name_of($v)) ?></a><span class="cell-sub"><?= e($v['reference_no']) ?></span></td>
        <td data-label="Program"><?= e($v['program_title']) ?></td>
        <td data-label="Decision"><?= $v['decision'] === 'endorsed' ? '<span class="badge badge-success">Endorsed</span>' : '<span class="badge badge-danger">Not endorsed</span>' ?></td>
        <td data-label="Final result"><?= result_badge($v['final_result']) ?></td>
        <td data-label="Remarks" style="max-width:340px"><?= e($v['remarks']) ?><?php if ($v['recommendation']): ?><span class="cell-sub">Recommendation: <?= e($v['recommendation']) ?></span><?php endif; ?></td>
        <td data-label="Verified"><?= e(fmt_datetime($v['verified_at'])) ?><span class="cell-sub"><?= e($v['secretary_name']) ?></span></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</div>
<?php page_end();
