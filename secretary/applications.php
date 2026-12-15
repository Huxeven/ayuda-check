<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('secretary');

$programId = input_int('program');
$status = (string)input('status');
$search = str_limit((string)input('q'), 80);
$page = max(1, input_int('page', 1));
$per = 20;

$where = ['1=1'];
$params = [];
if ($programId) { $where[] = 'a.program_id = ?'; $params[] = $programId; }
if (in_array($status, ['draft', 'needs_correction', 'in_queue', 'approved', 'waitlisted', 'not_endorsed', 'closed_incomplete'], true)) { $where[] = 'a.status = ?'; $params[] = $status; }
if ($search !== '') { $where[] = '(a.first_name LIKE ? OR a.last_name LIKE ? OR a.reference_no LIKE ?)'; array_push($params, "%$search%", "%$search%", "%$search%"); }
$w = implode(' AND ', $where);
$total = (int)q_val("SELECT COUNT(*) FROM applications a WHERE $w", $params);
$rows = q_all(
    "SELECT a.*, p.title AS program_title, q.queue_no FROM applications a
       JOIN programs p ON p.program_id = a.program_id
       LEFT JOIN fcfs_queue q ON q.application_id = a.application_id
      WHERE $w ORDER BY COALESCE(a.updated_at, a.created_at) DESC LIMIT ? OFFSET ?",
    array_merge($params, [$per, ($page - 1) * $per])
);
$programs = q_all("SELECT program_id, title FROM programs WHERE status = 'published' ORDER BY title");
$counts = [];
foreach (q_all('SELECT status, COUNT(*) AS n FROM applications GROUP BY status') as $r) $counts[$r['status']] = (int)$r['n'];

page_start([
    'title' => 'Application management',
    'subtitle' => 'Every application received, with its automated compliance result and current status.',
    'active' => 'applications',
]);
?>
<div class="stats">
  <?= stat_card('Drafts and corrections', ($counts['draft'] ?? 0) + ($counts['needs_correction'] ?? 0), 'alert-triangle', 'warning') ?>
  <?= stat_card('In FCFS queue', $counts['in_queue'] ?? 0, 'list-ordered', 'info', null, 'secretary/queue.php') ?>
  <?= stat_card('Approved', $counts['approved'] ?? 0, 'award', 'success') ?>
  <?= stat_card('Waitlisted or not endorsed', ($counts['waitlisted'] ?? 0) + ($counts['not_endorsed'] ?? 0), 'clipboard-list', 'brand') ?>
</div>
<form class="toolbar" method="get">
  <label class="search"><?= icon('search', 16) ?><span class="sr-only">Search</span><input class="input" type="search" name="q" value="<?= e($search) ?>" placeholder="Search name or reference"></label>
  <select class="select" name="program" data-autosubmit aria-label="Program"><option value="0">All programs</option><?php foreach ($programs as $p): ?><option value="<?= (int)$p['program_id'] ?>"<?= $programId === (int)$p['program_id'] ? ' selected' : '' ?>><?= e($p['title']) ?></option><?php endforeach; ?></select>
  <select class="select" name="status" data-autosubmit aria-label="Status"><option value="">All statuses</option><?php foreach (['draft', 'needs_correction', 'in_queue', 'approved', 'waitlisted', 'not_endorsed', 'closed_incomplete'] as $s): ?><option value="<?= $s ?>"<?= $status === $s ? ' selected' : '' ?>><?= e(app_status_meta($s)[0]) ?></option><?php endforeach; ?></select>
  <button class="btn btn-outline btn-sm" type="submit">Apply</button>
</form>
<div class="card card-flush">
  <?php if (!$rows): ?><?= empty_state('No applications found', 'Applications appear here as residents apply to published programs.', 'clipboard-list') ?><?php else: ?>
  <div class="table-wrap"><table class="table stack-sm">
    <thead><tr><th>Applicant</th><th>Program</th><th>Submitted</th><th>Compliance</th><th>Queue</th><th>Status</th><th></th></tr></thead>
    <tbody><?php foreach ($rows as $a): ?>
      <tr>
        <td data-label="Applicant"><span class="cell-title"><?= e(full_name_of($a)) ?></span><span class="cell-sub"><?= e($a['reference_no']) ?></span></td>
        <td data-label="Program"><?= e($a['program_title']) ?></td>
        <td data-label="Submitted"><?= e($a['submitted_at'] ? fmt_datetime($a['submitted_at']) : 'Not submitted') ?></td>
        <td data-label="Compliance"><div class="compliance"><?= progress_bar((float)$a['compliance_pct']) ?><span class="progress-label"><?= e(pct($a['compliance_pct'])) ?></span></div></td>
        <td data-label="Queue" class="num"><?= $a['queue_no'] ? '<span class="queue-no">' . (int)$a['queue_no'] . '</span>' : '<span class="muted">Not in queue</span>' ?></td>
        <td data-label="Status"><?= app_status_badge($a['status']) ?></td>
        <td data-label="" class="t-right"><a class="btn btn-outline btn-sm" href="<?= e(url('application-view.php?id=' . (int)$a['application_id'])) ?>" data-remote="drawer"><?= icon('eye', 15) ?>View</a></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?= pagination($total, $page, $per, ['q' => $search, 'program' => $programId, 'status' => $status]) ?>
  <?php endif; ?>
</div>
<?php page_end();
