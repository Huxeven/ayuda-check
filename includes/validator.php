<?php
/**
 * Automated requirement validation.
 *
 * Inputs are the applicant's form entries and the text that PaddleOCR.js
 * actually extracted from each uploaded document (with its recognition
 * confidence). Output is one check per eligibility criterion and one per
 * required document, plus the compliance percentage.
 *
 * OCR only assists: this engine flags missing, unreadable or inconsistent
 * information. It never approves anyone - 100% compliance only lets an
 * application enter the FCFS queue for human verification.
 */
declare(strict_types=1);

final class Validator
{
    /**
     * @param array $app       applications row (form entries)
     * @param array $criteria  eligibility_criteria rows
     * @param array $reqDocs   required_documents rows
     * @param array $docsByReq application_documents rows keyed by req_doc_id
     * @return array{checks: array<int, array>, passed: int, total: int, pct: float, full: bool}
     */
    public static function evaluate(array $app, array $criteria, array $reqDocs, array $docsByReq, ?string $onDate = null, string $residencyMode = 'none'): array
    {
        $checks = [];
        $reqNames = [];
        foreach ($reqDocs as $rd) {
            $reqNames[(int)$rd['req_doc_id']] = $rd['document_name'];
        }
        // Text corpus from documents whose OCR actually completed
        $corpus = [];
        foreach ($docsByReq as $reqId => $doc) {
            if (($doc['ocr_status'] ?? '') === 'completed' && trim((string)$doc['ocr_text']) !== '') {
                $corpus[] = [
                    'name' => $reqNames[(int)$reqId] ?? 'document',
                    'raw'  => (string)$doc['ocr_text'],
                    'norm' => norm_text((string)$doc['ocr_text']),
                ];
            }
        }

        foreach ($criteria as $c) {
            $checks[] = self::checkCriterion($app, $c, $corpus, $onDate);
        }
        if ($residencyMode !== 'none') {
            $checks[] = self::checkResidency($app, $residencyMode, $reqDocs, $docsByReq);
        }
        foreach ($reqDocs as $rd) {
            $checks[] = self::checkDocument($app, $rd, $docsByReq[(int)$rd['req_doc_id']] ?? null, $onDate);
        }

        $total = count($checks);
        $passed = count(array_filter($checks, fn($c) => $c['passed']));
        return [
            'checks' => $checks,
            'passed' => $passed,
            'total'  => $total,
            // Display value only. Queue eligibility uses the integer comparison below.
            'pct'    => $total > 0 ? round($passed * 100 / $total, 2) : 0.0,
            'full'   => $total > 0 && $passed === $total,
        ];
    }

    /* ------------------------------------------------------ criteria */

    public static function checkCriterion(array $app, array $c, array $corpus, ?string $onDate = null): array
    {
        $field = (string)$c['field_name'];
        $label = criterion_sentence($c);
        $actual = applicant_value($app, $field, $onDate);
        $base = [
            'check_type'  => 'criterion',
            'criteria_id' => (int)$c['criteria_id'],
            'req_doc_id'  => null,
            'label'       => $label,
            'expected'    => criterion_expected_text($c),
            'confidence'  => null,
        ];

        $cmp = criterion_compare($field, (string)$c['operator'], $actual, (string)$c['required_value']);
        if ($cmp === null) {
            $what = $field === 'age' ? 'Date of birth' : criterion_field_label($field);
            return $base + self::result('missing', '—', $what . ' was not provided on the form.');
        }
        $found = self::displayActual($field, $actual);
        if ($cmp === false) {
            return $base + self::result('not_met', $found, 'Does not meet the requirement (' . $base['expected'] . ').');
        }

        // The entry meets the criterion; now cross-check it with OCR text.
        $threshold = (float)config('validation.fuzzy_threshold', 0.8);
        if ($field === 'barangay') {
            if (!$corpus) {
                return $base + self::result('needs_correction', $found, 'Upload and scan your documents so your residency can be confirmed.');
            }
            foreach ($corpus as $doc) {
                if (self::fuzzyFind($doc['norm'], norm_text((string)$actual), $threshold)['found']) {
                    return $base + self::result('verified', $found . ' (found on ' . $doc['name'] . ')', 'Barangay on the form matches the uploaded document.');
                }
            }
            return $base + self::result('needs_correction', $found, 'Barangay ' . $actual . ' was not found on any uploaded document.');
        }

        if ($field === 'monthly_income') {
            $declared = (float)$actual;
            $tolerance = (float)config('validation.income_tolerance', 0.10);
            foreach ($corpus as $doc) {
                foreach (self::extractIncomeAmounts($doc['raw']) as $amount) {
                    $diff = abs($amount - $declared) / max($declared, 1.0);
                    $docMeets = criterion_compare($field, (string)$c['operator'], $amount, (string)$c['required_value']);
                    if ($diff > $tolerance || $docMeets === false) {
                        return $base + self::result(
                            'mismatch',
                            money($amount) . ' on ' . $doc['name'] . ' vs ' . money($declared) . ' entered',
                            'Declared income differs from the amount found on the document.'
                        );
                    }
                    return $base + self::result('verified', money($declared) . ' (matches ' . $doc['name'] . ')', 'Declared income agrees with the document.');
                }
            }
            return $base + self::result('verified', money($declared) . ' entered', 'Meets the requirement. No income amount was stated on the documents.');
        }

        if ($field === 'age') {
            $declaredDob = (string)($app['birthdate'] ?? '');
            foreach ($corpus as $doc) {
                $dates = self::extractBirthdates($doc['raw']);
                if (!$dates) {
                    continue;
                }
                if (in_array($declaredDob, $dates, true)) {
                    return $base + self::result('verified', $actual . ' years old (birthdate matches ' . $doc['name'] . ')', 'Date of birth agrees with the document.');
                }
                return $base + self::result(
                    'mismatch',
                    'Form: ' . fmt_date($declaredDob) . ', ' . $doc['name'] . ': ' . fmt_date($dates[0]),
                    'Date of birth on the form differs from the document.'
                );
            }
            return $base + self::result('verified', $actual . ' years old', 'Computed from the date of birth on the form.');
        }

        return $base + self::result('verified', $found, 'Meets the requirement based on the application form.');
    }

    /* ----------------------------------------------------- residency */

    /**
     * Declared address vs the organization's service coverage. In 'document'
     * mode the residency-proof document's OCR text must show the same
     * barangay and municipality. This only flags problems: residency is
     * VERIFIED later by the Secretary, never by OCR alone.
     */
    public static function checkResidency(array $app, string $mode, array $reqDocs, array $docsByReq): array
    {
        $base = [
            'check_type' => 'residency', 'criteria_id' => null, 'req_doc_id' => null,
            'label' => 'Residency within service coverage',
            'expected' => str_limit(coverage_text(), 150),
            'confidence' => null,
        ];
        if (!org_configured()) {
            return $base + self::result('needs_correction', '—', 'The barangay has not set its service coverage yet. Please contact the barangay office.');
        }
        $declared = implode(', ', array_filter([$app['barangay'] ?? '', $app['municipality'] ?? '', $app['province'] ?? '']));
        $in = address_in_coverage($app['barangay'] ?? null, $app['municipality'] ?? null, $app['province'] ?? null);
        if ($in === null) {
            return $base + self::result('missing', $declared ?: '—', 'Barangay, municipality and province are required.');
        }
        if ($in === false) {
            return $base + self::result('not_met', $declared, 'Outside the service coverage (' . coverage_text() . ').');
        }
        if ($mode === 'coverage') {
            return $base + self::result('verified', $declared . ' (within coverage)', 'Declared address only. The Secretary verifies residency.');
        }

        $proofs = array_values(array_filter($reqDocs, fn($d) => (int)($d['is_residency_proof'] ?? 0) === 1)) ?: $reqDocs;
        $threshold = (float)config('validation.fuzzy_threshold', 0.8);
        $scanned = false;
        foreach ($proofs as $rd) {
            $doc = $docsByReq[(int)$rd['req_doc_id']] ?? null;
            if (!$doc || $doc['ocr_status'] !== 'completed') {
                continue;
            }
            $scanned = true;
            $norm = norm_text((string)$doc['ocr_text']);
            $brgyOk = self::fuzzyFind($norm, place_norm($app['barangay']), $threshold)['found'];
            $munOk = self::fuzzyFind($norm, place_norm($app['municipality']), $threshold)['found'];
            if ($brgyOk && $munOk) {
                $base['req_doc_id'] = (int)$rd['req_doc_id'];
                return $base + self::result('verified', $declared . ' (seen on ' . $rd['document_name'] . ')', 'Address matches the residency document. Final residency verification is done by the Secretary.');
            }
        }
        $names = implode(' or ', array_map(fn($d) => $d['document_name'], $proofs));
        if (!$scanned) {
            return $base + self::result('missing', $declared, 'Upload and scan your ' . $names . ' to support your residency.');
        }
        return $base + self::result('mismatch', $declared, 'The address on your ' . $names . ' does not match the declared barangay and municipality.');
    }

    /* ----------------------------------------------------- documents */

    public static function checkDocument(array $app, array $rd, ?array $doc, ?string $onDate = null): array
    {
        $name = (string)$rd['document_name'];
        $base = [
            'check_type'  => 'document',
            'criteria_id' => null,
            'req_doc_id'  => (int)$rd['req_doc_id'],
            'label'       => $name,
            'expected'    => 'Readable ' . $name,
        ];
        if (!$doc) {
            return $base + ['confidence' => null] + self::result('missing', '—', 'No file uploaded for this requirement.');
        }
        $file = (string)$doc['original_name'];
        $conf = $doc['ocr_confidence'] !== null ? (float)$doc['ocr_confidence'] : null;
        $base['confidence'] = $conf;

        if ($doc['ocr_status'] === 'pending') {
            return $base + self::result('needs_correction', $file, 'The file was uploaded but not scanned yet. Open the upload step to scan it.');
        }
        if ($doc['ocr_status'] === 'failed') {
            $why = trim((string)$doc['ocr_error']) !== '' ? (string)$doc['ocr_error'] : 'Text could not be extracted.';
            return $base + self::result('unreadable', $file . ', text not extracted', str_limit($why . ' Upload a clearer photo or scan.', 255));
        }

        $text = (string)$doc['ocr_text'];
        $norm = norm_text($text);
        $chars = strlen(str_replace(' ', '', $norm));
        $minChars = (int)config('validation.min_characters', 20);
        $minConf = (float)config('validation.min_confidence', 80);

        if ($chars < $minChars) {
            return $base + self::result('unreadable', $file . ', too little text', "Only {$chars} readable characters were found. Upload a clearer, complete photo of the document.");
        }
        if ($conf === null || $conf < $minConf) {
            return $base + self::result('unreadable', $file . ', text unclear', 'Recognition confidence is ' . pct($conf ?? 0) . ' (needs at least ' . pct($minConf) . '). Upload a sharper, well-lit photo.');
        }

        $threshold = (float)config('validation.fuzzy_threshold', 0.8);

        // Wrong document: the file looks like a different document than the one required
        // (e.g. a COR uploaded where a National ID is required).
        $wrong = wrong_document_check($name, $norm);
        if ($wrong['wrong']) {
            return $base + self::result('needs_correction', $file . ', looks like ' . $wrong['looks_like'], (string)$wrong['message']);
        }
        $keywords = array_values(array_filter(array_map('trim', explode(',', (string)($rd['keywords'] ?? ''))), fn($k) => $k !== ''));
        if ($keywords) {
            $hit = null;
            foreach ($keywords as $kw) {
                if (self::fuzzyFind($norm, norm_text($kw), $threshold)['found']) {
                    $hit = $kw;
                    break;
                }
            }
            if ($hit === null) {
                return $base + self::result(
                    'needs_correction',
                    $file . ', document type not recognized',
                    str_limit('This does not look like a ' . $name . '. Expected text such as "' . implode('", "', array_slice($keywords, 0, 3)) . '" was not found.', 255)
                );
            }
        }

        // Name check: first, middle and last name compared in their roles after
        // normalization (case, commas, periods, spaces, surname-first order).
        // A possible match still passes, so the Secretary can confirm it during
        // human verification; only a clear mismatch needs correction.
        $base['name'] = null;
        $nm = null;
        $shown = '';
        if ((int)($rd['check_name'] ?? 1) === 1) {
            $nm = NameMatcher::match((string)($app['first_name'] ?? ''), (string)($app['middle_name'] ?? ''), (string)($app['last_name'] ?? ''), $text);
            $base['name'] = $nm;
            $shown = $nm['found'] !== null ? ' Document shows: "' . str_limit($nm['found'], 70) . '".' : '';
        }

        // Document details set by the Secretary (school year, semester, issue date,
        // expiry, required text). Same rules as the name: unreadable details pass and
        // are flagged for the Secretary; details that are clearly wrong need correction.
        $details = DocumentDetails::check(DocumentDetails::rules($rd['detail_checks'] ?? null), $text, $onDate);
        $base['details'] = $details ?: null;
        $detailStatus = DocumentDetails::overall($details);

        if (($nm['status'] ?? '') === 'mismatch' || $detailStatus === 'mismatch') {
            $what = [];
            $why = [];
            if (($nm['status'] ?? '') === 'mismatch') {
                $what[] = 'name: mismatch';
                $why[] = 'Name mismatch: ' . NameMatcher::reasonText($nm) . ' (applicant: ' . $nm['registered'] . ').' . $shown;
            }
            if ($detailStatus === 'mismatch') {
                foreach ($details as $d) {
                    if ($d['status'] === 'mismatch') {
                        $what[] = mb_strtolower($d['label']) . ': mismatch';
                    }
                }
                $why[] = 'Wrong details: ' . DocumentDetails::reasonText($details, 'mismatch') . '.';
            }
            return $base + self::result('mismatch', $file . ', ' . implode(', ', $what), implode(' ', $why));
        }
        $confirmDetails = $detailStatus === 'possible' ? DETAILS_CONFIRM_PREFIX . ': ' . DocumentDetails::reasonText($details, 'possible') . '.' : '';
        if (($nm['status'] ?? '') === 'possible') {
            return $base + self::result(
                'verified',
                $file . ', name: possible match' . ($confirmDetails ? ', details: to confirm' : ''),
                NAME_POSSIBLE_PREFIX . ': ' . NameMatcher::reasonText($nm) . '.' . $shown . ($confirmDetails ? ' ' . $confirmDetails : '') . ' The Secretary confirms it against the original.'
            );
        }
        if ($confirmDetails) {
            return $base + self::result('verified', $file . ', details: to confirm', $confirmDetails . ' The Secretary confirms it against the original.');
        }

        $nameNote = $nm !== null ? ', name matched' . ($nm['found'] !== null ? ' ("' . str_limit($nm['found'], 60) . '")' : '') : '';
        $detailNote = $details ? ', details matched (' . implode(', ', array_map(fn($d) => (string)$d['found'], $details)) . ')' : '';
        return $base + self::result(
            'verified',
            $file . ', text readable' . ($nm !== null ? ', name: match' : '') . ($details ? ', details: match' : ''),
            'Readable' . ($keywords ? ', document type recognized' : '') . $nameNote . $detailNote . '.'
        );
    }

    /* -------------------------------------------------------- utils */

    private static function result(string $status, string $found, string $remarks): array
    {
        return [
            'found'   => str_limit($found, 255),
            'status'  => $status,
            'passed'  => $status === 'verified',
            'remarks' => str_limit($remarks, 255),
        ];
    }

    private static function displayActual(string $field, mixed $actual): string
    {
        return match ($field) {
            'age'            => $actual . ' years old',
            'monthly_income' => money($actual),
            'household_size' => $actual . ' members',
            default          => (string)$actual,
        };
    }

    public static function similarity(string $a, string $b): float
    {
        if ($a === $b) {
            return 1.0;
        }
        $max = max(strlen($a), strlen($b));
        if ($max === 0) {
            return 1.0;
        }
        if ($max > 255) {
            similar_text($a, $b, $percent);
            return $percent / 100;
        }
        return 1 - levenshtein($a, $b) / $max;
    }

    /**
     * Find $needle (normalized) inside $hay (normalized) tolerating small OCR
     * errors, e.g. "MOLOBOLO" vs "MOL0BOLO" or "DELA CRUZ" vs "DELACRUZ".
     * @return array{found: bool, score: float}
     */
    public static function fuzzyFind(string $hay, string $needle, float $threshold = 0.8): array
    {
        if ($needle === '' || $hay === '') {
            return ['found' => false, 'score' => 0.0];
        }
        if (str_contains(' ' . $hay . ' ', ' ' . $needle . ' ')) {
            return ['found' => true, 'score' => 1.0];
        }
        $joined = str_replace(' ', '', $needle);
        if (strlen($joined) <= 3) {
            return ['found' => false, 'score' => 0.0]; // short words must match exactly
        }
        $ht = explode(' ', $hay);
        $k = count(explode(' ', $needle));
        $best = 0.0;
        $n = count($ht);
        foreach ([$k, $k + 1, $k - 1] as $size) {
            if ($size < 1 || $size > $n) {
                continue;
            }
            for ($i = 0; $i <= $n - $size; $i++) {
                $window = implode(' ', array_slice($ht, $i, $size));
                $s = max(
                    self::similarity($window, $needle),
                    self::similarity(str_replace(' ', '', $window), $joined)
                );
                if ($s > $best) {
                    $best = $s;
                    if ($best >= 0.999) {
                        break 2;
                    }
                }
            }
        }
        return ['found' => $best >= $threshold, 'score' => $best];
    }

    /** Income-like amounts that follow the words income/earning/salary. */
    public static function extractIncomeAmounts(string $text): array
    {
        $t = mb_strtoupper($text);
        $amounts = [];
        if (preg_match_all('/(?:INCOME|EARNINGS?|SALARY)\D{0,60}?(\d{1,3}(?:[,. ]\d{3})+(?:\.\d{1,2})?|\d{3,7}(?:\.\d{1,2})?)/u', $t, $m)) {
            foreach ($m[1] as $raw) {
                $raw = trim($raw);
                if (preg_match('/^\d{1,3}(\.\d{3})+$/', $raw)) {
                    $raw = str_replace('.', '', $raw);          // 8.000 -> 8000
                }
                $num = (float)str_replace([',', ' '], '', $raw);
                if ($num >= 100 && $num <= 10000000) {
                    $amounts[] = $num;
                }
            }
        }
        return $amounts;
    }

    /** Dates that follow birth-related labels, normalized to Y-m-d. */
    public static function extractBirthdates(string $text): array
    {
        $t = mb_strtoupper($text);
        $months = ['JAN' => 1, 'FEB' => 2, 'MAR' => 3, 'APR' => 4, 'MAY' => 5, 'JUN' => 6, 'JUL' => 7, 'AUG' => 8, 'SEP' => 9, 'OCT' => 10, 'NOV' => 11, 'DEC' => 12];
        $out = [];
        // The date may sit on the same line or on the next OCR line ("Date of Birth" / "1992-05-14")
        if (!preg_match_all('/(?:BIRTH|DOB|BORN)[\s\S]{0,40}/u', $t, $segments)) {
            return [];
        }
        foreach ($segments[0] as $seg) {
            $y = $mo = $d = null;
            if (preg_match('/(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})/', $seg, $m)) {
                [$y, $mo, $d] = [(int)$m[1], (int)$m[2], (int)$m[3]];
            } elseif (preg_match('/(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})/', $seg, $m)) {
                [$mo, $d, $y] = [(int)$m[1], (int)$m[2], (int)$m[3]];
            } elseif (preg_match('/(JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)[A-Z]*\.?\s+(\d{1,2}),?\s+(\d{4})/', $seg, $m)) {
                [$mo, $d, $y] = [$months[$m[1]], (int)$m[2], (int)$m[3]];
            } elseif (preg_match('/(\d{1,2})\s+(JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)[A-Z]*\.?,?\s+(\d{4})/', $seg, $m)) {
                [$d, $mo, $y] = [(int)$m[1], $months[$m[2]], (int)$m[3]];
            }
            if ($y && $mo && $d && checkdate($mo, $d, $y)) {
                $out[] = sprintf('%04d-%02d-%02d', $y, $mo, $d);
            }
        }
        return array_values(array_unique($out));
    }
}
