<?php
/**
 * POST multipart: application_id, req_doc_id, file
 * Stores (or replaces) the resident's file for one required document and
 * resets its OCR fields so it must be scanned again.
 */
require __DIR__ . '/../includes/bootstrap.php';

if (!is_post()) json_error('Method not allowed.', 405);
$user = current_user() ?? json_error('Please sign in again.', 401);
if ($user['role'] !== 'resident') json_error('Only residents can upload application documents.', 403);
verify_csrf();

$appId = input_int('application_id');
$reqId = input_int('req_doc_id');
$app = find_application($appId);
if (!$app || (int)$app['resident_id'] !== (int)$user['user_id']) json_error('Application not found.', 404);
if (!application_is_editable($app)) json_error('This application can no longer be changed.', 409);
$req = q_one('SELECT * FROM required_documents WHERE req_doc_id = ? AND program_id = ?', [$reqId, (int)$app['program_id']]);
if (!$req) json_error('This document is not required by the program.', 422);

try {
    $meta = store_uploaded_document($_FILES['file'] ?? [], $appId);
} catch (DomainException $e) {
    json_error($e->getMessage(), 422);
}

$old = q_one('SELECT * FROM application_documents WHERE application_id = ? AND req_doc_id = ?', [$appId, $reqId]);
$ts = now();
try {
    tx(function () use ($old, $appId, $reqId, $meta, $ts) {
        if ($old) {
            q(
                "UPDATE application_documents SET original_name = ?, stored_name = ?, file_path = ?, mime_type = ?, file_size = ?, file_hash = ?,
                        ocr_status = 'pending', ocr_text = NULL, ocr_confidence = NULL, ocr_lines = NULL, ocr_line_count = 0,
                        ocr_engine = NULL, ocr_ms = NULL, ocr_quality = NULL, ocr_error = NULL, uploaded_at = ?, ocr_at = NULL
                  WHERE app_doc_id = ?",
                [$meta['original_name'], $meta['stored_name'], $meta['file_path'], $meta['mime_type'], $meta['file_size'], $meta['file_hash'], $ts, (int)$old['app_doc_id']]
            );
        } else {
            q(
                "INSERT INTO application_documents (application_id, req_doc_id, original_name, stored_name, file_path, mime_type, file_size, file_hash, ocr_status, ocr_line_count, uploaded_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', 0, ?)",
                [$appId, $reqId, $meta['original_name'], $meta['stored_name'], $meta['file_path'], $meta['mime_type'], $meta['file_size'], $meta['file_hash'], $ts]
            );
        }
        q('UPDATE applications SET updated_at = ? WHERE application_id = ?', [$ts, $appId]);
    });
} catch (Throwable $e) {
    @unlink(upload_root() . DIRECTORY_SEPARATOR . $meta['file_path']);
    throw $e;
}
if ($old) {
    delete_document_file($old);
}
$doc = q_one('SELECT * FROM application_documents WHERE application_id = ? AND req_doc_id = ?', [$appId, $reqId]);
log_activity($old ? 'document_replaced' : 'document_uploaded', 'application', $appId, $req['document_name'] . ': ' . $meta['original_name']);

json_out([
    'ok' => true,
    'document' => [
        'id' => (int)$doc['app_doc_id'],
        'name' => $doc['original_name'],
        'mime' => $doc['mime_type'],
        'size' => (int)$doc['file_size'],
        'size_label' => format_bytes((int)$doc['file_size']),
        'sha256' => $doc['file_hash'],
        'url' => url('file.php?id=' . (int)$doc['app_doc_id']),
    ],
]);
