<?php
/**
 * GET ?id=APPLICATION_ID - live preview of the automated checks using the
 * current form entries and stored OCR results. Nothing is recorded; the
 * official run happens when the resident submits.
 */
require __DIR__ . '/../includes/bootstrap.php';

$user = current_user() ?? json_error('Please sign in again.', 401);
$app = find_application(input_int('id'));
if (!$app || !can_view_application($app)) json_error('Application not found.', 404);

$result = validation_preview($app);
$docs = application_documents((int)$app['application_id']);
$reqDocs = program_documents((int)$app['program_id']);
$completed = array_filter($docs, fn($d) => $d['ocr_status'] === 'completed');
$avg = $completed ? array_sum(array_map(fn($d) => (float)$d['ocr_confidence'], $completed)) / count($completed) : null;

$checks = array_map(function ($c) {
    $display = check_display_status($c);
    [$label, $tone] = check_status_meta($display);
    return [
        'type' => $c['check_type'],
        'req_doc_id' => $c['req_doc_id'],
        'label' => $c['label'],
        'found' => $c['found'],
        'confidence' => $c['confidence'],
        'status' => $c['status'],
        'display_status' => $display,
        'status_label' => $label,
        'name' => isset($c['name']) ? name_match_public($c['name']) : null,
        'details' => details_public($c['details'] ?? null),
        'tone' => $tone,
        'remarks' => $c['remarks'],
        'passed' => $c['passed'],
    ];
}, $result['checks']);

json_out([
    'ok' => true,
    'passed' => $result['passed'],
    'total' => $result['total'],
    'pct' => $result['pct'],
    'full' => $result['full'],
    'documents' => [
        'required' => count($reqDocs),
        'uploaded' => count($docs),
        'missing' => max(0, count($reqDocs) - count($docs)),
        'ocr_processed' => count($completed),
        'avg_confidence' => $avg !== null ? round($avg, 1) : null,
    ],
    'checks' => $checks,
]);
