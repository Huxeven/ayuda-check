<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('resident');

$tab = input('tab', 'open') === 'closed' ? 'closed' : 'open';
$search = str_limit((string)input('q'), 80);
$category = (string)input('category');

$all = q_all(
    "SELECT p.*,
            (SELECT COUNT(*) FROM required_documents d WHERE d.program_id = p.program_id) AS doc_count,
            (SELECT a.application_id FROM applications a WHERE a.program_id = p.program_id AND a.resident_id = ?) AS my_app_id,
            (SELECT a.status FROM applications a WHERE a.program_id = p.program_id AND a.resident_id = ?) AS my_status
       FROM programs p WHERE p.status = 'published' ORDER BY p.end_date ASC",
    [(int)$user['user_id'], (int)$user['user_id']]
);
$programs = array_values(array_filter($all, function ($p) use ($tab, $search, $category) {
    $state = program_period_state($p);
    if ($tab === 'open' && !in_array($state, ['open', 'upcoming'], true)) return false;
    if ($tab === 'closed' && $state !== 'closed') return false;
    if ($category !== '' && $p['category'] !== $category) return false;
    if ($search !== '' && stripos($p['title'] . ' ' . $p['description'], $search) === false) return false;
    return true;
}));

page_start([
    'title' => 'Available programs',
    'subtitle' => 'Cash assistance programs approved by the Barangay Captain. You can apply while a program’s application period is open.',
    'active' => 'programs',
]);
?>
<nav class="tabs"><a class="<?= $tab === 'open' ? 'is-active' : '' ?>" href="?tab=open">Open and upcoming</a><a class="<?= $tab === 'closed' ? 'is-active' : '' ?>" href="?tab=closed">Closed</a></nav>
<form class="toolbar" method="get">
  <input type="hidden" name="tab" value="<?= e($tab) ?>">
  <label class="search"><?= icon('search', 16) ?><span class="sr-only">Search</span><input class="input" type="search" name="q" value="<?= e($search) ?>" placeholder="Search programs"></label>
  <select class="select" name="category" data-autosubmit aria-label="Category"><option value="">All categories</option><?php foreach (program_categories() as $c): ?><option<?= $category === $c ? ' selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select>
</form>

<?php if (!$programs): ?>
  <div class="card"><?= empty_state($tab === 'open' ? 'No programs open right now' : 'No closed programs', 'Check back later. You will get a notification when a new program is published.', 'megaphone') ?></div>
<?php endif; ?>
<div class="program-list">
<?php foreach ($programs as $p): $state = program_period_state($p); $crit = program_criteria((int)$p['program_id']); ?>
  <article class="card is-interactive program-card">
    <div>
      <h3><?= e($p['title']) ?></h3>
      <div class="row mt-1"><?= program_period_badge($p) ?><span class="badge badge-neutral"><?= e($p['category']) ?></span><?php if ($p['my_status']): ?><?= app_status_badge($p['my_status']) ?><?php endif; ?></div>
    </div>
    <div class="program-amount"><?= e(money($p['amount'])) ?></div>
    <p class="muted" style="grid-column:1/-1;max-width:80ch"><?= e(str_limit($p['description'], 220)) ?></p>
    <div class="program-meta" style="grid-column:1/-1">
      <span><?= icon('calendar', 15) ?><?= e(fmt_period($p['start_date'], $p['end_date'])) ?></span>
      <span><?= icon('file-text', 15) ?><?= (int)$p['doc_count'] ?> required documents</span>
      <?php foreach (array_slice($crit, 0, 2) as $c): ?><span><?= icon('check-circle', 15) ?><?= e(criterion_sentence($c)) ?></span><?php endforeach; ?>
    </div>
    <div class="actions">
      <?php if ($p['my_app_id']): ?>
        <a class="btn btn-outline btn-sm" href="<?= e(url('resident/application.php?id=' . (int)$p['my_app_id'])) ?>">View my application</a>
      <?php elseif ($state === 'open'): ?>
        <a class="btn btn-primary btn-sm" href="<?= e(url('resident/apply.php?program=' . (int)$p['program_id'])) ?>">Apply now</a>
      <?php endif; ?>
      <a class="btn btn-ghost btn-sm" href="<?= e(url('resident/program.php?id=' . (int)$p['program_id'])) ?>" data-remote="modal"><?= icon('eye', 15) ?>View Details</a>
    </div>
  </article>
<?php endforeach; ?>
</div>
<?php page_end();
