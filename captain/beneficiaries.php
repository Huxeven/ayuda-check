<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('captain');

$programId = input_int('program');
$search = str_limit((string)input('q'), 80);
$params = [];
$where = "a.final_result = 'approved'";
if ($programId) { $where .= ' AND a.program_id = ?'; $params[] = $programId; }
if ($search !== '') { $where .= ' AND (a.first_name LIKE ? OR a.last_name LIKE ? OR a.reference_no LIKE ?)'; array_push($params, "%$search%", "%$search%", "%$search%"); }
$rows = q_all(
    "SELECT a.*, p.title AS program_title, p.amount, v.queue_no, v.verified_at, u.full_name AS secretary_name
       FROM applications a JOIN programs p ON p.program_id = a.program_id
       JOIN verifications v ON v.application_id = a.application_id
       JOIN users u ON u.user_id = v.secretary_id
      WHERE $where ORDER BY p.title, v.queue_no",
    $params
);
$programs = q_all("SELECT program_id, title FROM programs WHERE status = 'published' ORDER BY title");
$totalAmount = array_sum(array_map(fn($r) => (float)$r['amount'], $rows));
$exportQs = http_build_query(['type' => 'beneficiaries', 'program' => $programId, 'q' => $search]);

page_start([
    'title' => 'Final beneficiary list',
    'subtitle' => 'Residents who were verified, endorsed and approved, in FCFS order per program. View only.',
    'active' => 'beneficiaries',
    'actions' => '<a class="btn btn-outline" href="' . e(url('report-export.php?format=pdf&' . $exportQs)) . '">' . icon('download', 16) . 'Export PDF</a><a class="btn btn-outline" href="' . e(url('reports.php?print=1&' . $exportQs)) . '" target="_blank">' . icon('printer', 16) . 'Print</a>',
]);
?>
<form class="toolbar" method="get">
  <label class="search"><?= icon('search', 16) ?><span class="sr-only">Search</span><input class="input" type="search" name="q" value="<?= e($search) ?>" placeholder="Search beneficiary"></label>
  <select class="select" name="program" data-autosubmit aria-label="Program"><option value="0">All programs</option><?php foreach ($programs as $p): ?><option value="<?= (int)$p['program_id'] ?>"<?= $programId === (int)$p['program_id'] ? ' selected' : '' ?>><?= e($p['title']) ?></option><?php endforeach; ?></select>
  <span class="spacer"></span>
  <span class="tiny muted"><?= count($rows) ?> beneficiaries, total <?= e(money($totalAmount)) ?></span>
</form>
<div class="card card-flush">
  <?php if (!$rows): ?><?= empty_state('No beneficiaries yet', 'Beneficiaries appear after the Secretary verifies and endorses applications in FCFS order.', 'award') ?><?php else: ?>
  <div class="table-wrap"><table class="table stack-sm">
    <thead><tr><th>Queue no.</th><th>Beneficiary</th><th>Program</th><th>Barangay</th><th>Amount</th><th>Verified by</th><th>Endorsed on</th><th>Result</th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?>
      <tr>
        <td data-label="Queue no."><span class="queue-no"><?= (int)$r['queue_no'] ?></span></td>
        <td data-label="Beneficiary"><a class="cell-title" href="<?= e(url('application-view.php?id=' . (int)$r['application_id'])) ?>" data-remote="drawer"><?= e(full_name_of($r)) ?></a><span class="cell-sub"><?= e($r['reference_no']) ?></span></td>
        <td data-label="Program"><?= e($r['program_title']) ?></td>
        <td data-label="Barangay"><?= e($r['barangay']) ?></td>
        <td data-label="Amount" class="num"><?= e(money($r['amount'])) ?></td>
        <td data-label="Verified by"><?= e($r['secretary_name']) ?></td>
        <td data-label="Endorsed on"><?= e(fmt_date($r['verified_at'])) ?></td>
        <td data-label="Result"><span class="badge badge-success">Approved</span></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</div>
<?php page_end();
