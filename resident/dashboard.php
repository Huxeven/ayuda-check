<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('resident');
$uid = (int)$user['user_id'];

$apps = q_all(
    'SELECT a.*, p.title AS program_title, p.end_date, q.queue_no
       FROM applications a JOIN programs p ON p.program_id = a.program_id
       LEFT JOIN fcfs_queue q ON q.application_id = a.application_id
      WHERE a.resident_id = ? ORDER BY COALESCE(a.updated_at, a.created_at) DESC',
    [$uid]
);
$byProgram = [];
foreach ($apps as $a) {
    $byProgram[(int)$a['program_id']] = $a;
}
$count = fn(array $statuses) => count(array_filter($apps, fn($a) => in_array($a['status'], $statuses, true)));
$programs = array_values(array_filter(
    q_all("SELECT p.* FROM programs p WHERE p.status = 'published' ORDER BY p.end_date ASC"),
    fn($p) => in_array(program_period_state($p), ['open', 'upcoming'], true)
));
$hour = (int)date('G');
$greet = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
$fix = array_values(array_filter($apps, fn($a) => in_array($a['status'], ['needs_correction', 'draft'], true)))[0] ?? null;
$queued = array_values(array_filter($apps, fn($a) => $a['status'] === 'in_queue'))[0] ?? null;
$latest = $apps[0] ?? null;

page_start([
    'title' => 'Dashboard',
    'subtitle' => $greet . ', ' . ($user['first_name'] ?: explode(' ', $user['full_name'])[0]) . '.',
    'active' => 'dashboard',
    'actions' => '<a class="btn btn-primary" href="' . e(url('resident/programs.php')) . '">' . icon('megaphone', 17) . 'View Programs</a>'
        . '<a class="btn btn-outline" href="' . e(url('resident/tracking.php')) . '">' . icon('route', 17) . 'Track Application</a>',
]);
?>
<div class="stats">
  <?= stat_card('My applications', count($apps), 'clipboard-list', 'hero', 'All programs', 'resident/history.php') ?>
  <?= stat_card('In FCFS queue', $count(['in_queue']), 'list-ordered', 'brand', 'Waiting for verification', 'resident/tracking.php') ?>
  <?= stat_card('To correct', $count(['needs_correction', 'draft']), 'alert-triangle', $count(['needs_correction', 'draft']) ? 'warning' : 'brand', 'Not yet 100%', 'resident/tracking.php') ?>
  <?= stat_card('Approved', $count(['approved']), 'award', 'brand', 'Final result', 'resident/history.php') ?>
</div>

<div class="grid grid-dash">
  <div class="card">
    <div class="card-head"><h2>Assistance programs</h2><a class="btn btn-ghost btn-sm" href="<?= e(url('resident/programs.php')) ?>">All</a></div>
    <?php if (!$programs): ?><?= empty_state('No open programs', 'You will be notified when one is published.', 'megaphone') ?><?php endif; ?>
    <?php foreach (array_slice($programs, 0, 5) as $p): $mine = $byProgram[(int)$p['program_id']] ?? null; ?>
      <div class="list-row">
        <span class="list-ic"><?= icon('hand-coins', 18) ?></span>
        <a class="grow" href="<?= e(url('resident/program.php?id=' . (int)$p['program_id'])) ?>" data-remote="modal" style="color:inherit"><strong><?= e($p['title']) ?></strong><small><?= e(money($p['amount'])) ?>, until <?= e(fmt_date($p['end_date'], 'M j')) ?></small></a>
        <?php if ($mine): ?><?= app_status_badge($mine['status']) ?>
        <?php elseif (program_period_state($p) === 'open'): ?><a class="btn btn-primary btn-sm" href="<?= e(url('resident/apply.php?program=' . (int)$p['program_id'])) ?>">Apply Now</a>
        <?php else: ?><?= program_period_badge($p) ?><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="action-card">
    <?php if ($fix): ?>
      <h3>Next step</h3>
      <span class="big"><?= e(pct($fix['compliance_pct'])) ?></span>
      <p><?= e($fix['program_title']) ?> is not yet complete. Fix it before <?= e(fmt_date($fix['end_date'], 'M j')) ?>.</p>
      <a class="btn btn-light" href="<?= e(url('resident/apply.php?id=' . (int)$fix['application_id'] . '&step=3')) ?>"><?= icon('upload', 17) ?>Fix Application</a>
    <?php elseif ($queued): $pos = queue_position((int)$queued['application_id']); ?>
      <h3>Your queue number</h3>
      <span class="big">#<?= (int)$queued['queue_no'] ?></span>
      <p><?= $pos ? 'Position ' . $pos . ' in line. ' : '' ?>The Secretary verifies in order.</p>
      <a class="btn btn-light" href="<?= e(url('resident/application.php?id=' . (int)$queued['application_id'])) ?>"><?= icon('route', 17) ?>Track Application</a>
    <?php else: ?>
      <h3>Get started</h3>
      <span class="big"><?= count(array_filter($programs, fn($p) => program_period_state($p) === 'open')) ?></span>
      <p>programs are open for applications.</p>
      <a class="btn btn-light" href="<?= e(url('resident/programs.php')) ?>"><?= icon('megaphone', 17) ?>View Programs</a>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card-head"><h2>My applications</h2><a class="btn btn-ghost btn-sm" href="<?= e(url('resident/history.php')) ?>">All</a></div>
    <?php if (!$apps): ?><p class="muted">No applications yet.</p><?php endif; ?>
    <?php foreach (array_slice($apps, 0, 5) as $a): ?>
      <a class="list-row" href="<?= e(url('resident/application.php?id=' . (int)$a['application_id'])) ?>">
        <span class="grow"><strong><?= e($a['program_title']) ?></strong><small><?= e($a['reference_no']) ?><?= $a['queue_no'] && $a['status'] === 'in_queue' ? ', queue #' . (int)$a['queue_no'] : '' ?></small></span>
        <?= app_status_badge($a['status']) ?>
      </a>
    <?php endforeach; ?>
  </div>
</div>

<?php if ($latest): ?>
<div class="grid grid-2 mt-3">
  <div class="card">
    <div class="card-head"><div><h2>Latest application</h2><p><?= e($latest['program_title']) ?></p></div><?= app_status_badge($latest['status']) ?></div>
    <div class="gauge" data-gauge='<?= e(json_encode(['total' => max(1, (int)$latest['total_checks']), 'center' => pct($latest['compliance_pct']), 'caption' => (int)$latest['passed_checks'] . ' of ' . (int)$latest['total_checks'] . ' met', 'parts' => [['value' => (int)$latest['passed_checks'], 'name' => 'Requirements met', 'cls' => 'g-fill-2']]])) ?>'><div class="skeleton" style="height:150px;width:100%"></div></div>
  </div>
  <div class="card">
    <h2 class="mb-2">Progress</h2>
    <?= render_app_timeline(find_application((int)$latest['application_id'])) ?>
  </div>
</div>
<?php endif; ?>
<?php page_end();
