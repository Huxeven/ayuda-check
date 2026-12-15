<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('secretary');

$published = q_all("SELECT * FROM programs WHERE status = 'published'");
$activePrograms = count(array_filter($published, fn($p) => program_period_state($p) === 'open'));
$waiting = queue_waiting();
$head = $waiting[0] ?? null;
$verifiedToday = (int)q_val('SELECT COUNT(*) FROM verifications WHERE verified_at >= ?', [today() . ' 00:00:00']);
$verifiedAll = (int)q_val('SELECT COUNT(*) FROM verifications');
$endorsed = (int)q_val("SELECT COUNT(*) FROM verifications WHERE decision = 'endorsed'");
$needsCorrection = (int)q_val("SELECT COUNT(*) FROM applications WHERE status = 'needs_correction'");
$submittedToday = (int)q_val('SELECT COUNT(*) FROM applications WHERE submitted_at >= ?', [today() . ' 00:00:00']);

// Submissions per day, last 7 days
$from = date('Y-m-d', strtotime('-6 days'));
$daily = [];
foreach (q_all('SELECT DATE(submitted_at) AS d, COUNT(*) AS n FROM applications WHERE submitted_at >= ? GROUP BY DATE(submitted_at)', [$from . ' 00:00:00']) as $r) {
    $daily[$r['d']] = (int)$r['n'];
}
$labels = $values = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $labels[] = date('D', strtotime($d));
    $values[] = $daily[$d] ?? 0;
}
$programs = q_all("SELECT p.* FROM programs p ORDER BY CASE p.status WHEN 'returned' THEN 1 WHEN 'pending_approval' THEN 2 WHEN 'draft' THEN 3 ELSE 4 END, COALESCE(p.updated_at, p.created_at) DESC LIMIT 5");
$recent = q_all(
    'SELECT v.*, a.first_name, a.middle_name, a.last_name FROM verifications v JOIN applications a ON a.application_id = v.application_id ORDER BY v.verified_at DESC LIMIT 4'
);
$queueTotal = $verifiedAll + count($waiting);

page_start([
    'title' => 'Dashboard',
    'subtitle' => 'Programs, validation and the FCFS queue at a glance.',
    'active' => 'dashboard',
    'actions' => '<a class="btn btn-primary" href="' . e(url('secretary/program-form.php')) . '">' . icon('plus', 17) . 'Encode Program</a>'
        . '<a class="btn btn-outline" href="' . e(url('reports.php')) . '">' . icon('bar-chart', 17) . 'Reports</a>',
]);
?>
<div class="stats">
  <?= stat_card('In FCFS queue', count($waiting), 'list-ordered', 'hero', 'Waiting for verification', 'secretary/queue.php') ?>
  <?= stat_card('Open programs', $activePrograms, 'megaphone', 'brand', 'Accepting applications', 'secretary/programs.php?status=published') ?>
  <?= stat_card('Verified today', $verifiedToday, 'user-check', 'brand', $verifiedAll . ' verified in total', 'secretary/endorsements.php') ?>
  <?= stat_card('Needs correction', $needsCorrection, 'alert-triangle', $needsCorrection ? 'warning' : 'brand', 'Below 100%, outside the queue', 'secretary/applications.php?status=needs_correction') ?>
</div>

<div class="grid grid-dash">
  <div class="card">
    <div class="card-head"><div><h2>Submissions</h2><p>Last 7 days<?= $submittedToday ? ', ' . $submittedToday . ' today' : '' ?></p></div></div>
    <div class="chart" data-chart='<?= e(json_encode(['labels' => $labels, 'values' => $values, 'unit' => 'submitted', 'xLabel' => 'Day', 'yLabel' => 'Applications submitted', 'title' => 'Applications submitted per day', 'height' => 210])) ?>'><div class="skeleton skeleton-chart"></div></div>
  </div>

  <div class="action-card">
    <h3>Next in queue</h3>
    <?php if ($head): ?>
      <span class="big">#<?= (int)$head['queue_no'] ?></span>
      <p><strong><?= e(full_name_of($head)) ?></strong><br><?= e($head['program_title']) ?></p>
      <a class="btn btn-light" href="<?= e(url('secretary/verify.php?id=' . (int)$head['application_id'])) ?>"><?= icon('user-check', 17) ?>Verify</a>
    <?php else: ?>
      <span class="big">0</span>
      <p>No one is waiting. Applications appear the moment they reach 100%.</p>
      <a class="btn btn-light" href="<?= e(url('secretary/applications.php')) ?>"><?= icon('clipboard-list', 17) ?>View Applications</a>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card-head"><h2>Programs</h2><a class="btn btn-outline btn-sm" href="<?= e(url('secretary/program-form.php')) ?>"><?= icon('plus', 15) ?>New</a></div>
    <?php if (!$programs): ?><p class="muted">No programs yet.</p><?php endif; ?>
    <?php foreach ($programs as $p): ?>
      <a class="list-row" href="<?= e(url('secretary/program-view.php?id=' . (int)$p['program_id'])) ?>">
        <span class="list-ic"><?= icon('folder', 17) ?></span>
        <span class="grow"><strong><?= e($p['title']) ?></strong><small><?= e(fmt_period($p['start_date'], $p['end_date'])) ?></small></span>
        <?= program_status_badge($p['status']) ?>
      </a>
    <?php endforeach; ?>
  </div>
</div>

<div class="grid grid-dash mt-3">
  <div class="card card-flush">
    <div class="card-head"><div><h2>FCFS queue</h2><p>Verify from the top</p></div><a class="btn btn-ghost btn-sm" href="<?= e(url('secretary/queue.php')) ?>">Open queue</a></div>
    <?php if (!$waiting): ?>
      <?= empty_state('Queue is empty', '', 'list-ordered') ?>
    <?php else: ?>
    <div class="table-wrap"><table class="table stack-sm">
      <thead><tr><th>No.</th><th>Applicant</th><th>Reached 100%</th><th></th></tr></thead>
      <tbody><?php foreach (array_slice($waiting, 0, 5) as $i => $q): ?>
        <tr class="<?= $i === 0 ? 'is-head-row' : '' ?>">
          <td data-label="No."><span class="queue-no<?= $i === 0 ? ' is-next' : '' ?>"><?= (int)$q['queue_no'] ?></span></td>
          <td data-label="Applicant"><span class="cell-title"><?= e(full_name_of($q)) ?></span><span class="cell-sub"><?= e($q['program_title']) ?></span></td>
          <td data-label="Reached 100%" class="num"><?= e(fmt_datetime($q['queued_at'])) ?></td>
          <td data-label="" class="t-right"><?= $i === 0 ? '<a class="btn btn-primary btn-sm" href="' . e(url('secretary/verify.php?id=' . (int)$q['application_id'])) . '">Verify</a>' : '<span class="badge badge-muted" data-tip="Verify No. ' . (int)$waiting[0]['queue_no'] . ' first">' . icon('lock', 12) . 'Locked</span>' ?></td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2>Queue progress</h2>
    <div class="gauge mt-2" data-gauge='<?= e(json_encode(['total' => max(1, $queueTotal), 'center' => $queueTotal ? round($verifiedAll * 100 / $queueTotal) . '%' : '0%', 'caption' => 'verified', 'parts' => [['value' => $endorsed, 'name' => 'Endorsed', 'cls' => 'g-fill-2'], ['value' => $verifiedAll - $endorsed, 'name' => 'Not endorsed', 'cls' => 'g-fill']]])) ?>'><div class="skeleton" style="height:150px;width:100%"></div></div>
    <div class="legend" style="justify-content:center"><span><i style="background:var(--g900)"></i>Endorsed <?= $endorsed ?></span><span><i style="background:var(--g700)"></i>Not endorsed <?= $verifiedAll - $endorsed ?></span><span><i style="background:var(--hatch)"></i>Waiting <?= count($waiting) ?></span></div>
  </div>

  <div class="card">
    <div class="card-head"><h2>Recent decisions</h2><a class="btn btn-ghost btn-sm" href="<?= e(url('secretary/endorsements.php')) ?>">All</a></div>
    <?php if (!$recent): ?><p class="muted">No decisions yet.</p><?php endif; ?>
    <?php foreach ($recent as $v): ?>
      <div class="list-row"><span class="queue-no"><?= (int)$v['queue_no'] ?></span><span class="grow"><strong><?= e(full_name_of($v)) ?></strong><small><?= e(time_ago($v['verified_at'])) ?></small></span><?= result_badge($v['final_result']) ?></div>
    <?php endforeach; ?>
  </div>
</div>
<?php page_end();
