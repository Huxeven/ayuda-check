<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('secretary');

$waiting = queue_waiting();
$doneToday = q_all(
    "SELECT v.*, a.first_name, a.middle_name, a.last_name, p.title AS program_title
       FROM verifications v JOIN applications a ON a.application_id = v.application_id
       JOIN programs p ON p.program_id = a.program_id
      WHERE v.verified_at >= ? ORDER BY v.verified_at DESC",
    [today() . ' 00:00:00']
);

page_start([
    'title' => 'FCFS verification queue',
    'subtitle' => 'Only applications with exactly 100% compliance are listed, in the order they first reached full compliance.',
    'active' => 'queue',
    'actions' => $waiting ? '<a class="btn btn-primary" href="' . e(url('secretary/verify.php')) . '">' . icon('user-check', 16) . 'Verify next applicant</a>' : '',
]);
?>
<div class="alert alert-brand mb-3"><?= icon('lock', 18) ?><div><strong>Queue order is automatic and cannot be changed or bypassed.</strong>Verify applications from the top of the queue only. The next application unlocks after the current one is verified.</div></div>

<div class="card card-flush">
  <div class="card-head"><div><h2>Waiting for verification</h2><p><?= count($waiting) ?> <?= count($waiting) === 1 ? 'application' : 'applications' ?> in line</p></div></div>
  <?php if (!$waiting): ?>
    <?= empty_state('The queue is empty', 'Applications appear here the moment they reach 100% compliance.', 'list-ordered') ?>
  <?php else: ?>
  <div class="table-wrap"><table class="table stack-sm">
    <thead><tr><th>Queue no.</th><th>Applicant</th><th>Program</th><th>Compliance</th><th>Reached 100% at</th><th>Status</th><th class="t-right">Action</th></tr></thead>
    <tbody>
    <?php foreach ($waiting as $i => $q): $isHead = $i === 0; ?>
      <tr class="<?= $isHead ? 'is-head-row' : '' ?>">
        <td data-label="Queue no."><span class="queue-no<?= $isHead ? ' is-next' : '' ?>"><?= (int)$q['queue_no'] ?></span></td>
        <td data-label="Applicant"><span class="cell-title"><?= e(full_name_of($q)) ?></span><span class="cell-sub"><?= e($q['reference_no']) ?></span></td>
        <td data-label="Program"><?= e($q['program_title']) ?></td>
        <td data-label="Compliance"><span class="badge badge-success"><?= e(pct($q['compliance_pct'])) ?></span></td>
        <td data-label="Reached 100%" class="num"><?= e(fmt_datetime($q['queued_at'])) ?></td>
        <td data-label="Status"><?= $isHead ? '<span class="badge badge-info">Next</span>' : '<span class="badge badge-neutral">Waiting</span>' ?></td>
        <td data-label="" class="t-right">
          <?php if ($isHead): ?>
            <a class="btn btn-primary btn-sm" href="<?= e(url('secretary/verify.php?id=' . (int)$q['application_id'])) ?>"><?= icon('user-check', 15) ?>Verify</a>
          <?php else: ?>
            <span class="badge badge-muted"><?= icon('lock', 13) ?>Locked</span>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>

<div class="card">
  <h2 class="mb-2">Verified today</h2>
  <?php if (!$doneToday): ?><p class="muted">No applications verified yet today.</p><?php else: ?>
  <div class="table-wrap"><table class="table stack-sm">
    <thead><tr><th>Queue no.</th><th>Applicant</th><th>Program</th><th>Decision</th><th>Final result</th><th>Time</th></tr></thead>
    <tbody><?php foreach ($doneToday as $v): ?>
      <tr><td data-label="Queue no."><span class="queue-no"><?= (int)$v['queue_no'] ?></span></td><td data-label="Applicant" class="cell-title"><?= e(full_name_of($v)) ?></td><td data-label="Program"><?= e($v['program_title']) ?></td><td data-label="Decision"><?= e(decision_label($v['decision'])) ?></td><td data-label="Result"><?= result_badge($v['final_result']) ?></td><td data-label="Time"><?= e(date('g:i A', strtotime($v['verified_at']))) ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</div>
<?php page_end();
