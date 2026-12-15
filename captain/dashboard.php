<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('captain');

$pending = q_all(
    "SELECT p.*, u.full_name AS encoded_by_name FROM programs p JOIN users u ON u.user_id = p.encoded_by
      WHERE p.status = 'pending_approval' ORDER BY p.submitted_at ASC"
);
$publishedCount = (int)q_val("SELECT COUNT(*) FROM programs WHERE status = 'published'");
$endorsed = (int)q_val("SELECT COUNT(*) FROM verifications WHERE decision = 'endorsed'");
$res = [
    'approved' => (int)q_val("SELECT COUNT(*) FROM applications WHERE final_result = 'approved'"),
    'waitlisted' => (int)q_val("SELECT COUNT(*) FROM applications WHERE final_result = 'waitlisted'"),
    'not_approved' => (int)q_val("SELECT COUNT(*) FROM applications WHERE final_result = 'not_approved'"),
];
$inQueue = (int)q_val("SELECT COUNT(*) FROM applications WHERE status = 'in_queue'");
$verified = array_sum($res);
$perProgram = q_all(
    "SELECT p.title, p.slots, COUNT(a.application_id) AS n FROM programs p
       LEFT JOIN applications a ON a.program_id = p.program_id AND a.final_result = 'approved'
      WHERE p.status = 'published' GROUP BY p.program_id, p.title, p.slots ORDER BY p.title"
);
$amount = (float)q_val("SELECT COALESCE(SUM(p.amount), 0) FROM applications a JOIN programs p ON p.program_id = a.program_id WHERE a.final_result = 'approved'");

page_start([
    'title' => 'Dashboard',
    'subtitle' => org_full(),
    'active' => 'dashboard',
    'actions' => '<a class="btn btn-primary" href="' . e(url('captain/approvals.php')) . '">' . icon('stamp', 17) . 'Program Approvals</a>'
        . '<a class="btn btn-outline" href="' . e(url('reports.php')) . '">' . icon('bar-chart', 17) . 'Reports</a>',
]);
?>
<div class="stats">
  <?= stat_card('Pending approvals', count($pending), 'stamp', 'hero', 'Programs to review', 'captain/approvals.php') ?>
  <?= stat_card('Published programs', $publishedCount, 'megaphone', 'brand', 'Visible to residents', 'captain/published.php') ?>
  <?= stat_card('Endorsed', $endorsed, 'badge-check', 'brand', 'By the Secretary', 'captain/results.php') ?>
  <?= stat_card('Beneficiaries', $res['approved'], 'award', 'brand', money($amount) . ' total', 'captain/beneficiaries.php') ?>
</div>

<div class="grid grid-dash">
  <div class="card">
    <div class="card-head"><div><h2>Beneficiaries per program</h2><p>Approved in FCFS order</p></div></div>
    <div class="chart" data-chart='<?= e(json_encode(['labels' => array_map(fn($r) => mb_strimwidth($r['title'], 0, 14, '…'), $perProgram), 'values' => array_map(fn($r) => (int)$r['n'], $perProgram), 'unit' => 'beneficiaries', 'xLabel' => 'Program', 'yLabel' => 'Approved beneficiaries', 'title' => 'Beneficiaries per program', 'height' => 210])) ?>'><div class="skeleton skeleton-chart"></div></div>
  </div>

  <div class="action-card">
    <h3>Waiting for you</h3>
    <span class="big"><?= count($pending) ?></span>
    <?php if ($pending): ?>
      <p><?= count($pending) === 1 ? 'program needs' : 'programs need' ?> approval before residents can apply.</p>
      <a class="btn btn-light" href="<?= e(url('captain/review.php?id=' . (int)$pending[0]['program_id'])) ?>" data-remote="modal"><?= icon('stamp', 17) ?>Review</a>
    <?php else: ?>
      <p>All programs are reviewed.</p>
      <a class="btn btn-light" href="<?= e(url('captain/published.php')) ?>"><?= icon('megaphone', 17) ?>View Programs</a>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card-head"><h2>To approve</h2><a class="btn btn-ghost btn-sm" href="<?= e(url('captain/approvals.php')) ?>">All</a></div>
    <?php if (!$pending): ?><p class="muted">Nothing pending.</p><?php endif; ?>
    <?php foreach (array_slice($pending, 0, 5) as $p): ?>
      <a class="list-row" href="<?= e(url('captain/review.php?id=' . (int)$p['program_id'])) ?>" data-remote="modal">
        <span class="list-ic"><?= icon('file-text', 17) ?></span>
        <span class="grow"><strong><?= e($p['title']) ?></strong><small><?= e(money($p['amount'])) ?>, <?= e(fmt_period($p['start_date'], $p['end_date'])) ?></small></span>
        <?= icon('chevron-right', 18) ?>
      </a>
    <?php endforeach; ?>
  </div>
</div>

<div class="grid grid-dash mt-3">
  <div class="card">
    <h2>Slots filled</h2>
    <div class="hbar-list mt-3">
      <?php foreach ($perProgram as $r): if (!$r['slots']) continue; $w = min(100, round((int)$r['n'] * 100 / max(1, (int)$r['slots']))); ?>
        <div class="hbar-row"><span><?= e($r['title']) ?></span><span class="track"><span class="fill" style="--w:<?= $w ?>%"></span></span><span class="val"><?= (int)$r['n'] ?>/<?= (int)$r['slots'] ?></span></div>
      <?php endforeach; ?>
      <?php if (!array_filter($perProgram, fn($r) => $r['slots'])): ?><p class="muted">No program has a slot limit.</p><?php endif; ?>
    </div>
  </div>
  <div class="card">
    <div class="row-between"><h2>Results</h2><span class="tiny muted" data-tip="Share of 100%-compliant applications">Of compliant</span></div>
    <div class="gauge mt-2" data-gauge='<?= e(json_encode(['total' => max(1, $verified + $inQueue), 'center' => ($verified + $inQueue) ? round($res['approved'] * 100 / ($verified + $inQueue)) . '%' : '0%', 'caption' => 'approved', 'parts' => [['value' => $res['approved'], 'name' => 'Approved', 'cls' => 'g-fill-2'], ['value' => $res['waitlisted'] + $res['not_approved'], 'name' => 'Waitlisted or not approved', 'cls' => 'g-fill']]])) ?>'><div class="skeleton" style="height:150px;width:100%"></div></div>
    <div class="legend" style="justify-content:center"><span><i style="background:var(--g900)"></i>Approved <?= $res['approved'] ?></span><span><i style="background:var(--g700)"></i>Waitlisted / not approved <?= $res['waitlisted'] + $res['not_approved'] ?></span><span><i style="background:var(--hatch)"></i>In queue <?= $inQueue ?></span></div>
  </div>
  <div class="card tint">
    <span class="list-ic"><?= icon('shield-check', 18) ?></span>
    <h3 class="mt-2">Your role</h3>
    <ul class="check-list mt-2">
      <li><?= icon('check-circle', 16) ?>Approve or return programs</li>
      <li><?= icon('check-circle', 16) ?>View beneficiaries and reports</li>
      <li><?= icon('lock', 16) ?>Queue order and verification are locked</li>
    </ul>
  </div>
</div>
<?php page_end();
