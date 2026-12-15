<?php
/**
 * AYUDA-CHECK configuration.
 *
 * Edit the values below for your XAMPP setup. To keep machine-specific
 * settings out of this file, create config/config.local.php that returns
 * an array with only the keys you want to override.
 */
$config = [
    'app_name'      => 'AYUDA-CHECK',
    'app_tagline'   => 'Automated Cash Assistance Eligibility Checker',

    // The organization identity (barangay name, municipality, province,
    // service coverage) is NOT set here: the Barangay Captain manages it in
    // Organization Settings, stored in the organization_settings table.

    // Leave empty to auto-detect (works for http://localhost/ayuda-check/).
    'base_url'      => '',

    'timezone'      => 'Asia/Manila',
    'debug'         => false,

    'db' => [
        'driver'   => 'mysql',
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'name'     => 'ayuda_check',
        'user'     => 'root',
        'pass'     => '',
        'charset'  => 'utf8mb4',
    ],

    // Idle minutes before a signed-in user is logged out.
    'session_idle_minutes' => 30,

    // Login protection: lock a username/IP after this many failures
    // within the window below.
    'login_max_attempts'   => 5,
    'login_window_minutes' => 15,

    'upload' => [
        'max_bytes' => 5 * 1024 * 1024,   // 5 MB per document
        'allowed'   => [                  // MIME type => extension
            'image/jpeg'      => 'jpg',
            'image/png'       => 'png',
            'image/webp'      => 'webp',
            'application/pdf' => 'pdf',
        ],
    ],

    // Automated validation thresholds (applied to real OCR results).
    'validation' => [
        'min_confidence'   => 80.0,  // % average recognition confidence
        'min_characters'   => 20,    // minimum extracted characters
        'income_tolerance' => 0.10,  // 10% difference allowed between declared and OCR-read income
        'fuzzy_threshold'  => 0.80,  // similarity needed to accept OCR'd names/keywords
    ],

    // PaddleOCR.js (official SDK: @paddleocr/paddleocr-js).
    // The scanner first tries a local copy in assets/vendor/ (see
    // tools/README-OCR.md), then the CDN sources below in order.
    'ocr' => [
        'sdk_version' => '0.4.2',
        'ort_version' => '1.24.3',
        'lang'        => 'en',
        'ocr_version' => 'PP-OCRv5',
        'cdn_sources' => [
            'https://esm.sh/@paddleocr/paddleocr-js@0.4.2?deps=onnxruntime-web@1.24.3',
            'https://cdn.jsdelivr.net/npm/@paddleocr/paddleocr-js@0.4.2/+esm',
        ],
        'ort_wasm_cdn' => 'https://cdn.jsdelivr.net/npm/onnxruntime-web@1.24.3/dist/',
        'pdfjs_cdn'    => 'https://cdn.jsdelivr.net/npm/pdfjs-dist@4.10.38/build/pdf.min.mjs',
        'pdfjs_worker' => 'https://cdn.jsdelivr.net/npm/pdfjs-dist@4.10.38/build/pdf.worker.min.mjs',
        'max_pdf_pages' => 2,
    ],
];

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    $override = require $local;
    if (is_array($override)) {
        $config = array_replace_recursive($config, $override);
    }
}

return $config;
