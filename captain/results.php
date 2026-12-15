<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('captain');

$programId = input_int('program');
$result = (string)input('result');
$search = str_limit((string)input('q'), 80);
$params = [];
$where = "a.status IN ('approved','waitlisted','not_endorsed','closed_incomplete','in_queue','needs_correction')";
if ($programId) { $where .= ' AND a.program_id = ?'; $params[] = $programId; }
if ($search !== '') { $where .= ' AND (a.first_name LIKE ? OR a.last_name LIKE ? OR a.reference_no LIKE ?)'; array_push($params, "%$search%", "%$search%", "%$search%"); }
if (in_array($result, ['approved', 'waitlisted', 'not_endorsed', 'closed_incomplete', 'in_queue', 'needs_correction'], true)) { $where .= ' AND a.status = ?'; $params[] = $result; }
$rows = q_all(
    "SELECT a.*, p.title AS program_title, q.queue_no, v.decision, v.verified_at
       FROM applications a JOIN programs p ON p.program_id = a.program_id
       LEFT JOIN fcfs_queue q ON q.application_id = a.application_id
       LEFT JOIN verifications v ON v.application_id = a.application_id
      WHERE $where ORDER BY CASE WHEN q.queue_no IS NULL THEN 1 ELSE 0 END, q.queue_no, a.submitted_at",
    $params
);
$summary = q_all(
    "SELECT p.title,
            SUM(CASE WHEN a.status <> 'draft' THEN 1 ELSE 0 END) AS submitted,
            SUM(CASE WHEN q.queue_id IS NOT NULL THEN 1 ELSE 0 END) AS compliant,
            SUM(CASE WHEN a.final_result = 'approved' THEN 1 ELSE 0 END) AS approved,
            SUM(CASE WHEN a.final_result = 'waitlisted' THEN 1 ELSE 0 END) AS waitlisted,
            SUM(CASE WHEN a.final_result = 'not_approved' THEN 1 ELSE 0 END) AS not_approved
       FROM programs p LEFT JOIN applications a ON a.program_id = p.program_id
       LEFT JOIN fcfs_queue q ON q.application_id = a.application_id
      WHERE p.status = 'published' GROUP BY p.program_id, p.title ORDER BY p.title"
);
$programs = q_all("SELECT program_id, title FROM programs WHERE status = 'published' ORDER BY title");

page_start([
    'title' => 'Application results',
    'subtitle' => 'Read only. Results follow FCFS verification.',
    'active' => 'results',
]);
?>
<div class="card card-flush mb-3">
  <div class="card-head"><div><h2>Results by program</h2></div></div>
  <div class="table-wrap"><table class="table stack-sm">
    <thead><tr><th>Program</th><th class="t-right">Submitted</th><th class="t-right">100% compliant</th><th class="t-right">Approved</th><th class="t-right">Waitlisted</th><th class="t-right">Not approved</th></tr></thead>
    <tbody><?php foreach ($summary as $s): ?><tr><td data-label="Program" class="cell-title"><?= e($s['title']) ?></td><td data-label="Submitted" class="t-right num"><?= (int)$s['submitted'] ?></td><td data-label="100% compliant" class="t-right num"><?= (int)$s['compliant'] ?></td><td data-label="Approved" class="t-right num"><?= (int)$s['approved'] ?></td><td data-label="Waitlisted" class="t-right num"><?= (int)$s['waitlisted'] ?></td><td data-label="Not approved" class="t-right num"><?= (int)$s['not_approved'] ?></td></tr><?php endforeach; ?></tbody>
  </table></div>
</div>
<form class="toolbar" method="get">
  <label class="search"><?= icon('search', 16) ?><span class="sr-only">Search</span><input class="input" type="search" name="q" value="<?= e($search) ?>" placeholder="Search name or reference"></label>
  <select class="select" name="program" data-autosubmit aria-label="Program"><option value="0">All programs</option><?php foreach ($programs as $p): ?><option value="<?= (int)$p['program_id'] ?>"<?= $programId === (int)$p['program_id'] ? ' selected' : '' ?>><?= e($p['title']) ?></option><?php endforeach; ?></select>
  <select class="select" name="result" data-autosubmit aria-label="Result"><option value="">All results</option><?php foreach (['approved', 'waitlisted', 'not_endorsed', 'in_queue', 'needs_correction', 'closed_incomplete'] as $s): ?><option value="<?= $s ?>"<?= $result === $s ? ' selected' : '' ?>><?= e(app_status_meta($s)[0]) ?></option><?php endforeach; ?></select>
</form>
<div class="card card-flush">
  <?php if (!$rows): ?><?= empty_state($search !== '' ? 'No match' : 'No results yet', $search !== '' ? 'Try another name or reference.' : 'Results appear as applications are verified.', 'clipboard-check') ?><?php else: ?>
  <div class="table-wrap"><table class="table stack-sm">
    <thead><tr><th>Queue no.</th><th>Applicant</th><th>Program</th><th>Compliance</th><th>Status</th><th>Verified</th><th></th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?>
      <tr>
        <td data-label="Queue no."><?= $r['queue_no'] ? '<span class="queue-no">' . (int)$r['queue_no'] . '</span>' : '<span class="muted">—</span>' ?></td>
        <td data-label="Applicant"><span class="cell-title"><?= e(full_name_of($r)) ?></span><span class="cell-sub"><?= e($r['reference_no']) ?></span></td>
        <td data-label="Program"><?= e($r['program_title']) ?></td>
        <td data-label="Compliance" class="num"><?= e(pct($r['compliance_pct'])) ?></td>
        <td data-label="Status"><?= app_status_badge($r['status']) ?></td>
        <td data-label="Verified"><?= e(fmt_datetime($r['verified_at'])) ?></td>
        <td data-label="" class="t-right"><a class="btn btn-outline btn-sm" href="<?= e(url('application-view.php?id=' . (int)$r['application_id'])) ?>" data-remote="drawer"><?= icon('eye', 15) ?>View</a></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</div>
<?php page_end();
