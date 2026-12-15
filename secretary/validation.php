<?php
require __DIR__ . '/../includes/bootstrap.php';
$user = require_role('secretary');

$programId = input_int('program');
$band = (string)input('band');
$params = [];
$where = "a.status <> 'draft'";
if ($programId) { $where .= ' AND a.program_id = ?'; $params[] = $programId; }
$rows = q_all(
    "SELECT a.*, p.title AS program_title,
            (SELECT COUNT(*) FROM validation_results r WHERE r.application_id = a.application_id AND r.run_no = a.validation_runs AND r.result_status = 'missing') AS n_missing,
            (SELECT COUNT(*) FROM validation_results r WHERE r.application_id = a.application_id AND r.run_no = a.validation_runs AND r.result_status = 'unreadable') AS n_unreadable,
            (SELECT COUNT(*) FROM validation_results r WHERE r.application_id = a.application_id AND r.run_no = a.validation_runs AND r.result_status = 'mismatch') AS n_mismatch,
            (SELECT COUNT(*) FROM validation_results r WHERE r.application_id = a.application_id AND r.run_no = a.validation_runs AND r.result_status IN ('needs_correction','not_met')) AS n_other
       FROM applications a JOIN programs p ON p.program_id = a.program_id
      WHERE $where ORDER BY a.last_validated_at DESC",
    $params
);
$bands = ['0–49%' => 0, '50–79%' => 0, '80–99%' => 0, '100%' => 0];
foreach ($rows as $r) {
    $v = (float)$r['compliance_pct'];
    $k = $v >= 100 ? '100%' : ($v >= 80 ? '80–99%' : ($v >= 50 ? '50–79%' : '0–49%'));
    $bands[$k]++;
}
$full = $bands['100%'];
$avg = $rows ? array_sum(array_map(fn($r) => (float)$r['compliance_pct'], $rows)) / count($rows) : 0;
if ($band !== '' && isset($bands[$band])) {
    $rows = array_values(array_filter($rows, function ($r) use ($band) {
        $v = (float)$r['compliance_pct'];
        return match ($band) { '100%' => $v >= 100, '80–99%' => $v >= 80 && $v < 100, '50–79%' => $v >= 50 && $v < 80, default => $v < 50 };
    }));
}
$issueTotals = q_one(
    "SELECT SUM(CASE WHEN r.result_status = 'missing' THEN 1 ELSE 0 END) AS missing,
            SUM(CASE WHEN r.result_status = 'unreadable' THEN 1 ELSE 0 END) AS unreadable,
            SUM(CASE WHEN r.result_status = 'mismatch' THEN 1 ELSE 0 END) AS mismatch,
            SUM(CASE WHEN r.result_status IN ('needs_correction','not_met') THEN 1 ELSE 0 END) AS other
       FROM validation_results r JOIN applications a ON a.application_id = r.application_id AND r.run_no = a.validation_runs
      WHERE a.status IN ('needs_correction','closed_incomplete')" . ($programId ? ' AND a.program_id = ?' : ''),
    $programId ? [$programId] : []
);
$programs = q_all("SELECT program_id, title FROM programs WHERE status = 'published' ORDER BY title");

page_start([
    'title' => 'Automated validation results',
    'subtitle' => 'How submitted applications fared against their program requirements. Only exactly 100% enters the FCFS queue.',
    'active' => 'validation',
]);
?>
<form class="toolbar" method="get">
  <select class="select" name="program" data-autosubmit aria-label="Program"><option value="0">All programs</option><?php foreach ($programs as $p): ?><option value="<?= (int)$p['program_id'] ?>"<?= $programId === (int)$p['program_id'] ? ' selected' : '' ?>><?= e($p['title']) ?></option><?php endforeach; ?></select>
  <select class="select" name="band" data-autosubmit aria-label="Compliance band"><option value="">All compliance levels</option><?php foreach (array_keys($bands) as $b): ?><option<?= $band === $b ? ' selected' : '' ?>><?= e($b) ?></option><?php endforeach; ?></select>
</form>
<div class="stats">
  <?= stat_card('Submitted applications', array_sum($bands), 'clipboard-list') ?>
  <?= stat_card('Exactly 100% compliant', $full, 'check-circle', 'success') ?>
  <?= stat_card('Below 100%', array_sum($bands) - $full, 'alert-triangle', 'warning') ?>
  <?= stat_card('Average compliance', round($avg, 1), 'gauge', 'info', 'percent of requirements met') ?>
</div>
<div class="grid grid-2 mb-3">
  <div class="card">
    <h2>Compliance distribution</h2><p class="muted tiny mt-1">Number of submitted applications in each compliance band.</p>
    <div class="chart mt-2" data-chart='<?= e(json_encode(['labels' => array_keys($bands), 'values' => array_values($bands), 'unit' => 'applications', 'xLabel' => 'Compliance', 'yLabel' => 'Applications', 'title' => 'Compliance distribution'])) ?>'><div class="skeleton skeleton-chart"></div></div>
  </div>
  <div class="card">
    <h2>Open issues on incomplete applications</h2><p class="muted tiny mt-1">Flags from the latest validation run of applications below 100%.</p>
    <?php $iss = ['Missing requirement' => (int)$issueTotals['missing'], 'Unreadable document' => (int)$issueTotals['unreadable'], 'Information mismatch' => (int)$issueTotals['mismatch'], 'Needs correction or not met' => (int)$issueTotals['other']]; $mx = max(1, max($iss)); ?>
    <div class="hbar-list mt-3">
      <?php foreach ($iss as $label => $n): ?>
        <div class="hbar-row"><span><?= e($label) ?></span><span class="track"><span class="fill" style="--w:<?= round($n / $mx * 100) ?>%"></span></span><span class="val"><?= $n ?></span></div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<div class="card card-flush">
  <?php if (!$rows): ?><?= empty_state('No validation results', 'Results appear once residents submit applications.', 'scan-text') ?><?php else: ?>
  <div class="table-wrap"><table class="table stack-sm">
    <thead><tr><th>Applicant</th><th>Program</th><th>Compliance</th><th>Flags in latest run</th><th>Runs</th><th>Last checked</th><th>Status</th><th></th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?>
      <tr>
        <td data-label="Applicant"><span class="cell-title"><?= e(full_name_of($r)) ?></span><span class="cell-sub"><?= e($r['reference_no']) ?></span></td>
        <td data-label="Program"><?= e($r['program_title']) ?></td>
        <td data-label="Compliance"><div class="compliance"><?= progress_bar((float)$r['compliance_pct']) ?><span class="progress-label"><?= (int)$r['passed_checks'] ?>/<?= (int)$r['total_checks'] ?></span></div></td>
        <td data-label="Flags"><div class="row" style="gap:4px">
          <?php if ($r['n_missing']): ?><span class="badge badge-danger"><?= (int)$r['n_missing'] ?> missing</span><?php endif; ?>
          <?php if ($r['n_unreadable']): ?><span class="badge badge-warning"><?= (int)$r['n_unreadable'] ?> unreadable</span><?php endif; ?>
          <?php if ($r['n_mismatch']): ?><span class="badge badge-danger"><?= (int)$r['n_mismatch'] ?> mismatch</span><?php endif; ?>
          <?php if ($r['n_other']): ?><span class="badge badge-warning"><?= (int)$r['n_other'] ?> to correct</span><?php endif; ?>
          <?php if (!$r['n_missing'] && !$r['n_unreadable'] && !$r['n_mismatch'] && !$r['n_other']): ?><span class="badge badge-success">None</span><?php endif; ?>
        </div></td>
        <td data-label="Runs" class="num"><?= (int)$r['validation_runs'] ?></td>
        <td data-label="Last checked"><?= e(fmt_datetime($r['last_validated_at'])) ?></td>
        <td data-label="Status"><?= app_status_badge($r['status']) ?></td>
        <td data-label="" class="t-right"><a class="btn btn-outline btn-sm" href="<?= e(url('application-view.php?id=' . (int)$r['application_id'])) ?>" data-remote="drawer"><?= icon('eye', 15) ?>Details</a></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</div>
<?php page_end();
