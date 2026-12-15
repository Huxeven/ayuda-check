<?php
/**
 * POST JSON from the PaddleOCR.js scanner:
 * {
 *   doc_id, sha256, status: "completed"|"failed",
 *   lines: [{text, score}], engine, ms, quality: {...}, error
 * }
 * The server binds the result to the exact uploaded file (SHA-256), computes
 * the recognition confidence itself from the per-line scores, stores it, and
 * returns the automated check for this document.
 */
require __DIR__ . '/../includes/bootstrap.php';

if (!is_post()) json_error('Method not allowed.', 405);
$user = current_user() ?? json_error('Please sign in again.', 401);
if ($user['role'] !== 'resident') json_error('Only residents can submit OCR results.', 403);
verify_csrf();

$raw = file_get_contents('php://input', false, null, 0, 2 * 1024 * 1024);
$in = json_decode((string)$raw, true);
if (!is_array($in)) json_error('Invalid request body.', 400);

$docId = (int)($in['doc_id'] ?? 0);
$doc = q_one('SELECT * FROM application_documents WHERE app_doc_id = ?', [$docId]);
if (!$doc) json_error('Document not found.', 404);
$app = find_application((int)$doc['application_id']);
if (!$app || (int)$app['resident_id'] !== (int)$user['user_id']) json_error('Document not found.', 404);
if (!application_is_editable($app)) json_error('This application can no longer be changed.', 409);

$sha = strtolower((string)($in['sha256'] ?? ''));
if (!hash_equals((string)$doc['file_hash'], $sha)) {
    json_error('The scanned file does not match the uploaded file. Upload the document again.', 409);
}

$status = ($in['status'] ?? '') === 'completed' ? 'completed' : 'failed';
$engine = str_limit(preg_replace('/[^\w .:\-\/()+,@]/u', '', (string)($in['engine'] ?? 'PaddleOCR.js')) ?? 'PaddleOCR.js', 150);
$ms = max(0, min(600000, (int)($in['ms'] ?? 0)));
$quality = is_array($in['quality'] ?? null) ? array_intersect_key($in['quality'], array_flip(['brightness', 'contrast', 'sharpness', 'width', 'height', 'pages'])) : [];
$quality = array_map(fn($v) => is_numeric($v) ? round((float)$v, 2) : null, $quality);

$lines = [];
$weighted = 0.0;
$chars = 0;
if ($status === 'completed') {
    foreach (array_slice((array)($in['lines'] ?? []), 0, 600) as $l) {
        if (!is_array($l)) continue;
        $text = trim(str_limit((string)($l['text'] ?? ''), 500));
        $score = (float)($l['score'] ?? 0);
        if ($text === '' || !is_finite($score)) continue;
        $score = max(0.0, min(1.0, $score));
        $lines[] = ['text' => $text, 'score' => round($score, 4)];
        $len = mb_strlen($text);
        $weighted += $score * $len;
        $chars += $len;
    }
    if (!$lines) {
        $status = 'failed';
        $in['error'] = 'No text was detected on the document.';
    }
}

$ts = now();
if ($status === 'completed') {
    $confidence = round($weighted / max(1, $chars) * 100, 2);
    $text = implode("\n", array_column($lines, 'text'));
    q(
        "UPDATE application_documents SET ocr_status = 'completed', ocr_text = ?, ocr_confidence = ?, ocr_lines = ?, ocr_line_count = ?,
                ocr_engine = ?, ocr_ms = ?, ocr_quality = ?, ocr_error = NULL, ocr_at = ? WHERE app_doc_id = ?",
        [$text, $confidence, json_encode($lines, JSON_UNESCAPED_UNICODE), count($lines), $engine, $ms, json_encode($quality), $ts, $docId]
    );
} else {
    $error = str_limit(trim((string)($in['error'] ?? 'Text could not be extracted.')), 255);
    q(
        "UPDATE application_documents SET ocr_status = 'failed', ocr_text = NULL, ocr_confidence = NULL, ocr_lines = NULL, ocr_line_count = 0,
                ocr_engine = ?, ocr_ms = ?, ocr_quality = ?, ocr_error = ?, ocr_at = ? WHERE app_doc_id = ?",
        [$engine, $ms ?: null, json_encode($quality), $error, $ts, $docId]
    );
}
q('UPDATE applications SET updated_at = ? WHERE application_id = ?', [$ts, (int)$app['application_id']]);

$doc = q_one('SELECT * FROM application_documents WHERE app_doc_id = ?', [$docId]);
$req = q_one('SELECT * FROM required_documents WHERE req_doc_id = ?', [(int)$doc['req_doc_id']]);
$check = Validator::checkDocument($app, $req, $doc);
[$label, $tone] = check_status_meta(check_display_status($check));
$fieldRows = $status === 'completed' ? document_field_rows($check['name'] ?? null, document_address_check($app, $req, $doc), $check['details'] ?? null) : [];
log_activity('ocr_' . $status, 'application', (int)$app['application_id'], $req['document_name'] . ($status === 'completed' ? ': ' . pct($doc['ocr_confidence']) . ', ' . count($lines) . ' lines' : ''));

json_out([
    'ok' => true,
    'ocr' => [
        'status' => $doc['ocr_status'],
        'confidence' => $doc['ocr_confidence'] !== null ? (float)$doc['ocr_confidence'] : null,
        'line_count' => (int)$doc['ocr_line_count'],
        'characters' => $chars,
        'error' => $doc['ocr_error'],
    ],
    'check' => [
        'status' => $check['status'],
        'label' => $label,
        'tone' => $tone,
        'remarks' => $check['remarks'],
        'passed' => $check['passed'],
        'display_status' => check_display_status($check),
    ],
    // Name comparison after normalization; the original OCR text is kept unchanged
    'name' => isset($check['name']) ? name_match_public($check['name']) : null,
    // Details set by the Secretary (school year, semester, issue date, ...)
    'details' => details_public($check['details'] ?? null),
    // "Extracted text" summary: one row per field (name, address, details)
    'fields_html' => $fieldRows ? render_document_fields($fieldRows) : null,
    'field_lines' => document_field_lines($fieldRows),
]);
