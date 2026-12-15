<?php
/** PDF / CSV export of a report. */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/reports.php';
require __DIR__ . '/includes/pdf.php';
$user = require_role('secretary', 'captain');

$type = (string)input('type', 'summary');
$f = report_filters_from_request();
$report = build_report($type, $f);
$format = input('format') === 'csv' ? 'csv' : 'pdf';
$file = 'ayuda-check-' . $report['type'] . '-' . date('Ymd-His') . '.' . $format;
log_activity('report_exported', 'report', null, $report['type'] . ' as ' . $format);

if ($format === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $file . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows ñ and ₱ correctly
    fputcsv($out, [implode(' - ', array_filter([$report['title'], org_report_line()])) . ' - generated ' . fmt_datetime(now())], ',', '"', '\\');
    fputcsv($out, [report_filter_text($f)], ',', '"', '\\');
    fputcsv($out, array_map(fn($c) => $c[0], $report['columns']), ',', '"', '\\');
    foreach ($report['rows'] as $row) {
        // Neutralize spreadsheet formulas in user-entered text
        fputcsv($out, array_map(fn($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, $row), ',', '"', '\\');
    }
    fclose($out);
    exit;
}

$pdf = report_pdf($report, $f, $user);
header('Content-Type: application/pdf');
header('Content-Disposition: ' . (input('inline') ? 'inline' : 'attachment') . '; filename="' . $file . '"');
header('Content-Length: ' . strlen($pdf));
echo $pdf;
