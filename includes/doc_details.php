<?php
/**
 * Document details: what a required document must show besides the
 * applicant's name. The Secretary sets them per document when encoding a
 * program, and they are read from the OCR text like the name.
 *
 *   school_year    "SY 2025-2026", "S.Y. 2025-26", "School Year 2025–2026", "A.Y. 2025-2026"
 *   semester       "2nd Semester", "Second Sem.", "1st Term", "Summer", "Unang Semestre"
 *   issued_within  "Issued this 15th day of November, 2026", "Date Issued: 11/15/2026",
 *                  "Given under my hand this ..." no older than N days
 *   not_expired    "Valid Until 2028/05/25", "Expiration Date: ..." not yet passed
 *   text           any of the listed words or phrases appears (e.g. "BSIT, BS Information Technology")
 *
 * Results follow the name check:
 *   match     found and as required
 *   possible  not readable on the document: the check passes and is flagged,
 *             and the Secretary confirms it against the original
 *   mismatch  found but different (old school year, other semester, issued too
 *             long ago, expired) or the required text is missing: needs correction
 *
 * OCR only assists. The Secretary's review of the original stays the deciding step.
 */
declare(strict_types=1);

/** Remarks of a passed document check whose details need the Secretary's confirmation start with this. */
const DETAILS_CONFIRM_PREFIX = 'Details to confirm';

final class DocumentDetails
{
    /** type => [label in the program form, hint for the expected value] */
    public const TYPES = [
        'school_year'   => ['School year', 'e.g. 2025-2026'],
        'semester'      => ['Semester', '1st Semester, 2nd Semester or Summer'],
        'issued_within' => ['Issued within (days)', 'e.g. 180 = 6 months'],
        'not_expired'   => ['Not expired', 'Valid-until date has not passed'],
        'text'          => ['Must show text', 'e.g. BSIT, BS Information Technology'],
    ];

    public const MAX_PER_DOCUMENT = 6;

    private const MONTHS = [
        'JAN' => 1, 'FEB' => 2, 'MAR' => 3, 'APR' => 4, 'MAY' => 5, 'JUN' => 6, 'JUL' => 7, 'AUG' => 8, 'SEP' => 9, 'OCT' => 10, 'NOV' => 11, 'DEC' => 12,
        // Filipino
        'ENE' => 1, 'PEB' => 2, 'ABR' => 4, 'HUN' => 6, 'HUL' => 7, 'AGO' => 8, 'SET' => 9, 'OKT' => 10, 'NOB' => 11, 'DIS' => 12,
    ];
    private const MONTH_RE = '(JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC|ENE|PEB|ABR|HUN|HUL|AGO|SET|OKT|NOB|DIS)[A-Z]*\.?';

    /** Words that introduce the date a document was issued. */
    private const ISSUE_CUE = '/\b(DATE\s*ISSUED|DATE\s*OF\s*ISSUE|ISSUED|GIVEN\s*(?:THIS|ON|UNDER|AT)|DONE\s*(?:THIS|ON|AT)|IBINIGAY|PINETSAHAN)\b/u';
    /** Words that introduce an expiry date. */
    private const EXPIRY_CUE = '/\b(VALID\s*(?:UNTIL|THRU|THROUGH|TILL|UP\s*TO)|EXPIR(?:Y|ES|ATION|ED)(?:\s*DATE)?|VALIDITY|EXP\.?\s*DATE)\b/u';
    /** Dates near these words are not issue dates. */
    private const OTHER_DATE_CUE = '/\b(BIRTH|DOB|BORN|KAPANGANAKAN|VALID|EXPIR|CLASSES\s*START|ENROLLED\s*SINCE|SINCE)/u';

    /** Letters OCR reads instead of digits inside a year ("2O25"). */
    private const YEAR_FIX = ['O' => '0', 'I' => '1', 'L' => '1', 'Z' => '2', 'S' => '5', 'B' => '8'];

    /* ------------------------------------------------------------- rules */

    /**
     * Rules stored on a required document (JSON in required_documents.detail_checks).
     * @return list<array{type: string, value: string, label: string}>
     */
    public static function rules(mixed $json): array
    {
        if (!is_string($json) || trim($json) === '') {
            return [];
        }
        $list = json_decode($json, true);
        if (!is_array($list)) {
            return [];
        }
        $out = [];
        foreach ($list as $r) {
            if (is_array($r) && isset(self::TYPES[(string)($r['type'] ?? '')])) {
                $out[] = ['type' => (string)$r['type'], 'value' => (string)($r['value'] ?? ''), 'label' => (string)($r['label'] ?? '')];
            }
        }
        return $out;
    }

    /**
     * Clean the rows entered in the program form.
     * @return array{0: list<array{type: string, value: string, label: string}>, 1: ?string} rules, error
     */
    public static function fromForm(array $rows): array
    {
        $out = [];
        $seen = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $type = (string)($row['type'] ?? '');
            $value = trim(str_limit((string)($row['value'] ?? ''), 150));
            $label = trim(str_limit((string)($row['label'] ?? ''), 60));
            if ($type === '' && $value === '') {
                continue;
            }
            if (!isset(self::TYPES[$type])) {
                return [$out, 'Choose what to check.'];
            }
            if ($type === 'school_year') {
                $value = self::parseSchoolYear($value) ?? '';
                if ($value === '') {
                    return [$out, 'Enter the school year like 2025-2026.'];
                }
            } elseif ($type === 'semester') {
                $value = self::parseSemester($value) ?? '';
                if ($value === '') {
                    return [$out, 'Enter the semester as 1st Semester, 2nd Semester or Summer.'];
                }
            } elseif ($type === 'issued_within') {
                if (!ctype_digit($value) || (int)$value < 1 || (int)$value > 3650) {
                    return [$out, 'Enter how many days old the document may be (1 to 3650), e.g. 180 for 6 months.'];
                }
                $value = (string)(int)$value;
            } elseif ($type === 'not_expired') {
                $value = '';
            } elseif ($value === '') {
                return [$out, 'Enter the text the document must show.'];
            }
            $key = $type === 'text' ? 'text:' . mb_strtolower($value) : $type;
            if (isset($seen[$key])) {
                return [$out, self::TYPES[$type][0] . ' is listed twice.'];
            }
            $seen[$key] = true;
            $out[] = ['type' => $type, 'value' => $value, 'label' => $type === 'text' ? $label : ''];
        }
        if (count($out) > self::MAX_PER_DOCUMENT) {
            return [$out, 'Add up to ' . self::MAX_PER_DOCUMENT . ' details per document.'];
        }
        return [$out, null];
    }

    /** The requirement in words, e.g. "SY 2025-2026", "2nd Semester", "Issued within the last 180 days". */
    public static function describe(array $r): string
    {
        return match ($r['type']) {
            'school_year'   => 'SY ' . $r['value'],
            'semester'      => self::semesterLabel($r['value']),
            'issued_within' => 'Issued within the last ' . self::daysText((int)$r['value']),
            'not_expired'   => 'Not expired',
            'text'          => ($r['label'] !== '' ? $r['label'] . ': ' : 'Shows ') . '"' . $r['value'] . '"',
            default         => '',
        };
    }

    /* ------------------------------------------------------------- check */

    /**
     * Check every rule against the OCR text.
     * @return list<array{type: string, label: string, expected: string, found: ?string, line: ?string, status: string, reason: string}>
     */
    public static function check(array $rules, string $ocrText, ?string $onDate = null): array
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $ocrText) ?: []), fn($l) => $l !== ''));
        $today = new DateTimeImmutable($onDate ?? 'today');
        $out = [];
        foreach ($rules as $r) {
            $out[] = match ($r['type']) {
                'school_year'   => self::checkSchoolYear($r, $lines),
                'semester'      => self::checkSemester($r, $lines),
                'issued_within' => self::checkIssued($r, $lines, $today),
                'not_expired'   => self::checkExpiry($r, $lines, $today),
                default         => self::checkText($r, $lines),
            };
        }
        return $out;
    }

    /** match | possible | mismatch for a list of results (no results: match). */
    public static function overall(array $results): string
    {
        $s = array_column($results, 'status');
        return in_array('mismatch', $s, true) ? 'mismatch' : (in_array('possible', $s, true) ? 'possible' : 'match');
    }

    /** "School year: the document shows SY 2024-2025, not SY 2025-2026; ..." for results with this status. */
    public static function reasonText(array $results, string $status): string
    {
        $parts = [];
        foreach ($results as $d) {
            if ($d['status'] === $status) {
                $parts[] = $d['label'] . ': ' . $d['reason'];
            }
        }
        return implode('; ', $parts);
    }

    /* ------------------------------------------------------ school year */

    private static function checkSchoolYear(array $r, array $lines): array
    {
        $found = [];
        foreach ($lines as $line) {
            foreach (self::schoolYearsIn($line) as $sy) {
                $found[$sy] ??= $line;
            }
        }
        $want = $r['value'];
        $res = self::result($r, 'School year', 'SY ' . $want);
        if (isset($found[$want])) {
            return ['found' => 'SY ' . $want, 'line' => $found[$want], 'status' => 'match', 'reason' => 'SY ' . $want] + $res;
        }
        if ($found) {
            $shown = array_key_first($found);
            return ['found' => 'SY ' . $shown, 'line' => $found[$shown], 'status' => 'mismatch',
                'reason' => 'the document is for SY ' . implode(', SY ', array_keys($found)) . ', not SY ' . $want] + $res;
        }
        return ['status' => 'possible', 'reason' => 'the school year could not be read (needs SY ' . $want . ')'] + $res;
    }

    /** School years on one line, as "2025-2026". A range must be two consecutive years. */
    public static function schoolYearsIn(string $line): array
    {
        $t = mb_strtoupper($line);
        $y = '([12][0-9OILZSB]{3})';
        $sep = '\s*[-–—\/]\s*';
        $out = [];
        // Labelled: SY / S.Y. / School Year / A.Y. / Academic Year
        if (preg_match_all('/(?:\bS\s*\.?\s*Y\b\.?|SCHOOL\s*YEAR|\bA\s*\.?\s*Y\b\.?|ACADEMIC\s*YEAR|TAONG\s*PANURUAN)\s*[:.\-]?\s*' . $y . $sep . '([0-9OILZSB]{2,4})/u', $t, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                if ($sy = self::yearRange($x[1], $x[2])) {
                    $out[] = $sy;
                }
            }
        }
        // Unlabelled 2025-2026 (two consecutive four-digit years are almost always a school year)
        if (preg_match_all('/(?<![0-9])(20[0-9OILZSB]{2})' . $sep . '(20[0-9OILZSB]{2})(?![0-9])/u', $t, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                if ($sy = self::yearRange($x[1], $x[2])) {
                    $out[] = $sy;
                }
            }
        }
        return array_values(array_unique($out));
    }

    private static function yearRange(string $a, string $b): ?string
    {
        $a = strtr($a, self::YEAR_FIX);
        $b = strtr($b, self::YEAR_FIX);
        if (!ctype_digit($a) || !ctype_digit($b)) {
            return null;
        }
        if (strlen($b) === 2) {
            $b = substr($a, 0, 2) . $b;
        }
        $y1 = (int)$a;
        $y2 = (int)$b;
        return strlen($b) === 4 && $y2 === $y1 + 1 && $y1 >= 1990 && $y1 <= 2100 ? $y1 . '-' . $y2 : null;
    }

    /** "2025-2026", "SY 2025–26", "2025 - 2026" -> "2025-2026" (form input). */
    public static function parseSchoolYear(string $v): ?string
    {
        if (preg_match('/(\d{4})\s*[-–—\/ ]\s*(\d{2,4})/u', $v, $m)) {
            return self::yearRange($m[1], $m[2]);
        }
        return null;
    }

    /* --------------------------------------------------------- semester */

    private static function checkSemester(array $r, array $lines): array
    {
        $found = [];
        foreach ($lines as $line) {
            foreach (self::semestersIn($line) as $s) {
                $found[$s] ??= $line;
            }
        }
        $want = $r['value'];
        $res = self::result($r, 'Semester', self::semesterLabel($want));
        if (isset($found[$want])) {
            return ['found' => self::semesterLabel($want), 'line' => $found[$want], 'status' => 'match', 'reason' => self::semesterLabel($want)] + $res;
        }
        if ($found) {
            $shown = array_key_first($found);
            return ['found' => self::semesterLabel((string)$shown), 'line' => $found[$shown], 'status' => 'mismatch',
                'reason' => 'the document shows ' . implode(', ', array_map(fn($s) => self::semesterLabel((string)$s), array_keys($found))) . ', not ' . self::semesterLabel($want)] + $res;
        }
        return ['status' => 'possible', 'reason' => 'the semester could not be read (needs ' . self::semesterLabel($want) . ')'] + $res;
    }

    /** Semesters on one line: "1", "2", "3" (third term) or "summer". */
    public static function semestersIn(string $line): array
    {
        $t = preg_replace('/\s+/', ' ', mb_strtoupper($line)) ?? '';
        $out = [];
        $num = fn(string $w) => match (true) {
            in_array($w, ['FIRST', 'UNANG', '1', 'I'], true), (bool)preg_match('/^[1IL]ST$/', $w) => '1',
            in_array($w, ['SECOND', 'IKALAWANG', '2', 'II'], true), (bool)preg_match('/^[2Z]ND$/', $w) => '2',
            in_array($w, ['THIRD', 'IKATLONG', '3', 'III'], true), $w === '3RD' => '3',
            default => null,
        };
        // 2nd Semester, Second Sem., 1st Term, Unang Semestre
        if (preg_match_all('/\b([1IL]ST|FIRST|[2Z]ND|SECOND|3RD|THIRD|UNANG|IKALAWANG|IKATLONG)\s?(?:SEMESTER|SEMESTRE|SEM\b\.?|TERM|TRIMESTER)/u', $t, $m)) {
            foreach ($m[1] as $w) {
                $out[] = $num($w);
            }
        }
        // Semester: 2 / Semester II / Sem: 1st
        if (preg_match_all('/\b(?:SEMESTER|SEM\.?)\s?[:.\-]?\s?(1ST|2ND|FIRST|SECOND|III|II|I|1|2|3)\b/u', $t, $m)) {
            foreach ($m[1] as $w) {
                $out[] = $num($w);
            }
        }
        if (preg_match('/\b(SUMMER|MID\s?-?\s?YEAR)\b/u', $t)) {
            $out[] = 'summer';
        }
        return array_values(array_unique(array_filter($out, fn($x) => $x !== null)));
    }

    /** "2nd Semester", "second", "2", "Summer" -> "2" / "summer" (form input). */
    public static function parseSemester(string $v): ?string
    {
        $t = trim(mb_strtoupper($v));
        if (preg_match('/^(1|1ST|FIRST|I)$/', $t)) {
            return '1';
        }
        if (preg_match('/^(2|2ND|SECOND|II)$/', $t)) {
            return '2';
        }
        $s = self::semestersIn($t);
        return in_array($s[0] ?? null, ['1', '2', 'summer'], true) ? $s[0] : null;
    }

    public static function semesterLabel(string $s): string
    {
        return ['1' => '1st Semester', '2' => '2nd Semester', '3' => '3rd Term', 'summer' => 'Summer'][$s] ?? $s;
    }

    /* ------------------------------------------------------------ dates */

    private static function checkIssued(array $r, array $lines, DateTimeImmutable $today): array
    {
        $days = (int)$r['value'];
        $res = self::result($r, 'Date issued', 'within the last ' . self::daysText($days));
        $hit = self::cuedDate($lines, self::ISSUE_CUE);
        if ($hit) {
            [$date, $line] = $hit;
            $age = (int)$today->diff($date)->format('%r%a') * -1;
            $shown = $date->format('M j, Y');
            if ($age < -1) {
                return ['found' => $shown, 'line' => $line, 'status' => 'possible', 'reason' => 'the issue date ' . $shown . ' is after today; check it on the original'] + $res;
            }
            if ($age <= $days) {
                return ['found' => $shown, 'line' => $line, 'status' => 'match', 'reason' => 'issued ' . $shown . ' (' . self::ago($age) . ')'] + $res;
            }
            return ['found' => $shown, 'line' => $line, 'status' => 'mismatch',
                'reason' => 'issued ' . $shown . ', ' . $age . ' days ago; it must be issued within the last ' . self::daysText($days)] + $res;
        }
        // No "Issued ..." label: the latest other date on the document (not a birth or expiry date)
        $latest = null;
        foreach ($lines as $line) {
            if (preg_match(self::OTHER_DATE_CUE, mb_strtoupper($line))) {
                continue;
            }
            foreach (self::datesIn($line) as $d) {
                if ($d <= $today->modify('+1 day') && ($latest === null || $d > $latest[0])) {
                    $latest = [$d, $line];
                }
            }
        }
        if ($latest && (int)$latest[0]->diff($today)->format('%a') <= $days) {
            $shown = $latest[0]->format('M j, Y');
            return ['found' => $shown, 'line' => $latest[1], 'status' => 'match', 'reason' => 'dated ' . $shown . ' (' . self::ago((int)$latest[0]->diff($today)->format('%a')) . ')'] + $res;
        }
        return ['found' => $latest ? $latest[0]->format('M j, Y') : null, 'line' => $latest[1] ?? null, 'status' => 'possible',
            'reason' => 'the issue date could not be read' . ($latest ? ' (latest date on the document: ' . $latest[0]->format('M j, Y') . ')' : '')] + $res;
    }

    private static function checkExpiry(array $r, array $lines, DateTimeImmutable $today): array
    {
        $res = self::result($r, 'Validity', 'not expired');
        $hit = self::cuedDate($lines, self::EXPIRY_CUE);
        if (!$hit) {
            return ['status' => 'possible', 'reason' => 'the expiry date could not be read'] + $res;
        }
        [$date, $line] = $hit;
        $shown = $date->format('M j, Y');
        return $date >= $today
            ? ['found' => 'valid until ' . $shown, 'line' => $line, 'status' => 'match', 'reason' => 'valid until ' . $shown] + $res
            : ['found' => 'expired ' . $shown, 'line' => $line, 'status' => 'mismatch', 'reason' => 'the document expired on ' . $shown] + $res;
    }

    /**
     * First date after a cue word, on the same line or the next one.
     * @return ?array{0: DateTimeImmutable, 1: string}
     */
    private static function cuedDate(array $lines, string $cue): ?array
    {
        foreach ($lines as $i => $line) {
            $t = mb_strtoupper($line);
            if (!preg_match($cue, $t, $m, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            $after = substr($t, $m[0][1] + strlen($m[0][0]));
            if ($d = self::datesIn($after)[0] ?? null) {
                return [$d, $line];
            }
            $next = $lines[$i + 1] ?? '';
            if ($next !== '' && ($d = self::datesIn($next)[0] ?? null)) {
                return [$d, $line . ' / ' . $next];
            }
        }
        return null;
    }

    /**
     * Dates in a piece of text, in reading order.
     * 15th day of November, 2026 / ika-15 ng Nobyembre 2026 / November 15, 2026 / 15 Nov 2026 /
     * 2026-11-15 / 2026/11/15 / 11/15/2026 (month first, as on Philippine documents)
     * @return DateTimeImmutable[]
     */
    public static function datesIn(string $text): array
    {
        $t = mb_strtoupper($text);
        $mo = self::MONTH_RE;
        $patterns = [
            'dmy' => '/\b(\d{1,2})(?:ST|ND|RD|TH)?\s+(?:DAY\s+OF|ARAW\s+NG|NG)\s+' . $mo . ',?\s+(\d{4})\b/u',
            'mdy' => '/\b' . $mo . '\s+(\d{1,2})(?:ST|ND|RD|TH)?,?\s+(\d{4})\b/u',
            'dmy2' => '/\b(\d{1,2})(?:ST|ND|RD|TH)?\s+' . $mo . ',?\s+(\d{4})\b/u',
            'ymd' => '/\b(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})\b/u',
            'mdyn' => '/\b(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})\b/u',
        ];
        $found = [];
        foreach ($patterns as $kind => $re) {
            if (!preg_match_all($re, $t, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
                continue;
            }
            foreach ($all as $x) {
                [$y, $m, $d] = match ($kind) {
                    'dmy', 'dmy2' => [(int)$x[3][0], self::MONTHS[$x[2][0]] ?? 0, (int)$x[1][0]],
                    'mdy'         => [(int)$x[3][0], self::MONTHS[$x[1][0]] ?? 0, (int)$x[2][0]],
                    'ymd'         => [(int)$x[1][0], (int)$x[2][0], (int)$x[3][0]],
                    'mdyn'        => [(int)$x[3][0], (int)$x[1][0], (int)$x[2][0]],
                };
                if ($y >= 1950 && $y <= 2100 && checkdate($m, $d, $y)) {
                    $found[$x[0][1]] ??= new DateTimeImmutable(sprintf('%04d-%02d-%02d', $y, $m, $d));
                }
            }
        }
        ksort($found);
        return array_values($found);
    }

    /* ------------------------------------------------------------- text */

    private static function checkText(array $r, array $lines): array
    {
        $label = $r['label'] !== '' ? $r['label'] : 'Text';
        $alts = array_values(array_filter(array_map('trim', explode(',', $r['value'])), fn($x) => $x !== ''));
        $res = self::result($r, $label, '"' . implode('" or "', $alts) . '"');
        $threshold = (float)config('validation.fuzzy_threshold', 0.8);
        foreach ($alts as $alt) {
            $needle = norm_text($alt);
            foreach ($lines as $line) {
                if ($needle !== '' && Validator::fuzzyFind(norm_text($line), $needle, $threshold)['found']) {
                    return ['found' => $alt, 'line' => $line, 'status' => 'match', 'reason' => 'shows "' . $alt . '"'] + $res;
                }
            }
        }
        return ['status' => 'mismatch', 'reason' => '"' . implode('" or "', $alts) . '" was not found on the document'] + $res;
    }

    /* ---------------------------------------------------------- helpers */

    private static function result(array $r, string $label, string $expected): array
    {
        return ['type' => $r['type'], 'label' => $label, 'expected' => $expected, 'found' => null, 'line' => null];
    }

    private static function daysText(int $days): string
    {
        if ($days % 365 === 0) {
            return $days . ' days (' . ($days / 365) . ' year' . ($days === 365 ? '' : 's') . ')';
        }
        if ($days >= 60 && $days % 30 === 0) {
            return $days . ' days (about ' . ($days / 30) . ' months)';
        }
        return $days . ' day' . ($days === 1 ? '' : 's');
    }

    private static function ago(int $days): string
    {
        return $days <= 0 ? 'today' : ($days === 1 ? 'yesterday' : $days . ' days ago');
    }
}

/* ------------------------------------------------------------ app glue */

/** True once database/upgrade_v3.sql (or a fresh ayuda_check.sql) added required_documents.detail_checks. */
function detail_checks_available(): bool
{
    static $has = null;
    if ($has === null) {
        try {
            $has = q_one("SHOW COLUMNS FROM required_documents LIKE 'detail_checks'") !== null;
        } catch (PDOException $e) {
            $has = false;
        }
    }
    return $has;
}

/** Detail results for one uploaded document (null when the document has no detail rules or was not read). */
function document_detail_checks(array $reqDoc, ?array $doc, ?string $onDate = null): ?array
{
    $rules = DocumentDetails::rules($reqDoc['detail_checks'] ?? null);
    if (!$rules || !$doc || ($doc['ocr_status'] ?? '') !== 'completed') {
        return null;
    }
    return DocumentDetails::check($rules, (string)$doc['ocr_text'], $onDate);
}

/** Requirement lines for residents and staff, e.g. ["SY 2025-2026", "2nd Semester"]. */
function document_detail_requirements(array $reqDoc): array
{
    return array_map([DocumentDetails::class, 'describe'], DocumentDetails::rules($reqDoc['detail_checks'] ?? null));
}

/** Results as sent to the browser (scanner, pre-check). */
function details_public(?array $results): ?array
{
    if (!$results) {
        return null;
    }
    $labels = ['match' => 'Match', 'possible' => 'Secretary confirms', 'mismatch' => 'Mismatch'];
    return [
        'status' => DocumentDetails::overall($results),
        'label'  => $labels[DocumentDetails::overall($results)],
        'items'  => array_map(fn($d) => [
            'label' => $d['label'], 'expected' => $d['expected'], 'found' => $d['found'], 'line' => $d['line'],
            'status' => $d['status'], 'status_label' => $labels[$d['status']], 'reason' => $d['reason'],
        ], $results),
    ];
}

/** Badge for detail results: Details: Match / Secretary confirms / Mismatch. */
function details_badge(?array $results): string
{
    if (!$results) {
        return '';
    }
    $status = DocumentDetails::overall($results);
    [$label, $tone, $ic] = [
        'match' => ['Details: Match', 'success', 'check-circle'],
        'possible' => ['Details: Confirm', 'warning', 'alert-triangle'],
        'mismatch' => ['Details: Mismatch', 'danger', 'alert-circle'],
    ][$status];
    $tip = implode('; ', array_map(fn($d) => $d['label'] . ': ' . $d['reason'], $results));
    return '<span class="badge badge-' . $tone . '" data-tip="' . e($tip) . '">' . icon($ic, 13) . e($label) . '</span>';
}

/**
 * Address on a residency-proof document: does it show the declared barangay and
 * municipality? Same test as the residency check, per document, for display.
 * Null when the document is not the program's residency proof.
 */
function document_address_check(array $app, array $reqDoc, ?array $doc): ?array
{
    if ((int)($reqDoc['is_residency_proof'] ?? 0) !== 1 || ($app['residency_requirement'] ?? 'none') !== 'document'
        || !$doc || ($doc['ocr_status'] ?? '') !== 'completed' || trim((string)($app['barangay'] ?? '')) === '') {
        return null;
    }
    $brgy = place_norm($app['barangay'] ?? '');
    $mun = place_norm($app['municipality'] ?? '');
    $threshold = (float)config('validation.fuzzy_threshold', 0.8);
    $norm = norm_text((string)$doc['ocr_text']);
    $brgyOk = Validator::fuzzyFind($norm, $brgy, $threshold)['found'];
    $munOk = $mun === '' || Validator::fuzzyFind($norm, $mun, $threshold)['found'];
    $declared = implode(', ', array_filter([trim((string)$app['barangay']), trim((string)($app['municipality'] ?? ''))]));
    $res = ['type' => 'address', 'label' => 'Address', 'expected' => $declared, 'found' => null, 'line' => null];

    // The line that shows the barangay, and just the address part of it ("Brgy. Molobolo, Tuburan")
    foreach (preg_split('/\R/u', (string)$doc['ocr_text']) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || !Validator::fuzzyFind(norm_text($line), $brgy, $threshold)['found']) {
            continue;
        }
        $res['line'] = $line;
        $words = fn(string $s) => implode('[\s.\-]*', array_map(fn($w) => preg_quote($w, '/'), explode(' ', $s)));
        $re = '/(?:\b(?:brgy|bgy|barangay)\.?\s*)?' . $words($brgy) . ($mun !== '' ? '(?:[\s,]+(?:municipality of\s+)?' . $words($mun) . ')?' : '') . '/iu';
        $res['found'] = preg_match($re, $line, $m) ? trim($m[0], " ,") : str_limit($line, 48);
        break;
    }
    if ($brgyOk && $munOk) {
        return ['status' => 'match', 'reason' => 'shows ' . $declared] + $res;
    }
    $missing = $brgyOk ? 'the municipality (' . trim((string)$app['municipality']) . ')' : 'the barangay (' . trim((string)$app['barangay']) . ')';
    return ['status' => 'mismatch', 'reason' => $missing . ' you declared is not on this document'] + $res;
}

/**
 * One row per field read from a document, in the order Name, Address, details:
 * label, the value read, ok / warn / bad, an optional short note, and the OCR
 * line(s) used (for highlighting in the full text).
 * @return list<array{label: string, value: string, state: string, note: ?string, tip: string, lines: string[]}>
 */
function document_field_rows(?array $name, ?array $address, ?array $details): array
{
    $state = ['match' => 'ok', 'possible' => 'warn', 'mismatch' => 'bad'];
    $lines = fn(?string $s) => $s === null || $s === '' ? [] : array_map('trim', explode(' / ', $s));
    $rows = [];
    if ($name) {
        $value = $name['shown'] ?? null;
        if ($value === null && $name['found'] !== null && $name['status'] !== 'mismatch') {
            $value = trim((string)preg_replace('/^\s*(?:student\s+)?name\s*[:.]?\s*/i', '', $name['found']));
        }
        $rows[] = [
            'label' => 'Name',
            'value' => $value ?? 'Not found',
            'state' => $state[$name['status']],
            'note'  => $name['status'] === 'match' ? null : ($name['status'] === 'mismatch' ? 'Application: ' . $name['registered'] : ucfirst(implode('; ', $name['reasons']))),
            'tip'   => $name['reasons'] ? ucfirst(implode('; ', $name['reasons'])) : 'Matches the application (' . $name['registered'] . ')',
            'lines' => $name['status'] === 'mismatch' ? [] : $lines($name['found']),
        ];
    }
    foreach (array_merge($address ? [$address] : [], $details ?? []) as $d) {
        $unreadable = $d['status'] === 'possible' && $d['found'] === null;
        $rows[] = [
            'label' => $d['label'],
            'value' => $d['found'] ?? ($d['status'] === 'possible' ? 'Unreadable' : 'Not found'),
            'state' => $state[$d['status']],
            'note'  => $d['status'] === 'match' || $unreadable ? null : ($d['status'] === 'mismatch' ? 'Needs ' . $d['expected'] : ucfirst($d['reason'])),
            'tip'   => ucfirst($d['reason']) . ($d['status'] === 'match' ? '' : ' (needs ' . $d['expected'] . ')'),
            'lines' => $lines($d['line']),
        ];
    }
    return $rows;
}

/** The "Extracted text" summary: one tinted row per field with a check or warning icon. */
function render_document_fields(array $rows): string
{
    if (!$rows) {
        return '';
    }
    $icons = [
        'ok'   => '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><circle cx="12" cy="12" r="11" fill="currentColor"/><path d="m7 12.4 3.3 3.3L17 9" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>',
        'warn' => '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M10.27 3.5 1.9 18a2 2 0 0 0 1.73 3h16.74a2 2 0 0 0 1.73-3L13.73 3.5a2 2 0 0 0-3.46 0Z" fill="currentColor"/><path d="M12 9v4.6M12 17.2h.01" stroke="#fff" stroke-width="2.3" stroke-linecap="round"/></svg>',
        'bad'  => '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><circle cx="12" cy="12" r="11" fill="currentColor"/><path d="m8.5 8.5 7 7m0-7-7 7" stroke="#fff" stroke-width="2.4" stroke-linecap="round"/></svg>',
    ];
    $said = ['ok' => 'Matches', 'warn' => 'Needs checking', 'bad' => 'Does not match'];
    $html = '<div class="fields-box"><p class="fields-head">Extracted text</p><ul class="field-rows">';
    foreach ($rows as $r) {
        $html .= '<li class="field-row is-' . e($r['state']) . '" title="' . e($r['tip']) . '">'
            . '<span class="fr-label">' . e($r['label']) . '</span>'
            . '<span class="fr-value">' . e($r['value']) . ($r['note'] ? '<small class="fr-note">' . e($r['note']) . '</small>' : '') . '</span>'
            . '<span class="fr-icon" role="img" aria-label="' . e($said[$r['state']]) . '">' . $icons[$r['state']] . '</span></li>';
    }
    return $html . '</ul></div>';
}

/** All OCR lines used by the rows, for highlighting: [name lines, other lines]. */
function document_field_lines(array $rows): array
{
    $name = [];
    $other = [];
    foreach ($rows as $r) {
        foreach ($r['lines'] as $l) {
            if ($r['label'] === 'Name') {
                $name[] = $l;
            } else {
                $other[] = $l;
            }
        }
    }
    return [array_values(array_unique($name)), array_values(array_unique($other))];
}

/** School year in progress on a date: June onwards starts the next one (2026-11-30 -> 2026-2027). */
function current_school_year(?string $onDate = null): string
{
    $d = new DateTimeImmutable($onDate ?? 'today');
    $y = (int)$d->format('Y');
    return (int)$d->format('n') >= 6 ? $y . '-' . ($y + 1) : ($y - 1) . '-' . $y;
}

/**
 * One "detail to check" row in the program form. $i and $j may be the
 * placeholders __I__ / __J__ for the template the script copies.
 */
function render_detail_rule_row(int|string $i, int|string $j, array $r): string
{
    $type = isset(DocumentDetails::TYPES[$r['type'] ?? '']) ? $r['type'] : 'school_year';
    $name = 'docs[' . $i . '][details][' . $j . ']';
    $opts = '';
    foreach (DocumentDetails::TYPES as $k => [$label]) {
        $opts .= '<option value="' . e($k) . '"' . ($k === $type ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    $value = $type === 'semester' && in_array($r['value'] ?? '', ['1', '2', 'summer'], true) ? DocumentDetails::semesterLabel($r['value']) : (string)($r['value'] ?? '');
    return '<div class="detail-row" data-detail-row>'
        . '<select class="select" name="' . $name . '[type]" data-detail-type aria-label="What to check">' . $opts . '</select>'
        . '<input class="input" name="' . $name . '[value]" value="' . e($value) . '" data-detail-value placeholder="' . e(DocumentDetails::TYPES[$type][1]) . '" aria-label="Required value"'
        . ($type === 'semester' ? ' list="semesterOptions"' : '') . ($type === 'issued_within' ? ' inputmode="numeric"' : '') . ($type === 'not_expired' ? ' hidden' : '') . '>'
        . '<input class="input" name="' . $name . '[label]" value="' . e((string)($r['label'] ?? '')) . '" data-detail-label placeholder="Label, e.g. Course" aria-label="Label"' . ($type === 'text' ? '' : ' hidden') . '>'
        . '<button class="icon-btn" type="button" data-remove-detail aria-label="Remove detail">' . icon('x', 16) . '</button>'
        . '</div>';
}

/** The "details to check" area under one required document in the program form. */
function render_detail_rules(int|string $i, array $rules, ?string $error = null): string
{
    $rows = '';
    foreach (array_values($rules) as $j => $r) {
        $rows .= render_detail_rule_row($i, $j, $r);
    }
    return '<div class="doc-details' . ($error ? ' has-error' : '') . '" data-doc-details data-index="' . e((string)$i) . '">'
        . '<div data-detail-list>' . $rows . '</div>'
        . '<button class="link-btn" type="button" data-add-detail>' . icon('plus', 14) . 'Add detail to check</button>'
        . '<span class="tiny muted"> School year, semester, issue date, expiry or any text the document must show</span>'
        . ($error ? '<span class="field-error">' . e($error) . '</span>' : '')
        . '</div>';
}
