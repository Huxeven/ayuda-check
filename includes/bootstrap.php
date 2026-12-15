<?php
/**
 * Loaded at the top of every page and API endpoint.
 */
declare(strict_types=1);

$GLOBALS['AYUDA_CONFIG'] = require __DIR__ . '/../config/config.php';

date_default_timezone_set($GLOBALS['AYUDA_CONFIG']['timezone'] ?? 'Asia/Manila');
mb_internal_encoding('UTF-8');

$__debug = (bool)($GLOBALS['AYUDA_CONFIG']['debug'] ?? false);
error_reporting(E_ALL);
ini_set('display_errors', $__debug ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/../storage/logs/php-error.log');

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/criteria.php';
require_once __DIR__ . '/organization.php';
require_once __DIR__ . '/validator.php';
require_once __DIR__ . '/doc_types.php';
require_once __DIR__ . '/name_match.php';
require_once __DIR__ . '/doc_details.php';
require_once __DIR__ . '/workflow.php';
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/partials.php';
require_once __DIR__ . '/uploads.php';

// Security headers
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');

set_exception_handler(function (Throwable $e) use ($__debug): void {
    error_log('[AYUDA-CHECK] ' . $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['ok' => false, 'error' => $__debug ? $e->getMessage() : 'A server error occurred. Please try again.']);
        return;
    }
    $title = 'Something went wrong';
    $message = $e instanceof PDOException && str_contains($e->getMessage(), 'SQLSTATE[HY000] [')
        ? 'The system cannot reach the database. Make sure MySQL is running in XAMPP and the ayuda_check database was imported.'
        : 'An unexpected error occurred. Please go back and try again.';
    if ($e instanceof PDOException && is_missing_schema_error($e)) {
        $title = 'Database upgrade needed';
        $message = 'Import database/upgrade_v2.sql into the ayuda_check database (phpMyAdmin > Import), then reload this page. No records are deleted.';
    }
    if ($__debug) {
        $message .= ' (' . $e->getMessage() . ')';
    }
    require __DIR__ . '/error_page.php';
});

start_secure_session();

// v2 files on a v1 database: stop with clear instructions instead of failing page by page
if (org_table_missing()) {
    if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')) {
        json_out(['ok' => false, 'error' => 'Database upgrade needed: import database/upgrade_v2.sql.'], 503);
    }
    http_response_code(503);
    $title = 'Database upgrade needed';
    $message = 'Import database/upgrade_v2.sql into the ayuda_check database (phpMyAdmin > Import), then reload this page. No records are deleted.';
    require __DIR__ . '/error_page.php';
    exit;
}

// Applications that missed their program's application period without
// reaching 100% compliance are closed automatically.
if (current_user()) {
    expire_overdue_applications();
}
