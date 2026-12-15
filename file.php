<?php
/**
 * Streams an uploaded document after checking that the signed-in user may
 * see it (the owner resident, the Secretary, or the Captain).
 */
require __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$doc = q_one('SELECT * FROM application_documents WHERE app_doc_id = ?', [input_int('id')]);
if (!$doc) not_found('Document not found.');
$app = find_application((int)$doc['application_id']);
if (!$app || !can_view_application($app)) {
    log_activity('file_access_denied', 'document', (int)$doc['app_doc_id']);
    forbidden('You do not have access to this document.');
}
$path = document_abs_path($doc);
if (!is_file($path)) not_found('The file is missing from storage.');

$name = preg_replace('/[^\w.\- ]+/', '_', $doc['original_name']) ?: 'document';
header('Content-Type: ' . $doc['mime_type']);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: ' . (input('download') ? 'attachment' : 'inline') . '; filename="' . $name . '"');
header('Cache-Control: private, max-age=300');
header('X-Frame-Options: SAMEORIGIN'); // allows the in-app PDF preview frame
if ($doc['mime_type'] !== 'application/pdf') {
    header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
}
readfile($path);
