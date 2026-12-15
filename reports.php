<?php
/** Report generation for the Secretary and the Barangay Captain. */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/reports.php';
$user = require_role('secretary', 'captain');

$types = report_types();
$type = (string)input('type', 'summary');
if (!isset($types[$type])) $type = 'summary';
$f = report_filters_from_request();
$report = build_report($type, $f);
$programs = q_all("SELECT program_id, title FROM programs WHERE status = 'published' ORDER BY title");
$qs = http_build_query(['type' => $type] + $f);
log_activity('report_viewed', 'report', null, $type);

// Print view: a clean standalone page that opens the print dialog
if (input('print')) {
    html_head($report['title'], 'print-page');
    ?>
    <main class="content" style="max-width:none;padding:24px">
      <div class="print-header" style="display:flex">
        <div><h2><?= e($report['title']) ?></h2><p class="tiny muted"><?= e(report_filter_text($f)) ?>, dates by <?= e($report['date_basis']) ?></p></div>
        <div style="text-align:right" class="tiny"><strong>AYUDA-CHECK</strong><br><?= e(org_report_line()) ?><br>Generated <?= e(fmt_datetime(now())) ?> by <?= e($user['full_name']) ?></div>
      </div>
      <p class="tiny mb-2"><?php foreach ($report['totals'] as $k => $v): ?><span style="margin-right:18px"><?= e($k) ?>: <strong><?= e((string)$v) ?></strong></span><?php endforeach; ?></p>
      <table class="table">
        <thead><tr><?php foreach ($report['columns'] as $c): ?><th class="<?= ($c[2] ?? '') === 'r' ? 't-right' : '' ?>"><?= e($c[0]) ?></th><?php endforeach; ?></tr></thead>
        <tbody><?php foreach ($report['rows'] as $row): ?><tr><?php foreach ($row as $i => $v): ?><td class="<?= ($report['columns'][$i][2] ?? '') === 'r' ? 't-right num' : '' ?>"><?= e((string)$v) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
        <?php if (!$report['rows']): ?><tr><td colspan="<?= count($report['columns']) ?>">No records match the selected filters.</td></tr><?php endif; ?></tbody>
      </table>
      <p class="tiny muted mt-3">OCR results assist validation only. Final results follow the Secretary’s human verification in FCFS order.</p>
    </main>
    <script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });</script>
    </body></html>
    <?php
    exit;
}

page_start([
    'title' => $user['role'] === 'captain' ? 'Processing reports' : 'Reports',
    'subtitle' => 'Reports are generated from the live application, queue and verification records.',
    'active' => 'reports',
]);
?>
<div class="report-cards mb-3">
  <?php foreach ($types as $k => [$label, $desc, $ic]): ?>
    <a class="report-type<?= $k === $type ? ' is-active' : '' ?>" href="?<?= e(http_build_query(['type' => $k] + $f)) ?>"><?= icon($ic, 20) ?><strong><?= e($label) ?></strong><small><?= e($desc) ?></small></a>
  <?php endforeach; ?>
</div>

<form class="card mb-3" method="get">
  <input type="hidden" name="type" value="<?= e($type) ?>">
  <div class="row-between"><div><h2>Report filters</h2><p class="muted tiny mt-1">Dates filter by <?= e($report['date_basis']) ?>.</p></div></div>
  <div class="form-grid mt-2" style="grid-template-columns:repeat(4,minmax(0,1fr))">
    <div class="field"><label for="program">Program</label><select class="select" id="program" name="program"><option value="0">All programs</option><?php foreach ($programs as $p): ?><option value="<?= (int)$p['program_id'] ?>"<?= $f['program'] === (int)$p['program_id'] ? ' selected' : '' ?>><?= e($p['title']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="from">Period from</label><input class="input" type="date" id="from" name="from" value="<?= e($f['from']) ?>"></div>
    <div class="field"><label for="to">Period to</label><input class="input" type="date" id="to" name="to" value="<?= e($f['to']) ?>"></div>
    <div class="field"><label for="q">Search applicant</label><input class="input" type="search" id="q" name="q" value="<?= e($f['q']) ?>" placeholder="Name or reference"></div>
  </div>
  <div class="form-actions" style="margin-top:16px;padding-top:16px">
    <a class="btn btn-ghost" href="?type=<?= e($type) ?>">Clear filters</a>
    <div class="row">
      <button class="btn btn-primary" type="submit"><?= icon('refresh', 16) ?>Generate report</button>
      <a class="btn btn-outline" href="<?= e(url('reports.php?print=1&' . $qs)) ?>" target="_blank" rel="noopener"><?= icon('printer', 16) ?>Print</a>
      <a class="btn btn-outline" href="<?= e(url('report-export.php?format=pdf&' . $qs)) ?>"><?= icon('download', 16) ?>Export PDF</a>
      <a class="btn btn-outline" href="<?= e(url('report-export.php?format=csv&' . $qs)) ?>"><?= icon('table', 16) ?>Export CSV</a>
    </div>
  </div>
</form>

<div class="card card-flush">
  <div class="card-head"><div><h2>Report preview: <?= e($report['title']) ?></h2><p><?= e(report_filter_text($f)) ?></p></div>
    <div class="row"><?php foreach ($report['totals'] as $k => $v): ?><span class="badge badge-brand"><?= e($k) ?>: <?= e((string)$v) ?></span><?php endforeach; ?></div></div>
  <?php if (!$report['rows']): ?>
    <?= empty_state('No records for this report yet', 'Try another program or period, or come back after applications are processed.', 'bar-chart') ?>
  <?php else: ?>
  <div class="table-wrap"><table class="table stack-sm">
    <thead><tr><?php foreach ($report['columns'] as $c): ?><th class="<?= ($c[2] ?? '') === 'r' ? 't-right' : '' ?>"><?= e($c[0]) ?></th><?php endforeach; ?></tr></thead>
    <tbody><?php foreach (array_slice($report['rows'], 0, 500) as $ri => $row): $isTotal = $type === 'summary' && $ri === count($report['rows']) - 1; ?>
      <tr<?= $isTotal ? ' style="background:var(--accent-2);font-weight:700"' : '' ?>><?php foreach ($row as $i => $v): ?><td data-label="<?= e($report['columns'][$i][0]) ?>" class="<?= ($report['columns'][$i][2] ?? '') === 'r' ? 't-right num' : '' ?>"><?= e((string)$v) ?></td><?php endforeach; ?></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <div class="table-foot"><span><?= count($report['rows']) ?> rows<?= count($report['rows']) > 500 ? ' (first 500 shown; exports include all)' : '' ?></span></div>
  <?php endif; ?>
</div>
<?php page_end();
