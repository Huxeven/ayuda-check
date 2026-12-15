<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('resident');

$apps = q_all(
    "SELECT a.*, p.title AS program_title, p.start_date, p.end_date, p.status AS program_status, p.slots, q.queue_no, q.queued_at
       FROM applications a JOIN programs p ON p.program_id = a.program_id
       LEFT JOIN fcfs_queue q ON q.application_id = a.application_id
      WHERE a.resident_id = ? AND a.status IN ('draft','needs_correction','in_queue')
      ORDER BY COALESCE(a.updated_at, a.created_at) DESC",
    [(int)$user['user_id']]
);

page_start([
    'title' => 'Application tracking',
    'subtitle' => 'Applications that are still in progress. Finished applications move to your application history.',
    'active' => 'tracking',
]);
?>
<?php if (!$apps): ?>
  <div class="card"><?= empty_state('Nothing in progress', 'You have no applications in progress. Start one from the available programs.', 'route', '<a class="btn btn-primary" href="' . e(url('resident/programs.php')) . '">See available programs</a>') ?></div>
<?php endif; ?>
<div class="grid grid-2">
<?php foreach ($apps as $a): $pos = $a['status'] === 'in_queue' ? queue_position((int)$a['application_id']) : null; ?>
  <div class="card">
    <div class="row-between"><div><h3><?= e($a['program_title']) ?></h3><p class="muted tiny"><?= e($a['reference_no']) ?></p></div><?= app_status_badge($a['status']) ?></div>
    <div class="row-between mt-3 tiny"><span class="strong">Requirements satisfied</span><span class="strong num"><?= e(pct($a['compliance_pct'])) ?><?= $a['total_checks'] ? ' (' . (int)$a['passed_checks'] . ' of ' . (int)$a['total_checks'] . ')' : '' ?></span></div>
    <div class="mt-1"><?= progress_bar((float)$a['compliance_pct']) ?></div>
    <dl class="kv mt-3 tiny">
      <?php if ($a['status'] === 'in_queue'): ?>
        <dt>Queue number</dt><dd>#<?= (int)$a['queue_no'] ?></dd>
        <dt>Position in line</dt><dd><?= $pos ? (int)$pos : '—' ?></dd>
        <dt>First reached 100%</dt><dd><?= e(fmt_datetime($a['compliant_at'])) ?></dd>
      <?php else: ?>
        <dt>Correct before</dt><dd><?= e(fmt_date($a['end_date'])) ?></dd>
        <dt>Last checked</dt><dd><?= e($a['last_validated_at'] ? fmt_datetime($a['last_validated_at']) : 'Not submitted yet') ?></dd>
      <?php endif; ?>
    </dl>
    <div class="row mt-3">
      <a class="btn btn-outline btn-sm" href="<?= e(url('resident/application.php?id=' . (int)$a['application_id'])) ?>">View details</a>
      <?php if (application_is_editable($a)): ?><a class="btn btn-primary btn-sm" href="<?= e(url('resident/apply.php?id=' . (int)$a['application_id'] . '&step=3')) ?>"><?= icon('upload', 15) ?><?= $a['status'] === 'draft' ? 'Continue' : 'Correct and resubmit' ?></a><?php endif; ?>
    </div>
  </div>
<?php endforeach; ?>
</div>
<?php page_end();
