<?php
/**
 * Name matching self-test (command line only).
 *
 *   C:\xampp\php\php.exe tools\name_match_test.php
 *
 * Runs the name normalization and matching used by the OCR validation against
 * common document formats and prints MATCH / POSSIBLE MATCH / MISMATCH.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$GLOBALS['AYUDA_CONFIG'] = require __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/validator.php';
require_once __DIR__ . '/../includes/name_match.php';

// [first, middle, last], OCR text, expected status
$cases = [
    // Required by the specification
    [['John', 'Clark', 'Arnaiz'], 'JOHN CLARK ARNAIZ', 'match'],
    [['John', 'Clark', 'Arnaiz'], 'john clark arnaiz', 'match'],
    [['John', 'Clark', 'Arnaiz'], 'ARNAIZ, JOHN CLARK', 'match'],
    [['John', 'Clark', 'Arnaiz'], 'Arnaiz ,   John    Clark.', 'match'],
    [['John', 'Clark', 'Arnaiz'], 'ARNAIZ JOHN CLARK', 'match'],
    [['John', 'Clark', 'Arnaiz'], 'JOHN C. ARNAIZ', 'possible'],
    [['John', 'Clark', 'Arnaiz'], 'ARNAIZ, JOHN C.', 'possible'],
    [['John', 'Clark', 'Arnaiz'], 'JOHN ARNAIZ', 'possible'],
    [['John', 'Clark', 'Arnaiz'], 'CLARK JOHN ARNAIZ', 'possible'],
    [['John', 'Clark', 'Arnaiz'], 'JOHN PAUL ARNAIZ', 'mismatch'],
    [['John', 'Clark', 'Arnaiz'], 'MARK CLARK ARNAIZ', 'mismatch'],
    [['John', 'Clark', 'Arnaiz'], 'JOHN CLARK REYES', 'mismatch'],
    // OCR slips
    [['John', 'Clark', 'Arnaiz'], 'J0HN CLARK ARNAIZ', 'possible'],
    [['John', 'Clark', 'Arnaiz'], 'JOHN CLARK ARNALZ', 'possible'],
    // Multi-word surnames and spacing
    [['Juan', 'Santos', 'Dela Cruz'], 'DELA CRUZ, JUAN SANTOS', 'match'],
    [['Juan', 'Santos', 'Dela Cruz'], 'JUAN SANTOS DELACRUZ', 'match'],
    [['Juan', 'Santos', 'Dela Cruz'], 'JUAN S. DE LA CRUZ', 'possible'],
    [['Juan', 'Santos', 'Dela Cruz'], 'This is to certify that JUAN SANTOS DELA CRUZ, of legal age, is a bona fide resident', 'match'],
    [['Juan', 'Santos', 'Dela Cruz'], 'ROSA DELOS SANTOS is a bona fide resident', 'mismatch'],
    // Labelled ID fields (value on the next line or the same line)
    [['Juan', 'Santos', 'Dela Cruz'], "Last Name\nDELA CRUZ\nGiven Names\nJUAN\nMiddle Name\nSANTOS", 'match'],
    [['Juan', 'Santos', 'Dela Cruz'], "Apelyido/Last Name\nDELA CRUZ\nMga Pangalan/Given Names\nJUAN\nGitnang Apelyido/Middle Name\nSANTOS", 'match'],
    [['Juan', 'Santos', 'Dela Cruz'], "Last Name: DELA CRUZ\nFirst Name: JUAN\nMiddle Name: S.", 'possible'],
    [['Juan', 'Santos', 'Dela Cruz'], "Last Name\nDELA CRUZ\nGiven Names\nJUAN SANTOS", 'match'],
    // Certificate of Registration (COR) style
    [['John Clark', 'Cabrera', 'Arnaiz'], 'Student Name: ARNAIZ, JOHN CLARK C.', 'possible'],
    [['John Clark', 'Cabrera', 'Arnaiz'], 'Name: ARNAIZ, JOHN CLARK CABRERA  Course: BSIT', 'match'],
    [['John Clark', 'Cabrera', 'Arnaiz'], 'Name: ARNAIZ, JOHN C.', 'possible'],
    // Abbreviations, suffixes, Ñ
    [['Maria', 'Lopez', 'Reyes'], 'MA. LOPEZ REYES', 'possible'],
    [['Maria Cristina', 'Lopez', 'Reyes'], 'MARIA LOPEZ REYES', 'possible'],
    [['Juan', 'Santos', 'Dela Cruz Jr.'], 'JUAN SANTOS DELA CRUZ JR.', 'match'],
    [['Juan', 'Santos', 'Dela Cruz Jr.'], 'DELA CRUZ, JUAN SANTOS JR', 'match'],
    [['Juan', 'Santos', 'Dela Cruz Jr.'], 'JUAN SANTOS DELA CRUZ', 'possible'],
    [['Juan', 'Santos', 'Dela Cruz Jr.'], 'JUAN SANTOS DELA CRUZ SR.', 'mismatch'],
    [['Jose', 'Bautista', 'Peña'], 'JOSE BAUTISTA PENA', 'match'],
    [['Jose', 'Bautista', 'Pena'], 'PEÑA, JOSE BAUTISTA', 'match'],
    // No middle name on the application
    [['Ana', '', 'Lim'], 'ANA LIM', 'match'],
    [['Ana', '', 'Lim'], 'ANA M. LIM', 'possible'],
    [['Ana', '', 'Lim'], 'SANTANA LIMITED', 'mismatch'],
    // PhilSys National ID as PaddleOCR reads it: security print and hologram lines
    // beside the labels come out as short lines between a label and its value
    [['John Clark', 'Tapil', 'Arnaiz'], philid('ARNAIZ', 'JOHN CLARK', 'TAPIL', ['≡≡≡', '≡≡', '—']), 'match'],
    [['John Clark', 'Tapil', 'Arnaiz'], philid('ARNAIZ', 'JOHN CLARK', 'TAPIL', ['EEEE', 'llll', 'EE']), 'match'],
    [['John Clark', 'Tapil', 'Arnaiz'], philid('ARNAIZ', 'JOHN CLARK', 'TAPIL', ['', '', ''], 'Apelyido/LastName', 'MgaPangalan/GivenNames'), 'match'],
    [['John Clark', 'Tapil', 'Arnaiz'], "Apelyido/Last Name EEEE\n9\nARNAIZ\nMga Pangalan/Given Names\nJOHN CLARK\nGitnang Apelyido/Middle Name\nTAPIL", 'match'],
    [['John Clark', 'Tapil', 'Arnaiz'], philid('ARNA1Z', 'JOHN CLARK', 'TAPIL', ['≡≡≡', '≡≡', '—']), 'possible'],
    [['John Clark', 'Tapil', 'Arnaiz'], philid('REYES', 'JOHN CLARK', 'TAPIL', ['≡≡≡', 'EEEE', '—']), 'mismatch'],
    [['John Clark', 'Tapil', 'Arnaiz'], philid('ARNAIZ', 'JOHN CLARK', 'SANTOS', ['≡≡≡', 'EEEE', '—']), 'mismatch'],
    [['John Clark', 'Tapil', 'Arnaiz'], philid('REYES', 'JOHN CLARK', 'ARNAIZ', ['≡≡≡', 'EEEE', '—']), 'mismatch'],
    // The same ID layout with other residents' names
    [['Juan', 'Santos', 'Dela Cruz'], philid('DELA CRUZ', 'JUAN', 'SANTOS', ['≡≡≡', 'EEEE', '—']), 'match'],
    [['Maria Cristina', 'Lopez', 'Reyes'], philid('REYES', 'MARIA CRISTINA', 'LOPEZ', ['≡≡≡', 'EEEE', '—']), 'match'],
    [['Rosa', 'Ng', 'Tan'], philid('TAN', 'ROSA', 'NG', ['≡≡≡', 'EEEE', '—']), 'match'],
    [['Ana', '', 'Lim'], philid('LIM', 'ANA', '', ['≡≡≡', 'EEEE', '—']), 'match'],
    [['Pedro', 'Alonzo', 'Garcia Jr.'], philid('GARCIA JR', 'PEDRO', 'ALONZO', ['≡≡≡', 'EEEE', '—']), 'match'],
    [['Pedro', 'Alonzo', 'Garcia Jr.'], philid('GARCIA', 'PEDRO', 'ALONZO', ['≡≡≡', 'EEEE', '—']), 'possible'],
    [['Pedro', 'Alonzo', 'Garcia Jr.'], philid('GARCIA SR', 'PEDRO', 'ALONZO', ['≡≡≡', 'EEEE', '—']), 'mismatch'],
    [['Juan', 'Santos', 'Dela Cruz'], philid('DELA CRUZ', 'PEDRO', 'SANTOS', ['≡≡≡', 'EEEE', '—']), 'mismatch'],
    [['Ana', '', 'Lim'], philid('LIMBO', 'ANA', 'CRUZ', ['≡≡≡', 'EEEE', '—']), 'mismatch'],
    // Field labels too blurred to read: the parts are only on lines of their own
    [['John Clark', 'Tapil', 'Arnaiz'], philid('ARNAIZ', 'JOHN CLARK', 'TAPIL', ['≡', '≡', '≡'], 'Apeiyldo/Lasl Narne', 'Mqa Panqalan/Glven Narnes'), 'possible'],
    [['John Clark', 'Tapil', 'Arnaiz'], "ARNAIZ\nMARIA LOURDES\nTAPIL", 'mismatch'],
    // School ID and Certificate of Registration
    [['John Clark', 'Tapil', 'Arnaiz'], "UNIVERSITY\nJOHN CLARK T. ARNAIZ\nBS IN INFORMATION TECHNOLOGY\nID No.: 5241261", 'possible'],
    [['John Clark', 'Tapil', 'Arnaiz'], "ID Number : 5241261\nName : ARNAIZ, JOHN CLARK TAPIL\nBSIT 2", 'match'],
    // Words the OCR glued together (missing spaces)
    [['John Clark', 'Tapil', 'Arnaiz'], "ID Number : 5241261\nName:ARNAIZ, JOHN CLARKTAPIL\nBSIT 2", 'match'],
    [['John Clark', 'Tapil', 'Arnaiz'], 'JOHNCLARK TAPILARNAIZ', 'match'],
    [['John Clark', 'Tapil', 'Arnaiz'], 'Name:ARNAIZ, JOHN CLARKTAP1L', 'possible'],
    [['Juan', 'Santos', 'Dela Cruz Jr.'], 'DELACRUZJR, JUANSANTOS', 'match'],
    [['John', '', 'Reyes'], 'JOHNSON REYES', 'mismatch'],
    [['Ana', '', 'Lim'], 'ANALIM', 'match'],
    // Suffix right after the surname
    [['Juan', 'Santos', 'Dela Cruz Jr.'], 'DELA CRUZ JR, JUAN SANTOS', 'match'],
    [['Juan', 'Santos', 'Dela Cruz Jr.'], 'DELA CRUZ SR, JUAN SANTOS', 'mismatch'],
    // One name split by the OCR into two boxes
    [['John Clark', 'Tapil', 'Arnaiz'], "JOHN CLARK\nTAPIL ARNAIZ\nBS IN INFORMATION TECHNOLOGY", 'match'],
    [['John Clark', 'Tapil', 'Arnaiz'], "JOHN CLARK\nT. ARNAIZ", 'possible'],
];

/** OCR lines of a PhilSys ID, with stray lines after the last, given and middle name labels. */
function philid(string $last, string $given, string $middle, array $noise, string $lastLabel = 'Apelyido/Last Name', string $givenLabel = 'Mga Pangalan/Given Names'): string
{
    $lines = ['REPUBLIKA NG PILIPINAS', 'Republic of the Philippines', 'PAMBANSANG PAGKAKAKILANLAN', 'Philippine Identification Card', '9',
        $lastLabel, $noise[0], $last, $givenLabel, $given, $noise[1], 'Gitnang Apelyido/Middle Name', $noise[2], $middle,
        'Petsa ng Kapanganakan/Date of Birth', 'MAY 25, 2006', 'PHL', 'MOLOBOLO, TUBURAN, CEBU'];
    return implode("\n", array_filter($lines, fn($l) => $l !== ''));
}

$labels = ['match' => 'MATCH', 'possible' => 'POSSIBLE MATCH', 'mismatch' => 'MISMATCH'];
$fail = 0;
foreach ($cases as $i => [[$f, $m, $l], $text, $want]) {
    $r = NameMatcher::match($f, $m, $l, $text);
    $ok = $r['status'] === $want;
    $fail += $ok ? 0 : 1;
    printf("%s %2d  %-28s %-46s %-15s %s\n", $ok ? 'PASS' : 'FAIL', $i + 1, trim("$f $m $l"), '"' . str_replace("\n", ' / ', mb_strimwidth($text, 0, 42, '…')) . '"', $labels[$r['status']], $r['reasons'] ? '(' . implode('; ', $r['reasons']) . ')' : '');
    if (!$ok) {
        echo "        expected {$labels[$want]}\n";
    }
}
printf("\n%d of %d cases passed\n", count($cases) - $fail, count($cases));
exit($fail ? 1 : 0);
