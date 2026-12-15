<?php
/**
 * Document details self-test (command line only).
 *
 *   C:\xampp\php\php.exe tools\doc_details_test.php
 *
 * Runs the school year, semester, issue date, expiry and required-text checks
 * that the Secretary can set per required document, against common document
 * wording, and prints MATCH / CONFIRM / MISMATCH.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$GLOBALS['AYUDA_CONFIG'] = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/criteria.php';
require_once __DIR__ . '/../includes/validator.php';
require_once __DIR__ . '/../includes/name_match.php';
require_once __DIR__ . '/../includes/doc_details.php';

// Fixed "today" so the results never depend on when the test is run
const TODAY = '2026-11-30';

// COR as PaddleOCR read it (Cebu Technological University, Tuburan Campus)
$cor = "Republic of the Philippines\nCEBU TECHNOLOGICAL UNIVERSITY\nTUBURAN CAMPUS\nCERTIFICATE OF REGISTRATION\n2nd Semester SY 2025-2026\n11/29/2026 2:07:27 PM\n"
    . "ID Number : 5241261\nName:ARNAIZ, JOHN CLARKTAPIL\nBSIT 2\nBS_INFOTECH_2A\nCLASSES START: JUNE 30, 2025\nTotal Units 22.00";
$coe = "CERTIFICATE OF ENROLLMENT\nThis is to certify that JUAN SANTOS DELA CRUZ is officially enrolled\nas a Grade 11 student for the First Semester, School Year 2026–2027.\nIssued this 3rd day of September, 2026 for whatever legal purpose it may serve.";
$indigency = "Republic of the Philippines\nBarangay Molobolo, Tuburan, Cebu\nCERTIFICATE OF INDIGENCY\nThis is to certify that MARIA LOPEZ REYES, of legal age,\nis an indigent resident of this barangay.\nGiven this 15th day of November, 2026 at Barangay Molobolo.";
$oldIndigency = "CERTIFICATE OF INDIGENCY\nThis is to certify that MARIA LOPEZ REYES is an indigent resident.\nIssued this 2nd day of March, 2025.";
$license = "REPUBLIC OF THE PHILIPPINES\nDRIVER'S LICENSE\nLast Name, First Name, Middle Name\nGARCIA, PEDRO ALONZO\nDate of Birth 1990/01/15\nExpiration Date\n2028/01/15";
$expired = "DRIVER'S LICENSE\nGARCIA, PEDRO ALONZO\nDate of Birth 1990/01/15\nValid Until: 2025/01/15";

$r = fn(string $type, string $value = '', string $label = '') => ['type' => $type, 'value' => $value, 'label' => $label];

// [label, rule, document text, expected]
$cases = [
    // School year
    ['COR is for SY 2025-2026', $r('school_year', '2025-2026'), $cor, 'match'],
    ['COR needs SY 2026-2027 (old COR)', $r('school_year', '2026-2027'), $cor, 'mismatch'],
    ['COE "School Year 2026–2027"', $r('school_year', '2026-2027'), $coe, 'match'],
    ['"S.Y. 2026-27"', $r('school_year', '2026-2027'), "ENROLLMENT FORM\nS.Y. 2026-27\nGrade 7", 'match'],
    ['OCR slip "SY 2O26-2O27"', $r('school_year', '2026-2027'), "Certificate of Registration\nSY 2O26-2O27", 'match'],
    ['school year not on document', $r('school_year', '2026-2027'), "CERTIFICATE OF REGISTRATION\nName: ARNAIZ, JOHN", 'possible'],
    ['"2025-2028" is not a school year', $r('school_year', '2026-2027'), "Ref no. 2025-2028", 'possible'],
    // Semester
    ['COR is 2nd Semester', $r('semester', '2'), $cor, 'match'],
    ['COR needs 1st Semester', $r('semester', '1'), $cor, 'mismatch'],
    ['COE "First Semester"', $r('semester', '1'), $coe, 'match'],
    ['"2ndSemester" glued', $r('semester', '2'), "CERTIFICATE OF REGISTRATION\n2ndSemester SY 2025-2026", 'match'],
    ['"Semester: II"', $r('semester', '2'), "Semester: II\nSY 2025-2026", 'match'],
    ['"Summer Class 2026"', $r('semester', 'summer'), "SUMMER CLASS 2026\nENROLLMENT", 'match'],
    ['"Unang Semestre"', $r('semester', '1'), "Unang Semestre, Taong Panuruan 2026-2027", 'match'],
    ['semester not on document', $r('semester', '1'), "CERTIFICATE OF ENROLLMENT\nSY 2026-2027", 'possible'],
    // Issued within N days
    ['indigency issued 15 days ago (180)', $r('issued_within', '180'), $indigency, 'match'],
    ['indigency issued Mar 2025 (180)', $r('issued_within', '180'), $oldIndigency, 'mismatch'],
    ['COE issued Sep 3 2026 (90)', $r('issued_within', '90'), $coe, 'match'],
    ['"Date Issued: 11/20/2026"', $r('issued_within', '30'), "BARANGAY CLEARANCE\nDate Issued: 11/20/2026", 'match'],
    ['"Date Issued" on the next line', $r('issued_within', '30'), "BARANGAY CLEARANCE\nDate Issued:\nNovember 20, 2026", 'match'],
    ['"ika-10 ng Nobyembre, 2026"', $r('issued_within', '30'), "Ibinigay ngayong ika-10 ng Nobyembre, 2026", 'match'],
    ['no label: COR print date', $r('issued_within', '30'), $cor, 'match'],
    ['no readable date at all', $r('issued_within', '180'), "CERTIFICATE OF INDIGENCY\nMARIA LOPEZ REYES", 'possible'],
    ['birth date is not an issue date', $r('issued_within', '180'), "CERTIFICATE\nDate of Birth: November 1, 2026", 'possible'],
    // Not expired
    ['license valid until 2028', $r('not_expired'), $license, 'match'],
    ['license expired 2025', $r('not_expired'), $expired, 'mismatch'],
    ['no expiry date', $r('not_expired'), "PHILIPPINE IDENTIFICATION CARD\nARNAIZ", 'possible'],
    // Required text
    ['COR shows BSIT', $r('text', 'BSIT, BS Information Technology', 'Course'), $cor, 'match'],
    ['COR is not BSED', $r('text', 'BSED', 'Course'), $cor, 'mismatch'],
    ['COE shows Grade 11', $r('text', 'Grade 11', 'Year level'), $coe, 'match'],
];

$labels = ['match' => 'MATCH', 'possible' => 'CONFIRM', 'mismatch' => 'MISMATCH'];
$fail = 0;
foreach ($cases as $i => [$name, $rule, $text, $want]) {
    $res = DocumentDetails::check([$rule], $text, TODAY)[0];
    $ok = $res['status'] === $want;
    $fail += $ok ? 0 : 1;
    printf("%s %2d  %-38s %-9s %s\n", $ok ? 'PASS' : 'FAIL', $i + 1, $name, $labels[$res['status']], '(' . $res['reason'] . ')');
    if (!$ok) {
        echo "        expected {$labels[$want]}\n";
    }
}

// Form input is cleaned to the stored form
$form = [
    [['type' => 'school_year', 'value' => 'SY 2025–26'], '2025-2026'],
    [['type' => 'semester', 'value' => '2nd Semester'], '2'],
    [['type' => 'semester', 'value' => 'first'], '1'],
    [['type' => 'semester', 'value' => 'Summer'], 'summer'],
    [['type' => 'issued_within', 'value' => '180'], '180'],
];
foreach ($form as [$row, $want]) {
    [$rules, $err] = DocumentDetails::fromForm([$row]);
    $got = $rules[0]['value'] ?? ('error: ' . $err);
    $ok = $got === $want;
    $fail += $ok ? 0 : 1;
    printf("%s     form %-13s %-16s -> %s\n", $ok ? 'PASS' : 'FAIL', $row['type'], '"' . $row['value'] . '"', $got);
}
foreach ([['type' => 'school_year', 'value' => '2025-2027'], ['type' => 'semester', 'value' => 'fourth'], ['type' => 'issued_within', 'value' => '0'], ['type' => 'text', 'value' => '']] as $row) {
    [, $err] = DocumentDetails::fromForm([$row]);
    $ok = $err !== null;
    $fail += $ok ? 0 : 1;
    printf("%s     form %-13s %-16s -> %s\n", $ok ? 'PASS' : 'FAIL', $row['type'], '"' . $row['value'] . '"', $err ?? 'accepted (should be rejected)');
}

$total = count($cases) + 9;
printf("\n%d of %d cases passed\n", $total - $fail, $total);
exit($fail ? 1 : 0);
