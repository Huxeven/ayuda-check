<?php
/**
 * Secure document storage. Files live in storage/uploads (denied to the web
 * server by .htaccess) under random names and are only served through
 * file.php after an access check.
 */
declare(strict_types=1);

function upload_root(): string
{
    return realpath(__DIR__ . '/../storage/uploads') ?: (__DIR__ . '/../storage/uploads');
}

/**
 * Validate and store an uploaded file.
 * @return array{original_name:string, stored_name:string, file_path:string, mime_type:string, file_size:int, file_hash:string}
 */
function store_uploaded_document(array $file, int $appId): array
{
    $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($err !== UPLOAD_ERR_OK) {
        throw new DomainException(match ($err) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The file is larger than the server allows.',
            UPLOAD_ERR_PARTIAL => 'The upload was interrupted. Please try again.',
            UPLOAD_ERR_NO_FILE => 'Choose a file to upload.',
            default => 'The file could not be uploaded (error ' . (int)$err . ').',
        });
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        throw new DomainException('Invalid upload.');
    }
    $max = (int)config('upload.max_bytes', 5242880);
    $size = (int)filesize($file['tmp_name']);
    if ($size <= 0) {
        throw new DomainException('The file is empty.');
    }
    if ($size > $max) {
        throw new DomainException('The file is ' . format_bytes($size) . '. The limit is ' . format_bytes($max) . '.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: '';
    $allowed = (array)config('upload.allowed');
    if (!isset($allowed[$mime])) {
        throw new DomainException('Only JPG, PNG, WEBP images and PDF files are accepted.');
    }
    if (str_starts_with($mime, 'image/')) {
        $info = @getimagesize($file['tmp_name']);
        if ($info === false || $info[0] < 200 || $info[1] < 200) {
            throw new DomainException('The image is too small to read. Upload a photo at least 200×200 pixels.');
        }
    } else {
        $fh = fopen($file['tmp_name'], 'rb');
        $head = $fh ? fread($fh, 5) : '';
        if ($fh) fclose($fh);
        if ($head !== '%PDF-') {
            throw new DomainException('The PDF file appears to be damaged.');
        }
    }

    $dir = upload_root() . DIRECTORY_SEPARATOR . $appId;
    if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
        throw new RuntimeException('Cannot create the upload folder.');
    }
    $stored = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
    $dest = $dir . DIRECTORY_SEPARATOR . $stored;
    if (!move_uploaded_file($file['tmp_name'], $dest)) {
        throw new RuntimeException('Cannot save the uploaded file.');
    }
    @chmod($dest, 0640);

    $original = preg_replace('/[^\p{L}\p{N}._ -]+/u', '_', basename((string)($file['name'] ?? 'document'))) ?: 'document';
    return [
        'original_name' => str_limit($original, 255),
        'stored_name'   => $stored,
        'file_path'     => $appId . '/' . $stored,
        'mime_type'     => $mime,
        'file_size'     => $size,
        'file_hash'     => hash_file('sha256', $dest),
    ];
}

function document_abs_path(array $doc): string
{
    $rel = str_replace(['..', '\\'], ['', '/'], (string)$doc['file_path']);
    return upload_root() . DIRECTORY_SEPARATOR . $rel;
}

function delete_document_file(array $doc): void
{
    $path = document_abs_path($doc);
    if (is_file($path)) {
        @unlink($path);
    }
}

/** May the current user see this application's documents? */
function can_view_application(array $app): bool
{
    $u = current_user();
    if (!$u) return false;
    if ($u['role'] === 'resident') return (int)$app['resident_id'] === (int)$u['user_id'];
    return in_array($u['role'], ['secretary', 'captain'], true);
}
