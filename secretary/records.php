<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('secretary');

$programId = input_int('program');
$status = (string)input('status');
$search = str_limit((string)input('q'), 80);
$finals = ['approved', 'waitlisted', 'not_endorsed', 'closed_incomplete'];
$where = ["a.status IN ('approved','waitlisted','not_endorsed','closed_incomplete')"];
$params = [];
if ($programId) { $where[] = 'a.program_id = ?'; $params[] = $programId; }
if (in_array($status, $finals, true)) { $where[] = 'a.status = ?'; $params[] = $status; }
if ($search !== '') { $where[] = '(a.first_name LIKE ? OR a.last_name LIKE ? OR a.reference_no LIKE ?)'; array_push($params, "%$search%", "%$search%", "%$search%"); }
$rows = q_all(
    'SELECT a.*, p.title AS program_title, p.amount, q.queue_no, v.verified_at, v.decision
       FROM applications a JOIN programs p ON p.program_id = a.program_id
       LEFT JOIN fcfs_queue q ON q.application_id = a.application_id
       LEFT JOIN verifications v ON v.application_id = a.application_id
      WHERE ' . implode(' AND ', $where) . ' ORDER BY COALESCE(v.verified_at, a.updated_at) DESC',
    $params
);
$programs = q_all("SELECT program_id, title FROM programs WHERE status = 'published' ORDER BY title");

page_start([
    'title' => 'Application records',
    'subtitle' => 'Finished applications: approved, waitlisted, not endorsed, and those closed without reaching 100% compliance.',
    'active' => 'records',
]);
?>
<form class="toolbar" method="get">
  <label class="search"><?= icon('search', 16) ?><span class="sr-only">Search</span><input class="input" type="search" name="q" value="<?= e($search) ?>" placeholder="Search name or reference"></label>
  <select class="select" name="program" data-autosubmit aria-label="Program"><option value="0">All programs</option><?php foreach ($programs as $p): ?><option value="<?= (int)$p['program_id'] ?>"<?= $programId === (int)$p['program_id'] ? ' selected' : '' ?>><?= e($p['title']) ?></option><?php endforeach; ?></select>
  <select class="select" name="status" data-autosubmit aria-label="Status"><option value="">All final statuses</option><?php foreach ($finals as $s): ?><option value="<?= $s ?>"<?= $status === $s ? ' selected' : '' ?>><?= e(app_status_meta($s)[0]) ?></option><?php endforeach; ?></select>
</form>
<div class="card card-flush">
  <?php if (!$rows): ?><?= empty_state('No finished records yet', 'Applications move here once they are verified or their application period closes.', 'inbox') ?><?php else: ?>
  <div class="table-wrap"><table class="table stack-sm">
    <thead><tr><th>Reference</th><th>Applicant</th><th>Program</th><th>Queue</th><th>Compliance</th><th>Final status</th><th>Decided</th><th></th></tr></thead>
    <tbody><?php foreach ($rows as $a): ?>
      <tr>
        <td data-label="Reference" class="num cell-title"><?= e($a['reference_no']) ?></td>
        <td data-label="Applicant"><?= e(full_name_of($a)) ?></td>
        <td data-label="Program"><?= e($a['program_title']) ?></td>
        <td data-label="Queue" class="num"><?= $a['queue_no'] ? '#' . (int)$a['queue_no'] : '—' ?></td>
        <td data-label="Compliance" class="num"><?= e(pct($a['compliance_pct'])) ?></td>
        <td data-label="Final status"><?= app_status_badge($a['status']) ?></td>
        <td data-label="Decided"><?= e(fmt_datetime($a['verified_at'] ?: $a['updated_at'])) ?></td>
        <td data-label="" class="t-right"><a class="btn btn-outline btn-sm" href="<?= e(url('application-view.php?id=' . (int)$a['application_id'])) ?>" data-remote="drawer"><?= icon('eye', 15) ?>View</a></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <div class="table-foot"><span><?= count($rows) ?> records</span></div>
  <?php endif; ?>
</div>
<?php page_end();
