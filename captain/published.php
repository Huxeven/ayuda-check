<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('captain');

$programs = q_all(
    "SELECT p.*,
            (SELECT COUNT(*) FROM applications a WHERE a.program_id = p.program_id AND a.status <> 'draft') AS submitted,
            (SELECT COUNT(*) FROM fcfs_queue q WHERE q.program_id = p.program_id) AS compliant,
            (SELECT COUNT(*) FROM applications a WHERE a.program_id = p.program_id AND a.final_result = 'approved') AS approved,
            (SELECT COUNT(*) FROM applications a WHERE a.program_id = p.program_id AND a.final_result = 'waitlisted') AS waitlisted
       FROM programs p WHERE p.status = 'published' ORDER BY p.start_date DESC"
);
$groups = ['open' => [], 'upcoming' => [], 'closed' => []];
foreach ($programs as $p) {
    $groups[program_period_state($p)][] = $p;
}

page_start([
    'title' => 'Published programs',
    'subtitle' => 'Programs residents can currently see, with live application counts. Counts come straight from the application records.',
    'active' => 'published',
]);
?>
<?php foreach (['open' => 'Open for applications', 'upcoming' => 'Opening soon', 'closed' => 'Application period ended'] as $k => $title): ?>
  <?php if (!$groups[$k] && $k !== 'open') continue; ?>
  <h2 class="mb-2 mt-3"><?= e($title) ?></h2>
  <?php if (!$groups[$k]): ?><div class="card"><?= empty_state('No open programs', 'No published program is accepting applications today.', 'megaphone') ?></div><?php endif; ?>
  <div class="grid grid-2">
  <?php foreach ($groups[$k] as $p): $fill = $p['slots'] ? min(100, (int)$p['approved'] * 100 / max(1, (int)$p['slots'])) : null; ?>
    <div class="card">
      <div class="row-between"><h3><?= e($p['title']) ?></h3><?= program_period_badge($p) ?></div>
      <p class="muted tiny mt-1"><?= e(money($p['amount'])) ?> per beneficiary · <?= e(fmt_period($p['start_date'], $p['end_date'])) ?></p>
      <div class="pipeline mt-2" style="grid-template-columns:repeat(4,minmax(0,1fr))">
        <div class="pipe-step"><span>Submitted</span><strong data-count="<?= (int)$p['submitted'] ?>"><?= (int)$p['submitted'] ?></strong></div>
        <div class="pipe-step"><span>100% compliant</span><strong data-count="<?= (int)$p['compliant'] ?>"><?= (int)$p['compliant'] ?></strong></div>
        <div class="pipe-step"><span>Approved</span><strong data-count="<?= (int)$p['approved'] ?>"><?= (int)$p['approved'] ?></strong></div>
        <div class="pipe-step"><span>Waitlisted</span><strong data-count="<?= (int)$p['waitlisted'] ?>"><?= (int)$p['waitlisted'] ?></strong></div>
      </div>
      <?php if ($fill !== null): ?>
        <div class="row-between tiny mt-2"><span class="muted">Beneficiary slots filled</span><span class="strong num"><?= (int)$p['approved'] ?> of <?= (int)$p['slots'] ?></span></div>
        <div class="mt-1"><?= progress_bar($fill, 'success') ?></div>
      <?php endif; ?>
      <div class="row mt-3"><a class="btn btn-outline btn-sm" href="<?= e(url('captain/beneficiaries.php?program=' . (int)$p['program_id'])) ?>"><?= icon('award', 15) ?>Beneficiaries</a><a class="btn btn-ghost btn-sm" href="<?= e(url('captain/review.php?id=' . (int)$p['program_id'])) ?>" data-remote="modal">View Details</a></div>
    </div>
  <?php endforeach; ?>
  </div>
<?php endforeach; ?>
<?php page_end();
