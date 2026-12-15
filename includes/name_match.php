<?php
/**
 * Name normalization and matching for OCR validation.
 *
 * Compares the applicant's name (first, middle and last name as entered) with
 * the names that appear in a document's OCR text, in the formats documents use:
 *
 *   JOHN CLARK ARNAIZ                    natural order
 *   ARNAIZ, JOHN CLARK                   surname first, with a comma (IDs, COR, lists)
 *   ARNAIZ JOHN CLARK                    surname first, without a comma
 *   Last Name / Given Names / Middle Name   labelled ID fields (same line or a few lines
 *                                        below; stray OCR lines from security print skipped)
 *   JOHN CLARK / T. ARNAIZ               one name split by the OCR into two lines
 *   ARNAIZ / JOHN CLARK / TAPIL          ID labels unreadable (possible match at most)
 *
 * Each part is compared in its role (given, middle, last). Words are never just
 * sorted and compared as a bag, so "CLARK JOHN ARNAIZ" is not read as a match.
 *
 * Results
 *   match     equivalent after normalization (case, commas, periods, spaces, order)
 *   possible  minor differences: middle initial, middle name not shown, an OCR
 *             spelling slip, an abbreviation (MA. = MARIA) or a suffix difference.
 *             These are flagged for the Barangay Secretary to confirm.
 *   mismatch  the names do not sufficiently correspond
 *
 * The original OCR text is never changed: only a normalized copy is compared,
 * and the original line is returned for display.
 */
declare(strict_types=1);

/** Remarks of a document check whose name needs the Secretary's confirmation start with this. */
const NAME_POSSIBLE_PREFIX = 'Possible name match';

final class NameMatcher
{
    private const SUFFIXES = ['JR', 'SR', 'II', 'III', 'IV'];

    /** Common abbreviations on Philippine documents (shown as possible matches, never exact). */
    private const ABBREV = ['MA' => 'MARIA', 'STA' => 'SANTA', 'STO' => 'SANTO'];

    /** Typical OCR confusions inside names (digit read instead of a letter). */
    private const OCR_FIX = ['0' => 'O', '1' => 'I', '2' => 'Z', '4' => 'A', '5' => 'S', '6' => 'G', '8' => 'B'];

    /**
     * Name field labels on IDs, tested in this order. OCR often drops the space
     * inside a small label ("LASTNAME", "MGAPANGALAN"), so the space is optional
     * and there are no word boundaries. The middle-name label is tested (and
     * removed) first because "GITNANG APELYIDO" contains "APELYIDO".
     */
    private const LABELS = [
        'middle' => '/GITNANG ?APELYIDO|MIDDLE ?NAME|MIDDLE ?INITIAL/',
        'last'   => '/APELYIDO|LAST ?NAME|SURNAME|FAMILY ?NAME/',
        'given'  => '/GIVEN ?NAMES?|FIRST ?NAME|MGA ?PANGALAN|PANGALAN/',
    ];

    /** Other ID fields: the value of a name field never continues past them. */
    private const OTHER_LABELS = '/DATE ?OF ?BIRTH|BIRTH ?DATE|\bBIRTH\b|PETSA NG|KAPANGANAKAN|\bSEX\b|KASARIAN|ADDRESS|TIRAHAN|NATIONALITY|\bID ?NO\b|BLOOD ?TYPE|CIVIL ?STATUS|MARITAL ?STATUS/';

    /**
     * How many lines after a label may hold its value. PaddleOCR often reads the
     * security print and hologram lines beside a label as short lines of their
     * own, so the value is not always the very next line.
     */
    private const VALUE_LOOKAHEAD = 4;

    /* ------------------------------------------------------------ normalization */

    /**
     * Uppercase, fold accents (Ñ -> N), drop apostrophes, turn periods, hyphens
     * and other symbols into spaces, keep commas as separate tokens, collapse spaces.
     */
    public static function normalize(string $s): string
    {
        static $fold = [
            'ñ' => 'n', 'Ñ' => 'N', 'á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ä' => 'A',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'É' => 'E', 'È' => 'E', 'í' => 'i', 'ì' => 'i', 'Í' => 'I',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o', 'Ó' => 'O', 'Ö' => 'O', 'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'Ú' => 'U', 'Ü' => 'U',
        ];
        $s = mb_strtoupper(strtr($s, $fold));
        $s = str_replace(["'", '’', '‘', '`'], '', $s);
        $s = preg_replace('/\s*,\s*/', ' , ', $s) ?? '';
        $s = preg_replace('/[^A-Z0-9,]+/', ' ', $s) ?? '';
        return trim(preg_replace('/\s+/', ' ', $s) ?? '');
    }

    /** @return string[] */
    private static function tokens(string $s): array
    {
        $n = self::normalize($s);
        return $n === '' ? [] : explode(' ', $n);
    }

    /**
     * Split words the OCR glued together ("CLARKTAPIL" -> CLARK TAPIL,
     * "JOHNCLARK" -> JOHN CLARK). A word is split only when it divides exactly
     * into words of the applicant's own name (or a suffix such as JR), so a
     * different name is never cut up to fit: JOHNSON is not JOHN + SON.
     * Digit slips are allowed while dividing ("CLARKTAP1L"); the pieces keep the
     * original characters so the slip is still reported.
     * @param string[] $toks
     * @return string[]
     */
    private static function splitGlued(array $p, array $toks): array
    {
        $dict = [];
        foreach (array_merge($p['given'], $p['middle'], $p['last'], self::SUFFIXES) as $w) {
            if (strlen($w) >= 2) {
                $dict[$w] = true;
            }
        }
        $out = [];
        foreach ($toks as $t) {
            if ($t === ',' || isset($dict[$t]) || strlen($t) < 4) {
                $out[] = $t;
                continue;
            }
            $lens = self::segment(strtr($t, self::OCR_FIX), $dict);
            if ($lens === null || count($lens) < 2) {
                $out[] = $t;
                continue;
            }
            $at = 0;
            foreach ($lens as $len) {
                $out[] = substr($t, $at, $len);
                $at += $len;
            }
        }
        return $out;
    }

    /**
     * Divide $s completely into dictionary words, fewest pieces first.
     * @return ?int[] piece lengths, or null when it cannot be divided
     */
    private static function segment(string $s, array $dict): ?array
    {
        $n = strlen($s);
        $best = [0 => []];
        for ($i = 0; $i < $n; $i++) {
            if (!isset($best[$i])) {
                continue;
            }
            foreach (array_keys($dict) as $w) {
                $len = strlen($w);
                if ($i + $len <= $n && substr_compare($s, $w, $i, $len) === 0) {
                    $cand = array_merge($best[$i], [$len]);
                    if (!isset($best[$i + $len]) || count($cand) < count($best[$i + $len])) {
                        $best[$i + $len] = $cand;
                    }
                }
            }
        }
        return $best[$n] ?? null;
    }

    /**
     * Applicant's name split into roles. Suffixes (JR, SR, III) are kept aside.
     * @return array{given: string[], middle: string[], last: string[], suffix: ?string}
     */
    public static function parts(string $first, string $middle, string $last): array
    {
        $words = fn(string $s) => array_values(array_filter(self::tokens($s), fn($t) => $t !== ','));
        $g = $words($first);
        $m = $words($middle);
        $l = $words($last);
        $suffix = null;
        foreach ([&$l, &$g] as &$part) {
            if (count($part) > 1 && in_array(end($part), self::SUFFIXES, true)) {
                $suffix = array_pop($part);
            }
        }
        unset($part);
        return ['given' => $g, 'middle' => $m, 'last' => $l, 'suffix' => $suffix];
    }

    /* --------------------------------------------------------------- matching */

    /**
     * Find the applicant's name in the OCR text.
     * "found" is the OCR line(s) where the name is; "shown" is just the name as the
     * document gives it ("ARNAIZ, JOHN CLARK TAPIL"), for display.
     * @return array{status: string, label: string, registered: string, found: ?string, shown: ?string, format: ?string, reasons: string[]}
     */
    public static function match(string $first, string $middle, string $last, string $ocrText): array
    {
        $p = self::parts($first, $middle, $last);
        $registered = implode(' ', array_merge($p['given'], $p['middle'], $p['last'], $p['suffix'] ? [$p['suffix']] : []));
        $out = ['status' => 'mismatch', 'label' => 'Mismatch', 'registered' => $registered, 'found' => null, 'shown' => null, 'format' => null, 'reasons' => []];
        if (!$p['given'] || !$p['last']) {
            $out['reasons'][] = 'first and last name are needed on the application';
            return $out;
        }

        $rawLines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $ocrText) ?: []), fn($l) => $l !== ''));
        $best = null;
        // 1. The whole name on one line
        foreach ($rawLines as $raw) {
            $toks = self::splitGlued($p, self::tokens($raw));
            foreach (self::lineCandidates($p, $toks) as $c) {
                $c['found'] = $raw;
                $c['shown'] = self::shown(array_slice($toks, $c['span'][0], $c['span'][1] - $c['span'][0]));
                $best = self::better($best, $c);
            }
        }
        // 2. One name split by the OCR into two boxes ("JOHN CLARK" + "T. ARNAIZ").
        //    Tried after single lines so an equally good single line is shown instead.
        for ($i = 0, $n = count($rawLines) - 1; $i < $n; $i++) {
            $toks = self::splitGlued($p, array_merge(self::tokens($rawLines[$i]), self::tokens($rawLines[$i + 1])));
            foreach (self::lineCandidates($p, $toks) as $c) {
                $c['found'] = $rawLines[$i] . ' / ' . $rawLines[$i + 1];
                $c['shown'] = self::shown(array_slice($toks, $c['span'][0], $c['span'][1] - $c['span'][0]));
                $best = self::better($best, $c);
            }
        }
        // 3. Labelled ID fields (Last Name / Given Names / Middle Name)
        $values = self::labelValues($rawLines);
        if ($c = self::labelledCandidate($p, $values)) {
            $best = self::better($best, $c);
        }
        // 4. Labels unreadable: name parts on lines of their own, close together
        if (empty($values['last']) || empty($values['given'])) {
            if ($c = self::separateLinesCandidate($p, $rawLines)) {
                $best = self::better($best, $c);
            }
        }

        if ($best === null) {
            $out['found'] = self::closestLine($p, $rawLines);
            $out['reasons'][] = $out['found'] !== null ? 'the name on the document is different' : 'the applicant name was not found on the document';
            return $out;
        }
        $status = self::statusOf($best['issues']);
        return [
            'status'     => $status,
            'label'      => ['match' => 'Match', 'possible' => 'Possible match', 'mismatch' => 'Mismatch'][$status],
            'registered' => $registered,
            'found'      => $best['found'],
            'shown'      => isset($best['shown']) ? self::caseLike($best['shown'], (string)$best['found']) : null,
            'format'     => $best['format'],
            'reasons'    => array_values(array_unique(array_map(fn($i) => $i['text'], $best['issues']))),
        ];
    }

    /** Name words for display: "ARNAIZ , JOHN C" -> "ARNAIZ, JOHN C." (initials get their period back). */
    private static function shown(array $words): string
    {
        $out = [];
        foreach (array_values($words) as $k => $w) {
            $out[] = $k > 0 && strlen($w) === 1 && ctype_alpha($w) ? $w . '.' : $w;
        }
        return trim(str_replace(' , ', ', ', implode(' ', $out)), ' ,');
    }

    /** Keep the document's own capitalization: "Juan D. Cruz" stays mixed case, "ARNAIZ, JOHN" stays capitals. */
    private static function caseLike(string $shown, string $raw): string
    {
        $words = preg_split('/[\s,.]+/', $shown, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        // Letters folded by normalize() may be accented on the document (PENA = Peña)
        $letter = fn(string $c) => ['N' => '[NÑ]', 'A' => '[AÁÀÂÄ]', 'E' => '[EÉÈÊË]', 'I' => '[IÍÌ]', 'O' => '[OÓÒÔÖ]', 'U' => '[UÚÙÜ]'][$c] ?? preg_quote($c, '/');
        $re = '/' . implode('[\W_]*', array_map(fn($w) => implode('', array_map($letter, str_split($w))), $words)) . '\.?/iu';
        $matched = $words && preg_match($re, $raw, $m);
        $seg = $matched ? trim($m[0]) : $raw;
        // Same words with the same spacing: show it exactly as printed ("Juan D. Cruz", "Peña, Jose")
        if ($matched && self::normalize($seg) === self::normalize($shown)) {
            return preg_replace('/\s+/u', ' ', $seg) ?? $seg;
        }
        return preg_match_all('/\p{Ll}/u', $seg) > preg_match_all('/\p{Lu}/u', $seg) ? mb_convert_case($shown, MB_CASE_TITLE) : $shown;
    }

    /** Short sentence for remarks, e.g. 'middle initial "C" instead of "CLARK"'. */
    public static function reasonText(array $m): string
    {
        return implode('; ', $m['reasons']);
    }

    /* ---------------------------------------------------------- candidates */

    /** Every way the applicant's name can appear in one line of text. */
    private static function lineCandidates(array $p, array $t): array
    {
        $found = [];
        $n = count($t);
        for ($i = 0; $i < $n; $i++) {
            // Natural order: GIVEN [MIDDLE] LAST [SUFFIX]
            if ($g = self::part($p['given'], $t, $i, 'given')) {
                foreach (self::middleThenLast($p, $t, $i + $g['len']) as $ml) {
                    $issues = array_merge($g['issues'], $ml['issues']);
                    // "CLARK JOHN ARNAIZ": the middle name is there, only in another position
                    $nm = count($p['middle']);
                    $start = $i;
                    if ($ml['absent'] && $nm && $i >= $nm && array_slice($t, $i - $nm, $nm) === $p['middle']) {
                        $start = $i - $nm;
                        $issues = array_map(fn($x) => str_contains($x['text'], 'is not shown') && str_starts_with($x['text'], 'middle')
                            ? self::issue('possible', 'the names are in a different order ("' . implode(' ', array_slice($t, $i - $nm, $nm + $g['len'])) . ' …")')
                            : $x, $issues);
                    }
                    $issues = array_merge($issues, self::suffixIssue($p, $t, $ml['end']));
                    $found[] = ['format' => 'natural order', 'issues' => $issues, 'span' => [$start, $ml['end'] + (in_array($t[$ml['end']] ?? '', self::SUFFIXES, true) ? 1 : 0)]];
                }
            }
            // Surname first: LAST , GIVEN [MIDDLE]   or   LAST GIVEN [MIDDLE]
            if ($l = self::part($p['last'], $t, $i, 'last')) {
                $j = $i + $l['len'];
                // Suffix right after the surname: ARNAIZ JR, JOHN
                $sufBefore = in_array($t[$j] ?? '', self::SUFFIXES, true) ? $t[$j] : null;
                if ($sufBefore !== null) {
                    $j++;
                }
                $comma = ($t[$j] ?? null) === ',';
                if ($comma) {
                    $j++;
                }
                if ($g = self::part($p['given'], $t, $j, 'given')) {
                    $k = $j + $g['len'];
                    $mid = self::middleAtEnd($p, $t, $k);
                    $suffix = $sufBefore !== null ? self::suffixCompare($p['suffix'], $sufBefore) : self::suffixIssue($p, $t, $mid['end'], true);
                    $issues = array_merge($l['issues'], $g['issues'], $mid['issues'], $suffix);
                    $found[] = ['format' => $comma ? 'surname first (with comma)' : 'surname first', 'issues' => $issues, 'span' => [$i, $mid['end'] + (in_array($t[$mid['end']] ?? '', self::SUFFIXES, true) ? 1 : 0)]];
                }
            }
        }
        return $found;
    }

    /** After the given name in natural order: [MIDDLE] LAST. */
    private static function middleThenLast(array $p, array $t, int $j): array
    {
        $out = [];
        $hasMiddle = (bool)$p['middle'];
        if ($hasMiddle && ($m = self::part($p['middle'], $t, $j, 'middle')) && ($l = self::part($p['last'], $t, $j + $m['len'], 'last'))) {
            $out[] = ['issues' => array_merge($m['issues'], $l['issues']), 'end' => $j + $m['len'] + $l['len'], 'absent' => false];
        }
        if ($l = self::part($p['last'], $t, $j, 'last')) {
            $issues = $hasMiddle ? [self::issue('possible', 'middle name ' . self::q($p['middle']) . ' is not shown')] : [];
            $out[] = ['issues' => array_merge($issues, $l['issues']), 'end' => $j + $l['len'], 'absent' => $hasMiddle];
        }
        // One or two words in the middle position that are not the applicant's middle name
        for ($w = 1; $w <= 2; $w++) {
            $between = array_slice($t, $j, $w);
            if (count($between) < $w || in_array(',', $between, true)) {
                break;
            }
            if (!($l = self::part($p['last'], $t, $j + $w, 'last'))) {
                continue;
            }
            $shown = implode(' ', $between);
            if (!$hasMiddle) {
                $out[] = ['issues' => array_merge([self::issue('possible', 'the document shows a middle name (' . $shown . ') that is not on the application')], $l['issues']), 'end' => $j + $w + $l['len'], 'absent' => false];
            } else {
                $out[] = ['issues' => array_merge([self::issue('mismatch', 'middle name is ' . self::q([$shown]) . ', not ' . self::q($p['middle']))], $l['issues']), 'end' => $j + $w + $l['len'], 'absent' => false];
            }
        }
        return $out;
    }

    /** Middle name at the end of a surname-first name. Text after it is ignored. */
    private static function middleAtEnd(array $p, array $t, int $k): array
    {
        if (!$p['middle']) {
            return ['issues' => [], 'end' => $k];
        }
        if ($m = self::part($p['middle'], $t, $k, 'middle')) {
            return ['issues' => $m['issues'], 'end' => $k + $m['len']];
        }
        return ['issues' => [self::issue('possible', 'middle name ' . self::q($p['middle']) . ' is not shown')], 'end' => $k];
    }

    /* ------------------------------------------------------ labelled fields */

    /**
     * Possible values of each labelled name field: the text after the label on the
     * same line, then the next few lines up to the next label. Several are kept
     * because OCR often reads stray marks (security print, hologram lines) between
     * a label and its value; the value that fits the applicant's name is used.
     * @return array<string, list<array{words: string[], raw: string}>>
     */
    private static function labelValues(array $rawLines): array
    {
        $values = [];
        $count = count($rawLines);
        for ($i = 0; $i < $count; $i++) {
            $label = self::labelOf(self::normalize($rawLines[$i]));
            if ($label === null || !empty($values[$label[0]])) {
                continue; // the first label of each field that has a readable value counts
            }
            [$kind, $rest] = $label;
            $list = [];
            if ($rest !== '' && !self::isLabel($rest)) {
                $list[] = ['words' => self::words($rest), 'raw' => $rawLines[$i]];
            }
            for ($j = $i + 1; $j < $count && $j <= $i + self::VALUE_LOOKAHEAD; $j++) {
                $norm = self::normalize($rawLines[$j]);
                if (self::isLabel($norm)) {
                    break;
                }
                $list[] = ['words' => self::words($norm), 'raw' => $rawLines[$j]];
            }
            $values[$kind] = array_values(array_filter($list, fn($v) => self::looksLikeName($v['words'])));
        }
        return $values;
    }

    /** Last Name / Given Names / Middle Name written as separate labelled fields. */
    private static function labelledCandidate(array $p, array $values): ?array
    {
        if (empty($values['last']) || empty($values['given'])) {
            return null;
        }
        foreach ($values as &$list) {
            foreach ($list as &$v) {
                $v['words'] = self::splitGlued($p, $v['words']);
            }
            unset($v);
        }
        unset($list);
        $middles = !empty($values['middle']) ? $values['middle'] : [null];
        if ($p['middle'] && count($middles) > 1) {
            // For a mismatch, report the value closest to the applicant's middle name
            $reg = implode('', $p['middle']);
            usort($middles, fn($a, $b) => Validator::similarity($reg, implode('', $b['words'])) <=> Validator::similarity($reg, implode('', $a['words'])));
        }
        $best = null;
        foreach ($values['last'] as $lv) {
            if (!($l = self::whole($p['last'], $lv['words'], 'last'))) {
                continue;
            }
            foreach ($values['given'] as $gv) {
                foreach ($middles as $mv) {
                    if ($c = self::labelledFields($p, $l, $lv, $gv, $mv)) {
                        $best = self::better($best, $c);
                    }
                }
            }
        }
        return $best;
    }

    /** One reading of the labelled fields (a last name already found, a given name value, a middle name value or none). */
    private static function labelledFields(array $p, array $l, array $lv, array $gv, ?array $mv): ?array
    {
        $givenTokens = $gv['words'];
        $middleTokens = $mv['words'] ?? null;
        // Some IDs print the middle name inside "Given Names"
        if ($middleTokens === null && $p['middle'] && count($givenTokens) > count($p['given'])) {
            $middleTokens = array_slice($givenTokens, count($p['given']));
            $givenTokens = array_slice($givenTokens, 0, count($p['given']));
        }
        $g = self::whole($p['given'], $givenTokens, 'given');
        if (!$g) {
            return null;
        }
        $issues = array_merge($l['issues'], $g['issues']);
        if ($p['middle']) {
            if (!$middleTokens) {
                $issues[] = self::issue('possible', 'middle name ' . self::q($p['middle']) . ' is not shown');
            } elseif ($m = self::whole($p['middle'], $middleTokens, 'middle')) {
                $issues = array_merge($issues, $m['issues']);
            } else {
                $issues[] = self::issue('mismatch', 'middle name is ' . self::q($middleTokens) . ', not ' . self::q($p['middle']));
            }
        } elseif ($middleTokens) {
            $issues[] = self::issue('possible', 'the document shows a middle name (' . implode(' ', $middleTokens) . ') that is not on the application');
        }
        $issues = array_merge($issues, self::suffixCompare($p['suffix'], $l['suffix'] ?? $g['suffix'] ?? null));
        $lines = implode(' / ', array_unique(array_filter([$lv['raw'], $gv['raw'], $mv['raw'] ?? null])));
        return ['format' => 'labelled fields', 'issues' => $issues, 'found' => $lines, 'shown' => self::shown(array_merge($lv['words'], [','], $gv['words'], $mv['words'] ?? []))];
    }

    /**
     * ID whose field labels could not be read: the last name and the given name(s)
     * each on a line of their own, a few lines apart (the middle name too, if any).
     * Without the labels the roles cannot be confirmed, so this is at most a
     * possible match for the Secretary to check.
     */
    private static function separateLinesCandidate(array $p, array $rawLines): ?array
    {
        $at = ['last' => [], 'given' => [], 'middle' => []];
        foreach ($rawLines as $i => $raw) {
            $w = self::splitGlued($p, self::words(self::normalize($raw)));
            if (!self::looksLikeName($w)) {
                continue;
            }
            foreach (['last', 'given', 'middle'] as $role) {
                if ($p[$role] && ($r = self::exactPart($p[$role], $w, $role))) {
                    $at[$role][$i] = $r;
                }
            }
        }
        $near = self::VALUE_LOOKAHEAD + 2;
        $best = null;
        foreach ($at['last'] as $li => $l) {
            foreach ($at['given'] as $gi => $g) {
                if ($gi === $li || abs($gi - $li) > $near) {
                    continue;
                }
                $issues = array_merge([self::issue('possible', 'the name parts are on separate lines and the field labels could not be read')], $l['issues'], $g['issues'], self::suffixCompare($p['suffix'], $l['suffix'] ?? $g['suffix'] ?? null));
                $lines = [$rawLines[$li], $rawLines[$gi]];
                $lineWords = fn(int $k) => self::splitGlued($p, self::words(self::normalize($rawLines[$k])));
                $shownWords = array_merge($lineWords($li), [','], $lineWords($gi));
                if ($p['middle']) {
                    $mi = null;
                    foreach (array_keys($at['middle']) as $k) {
                        if ($k !== $li && $k !== $gi && abs($k - $gi) <= $near) {
                            $mi = $k;
                            break;
                        }
                    }
                    if ($mi !== null) {
                        $issues = array_merge($issues, $at['middle'][$mi]['issues']);
                        $lines[] = $rawLines[$mi];
                        $shownWords = array_merge($shownWords, $lineWords($mi));
                    } else {
                        $issues[] = self::issue('possible', 'middle name ' . self::q($p['middle']) . ' is not shown');
                    }
                }
                $best = self::better($best, ['format' => 'separate lines', 'issues' => $issues, 'found' => implode(' / ', $lines), 'shown' => self::shown($shownWords)]);
            }
        }
        return $best;
    }

    /** A line that holds exactly this name part: OCR slips and initials allowed, nothing missing or added. */
    private static function exactPart(array $reg, array $words, string $role): ?array
    {
        $r = self::whole($reg, $words, $role);
        if ($r === null) {
            return null;
        }
        foreach ($r['issues'] as $x) {
            if (str_contains($x['text'], 'not shown') || str_contains($x['text'], 'extra')) {
                return null;
            }
        }
        return $r;
    }

    /**
     * The name field a line is the label of, and the text left after the label.
     * @return ?array{0: string, 1: string}
     */
    private static function labelOf(string $norm): ?array
    {
        $kinds = [];
        $rest = $norm;
        foreach (self::LABELS as $kind => $re) {
            $cut = preg_replace($re, ' ', $rest) ?? $rest;
            if ($cut !== $rest) {
                $kinds[] = $kind;
                $rest = $cut;
            }
        }
        if (count($kinds) !== 1) {
            return null; // no label, or a combined "Last, First, Middle" header
        }
        $rest = trim(preg_replace('/\s+/', ' ', $rest) ?? '', ' ,');
        $rest = trim(preg_replace('/^(NAME|NAMES)\b/', '', $rest) ?? '', ' ,');
        return [$kinds[0], $rest];
    }

    private static function isLabel(string $norm): bool
    {
        foreach (self::LABELS as $re) {
            if (preg_match($re, $norm) === 1) {
                return true;
            }
        }
        return preg_match(self::OTHER_LABELS, $norm) === 1;
    }

    /** Words of a normalized line, without commas. @return string[] */
    private static function words(string $norm): array
    {
        return array_values(array_filter(explode(' ', $norm), fn($x) => $x !== '' && $x !== ','));
    }

    /**
     * Could these words be a name? Rejects dates and ID numbers, and the stray
     * marks OCR reads from security print ("EEEE", "LLLL", "1111").
     */
    private static function looksLikeName(array $words): bool
    {
        if (!$words) {
            return false;
        }
        foreach ($words as $w) {
            if (ctype_digit($w)) {
                return false;
            }
            if (in_array($w, self::SUFFIXES, true)) {
                continue;
            }
            $fixed = strtr($w, self::OCR_FIX);
            if (preg_match('/([A-Z])\1\1|^([A-Z])\2$/', $fixed) || (strlen($fixed) > 2 && !preg_match('/[AEIOUY]/', $fixed))) {
                return false;
            }
        }
        return true;
    }

    /* ----------------------------------------------------- part comparison */

    /**
     * Compare one name part (several words possible, e.g. DELA CRUZ) at position $i.
     * @return ?array{len: int, issues: array}
     */
    private static function part(array $reg, array $t, int $i, string $role): ?array
    {
        $n = count($reg);
        if ($n === 0 || $i >= count($t) || $t[$i] === ',') {
            return null;
        }
        // Same words, spacing ignored: DELA CRUZ = DELACRUZ = DE LA CRUZ
        $joined = implode('', $reg);
        for ($k = 1; $k <= $n + 1 && $i + $k <= count($t); $k++) {
            $window = array_slice($t, $i, $k);
            if (in_array(',', $window, true)) {
                break;
            }
            if (implode('', $window) === $joined) {
                return ['len' => $k, 'issues' => []];
            }
        }
        // Word by word, allowing initials, abbreviations and OCR slips
        $issues = [];
        $len = 0;
        foreach ($reg as $w => $word) {
            $doc = $t[$i + $w] ?? null;
            if ($doc === null || $doc === ',') {
                // "JOHN" shown for a registered given name "JOHN CLARK"
                if ($role === 'given' && $w > 0) {
                    $issues[] = self::issue('possible', 'given name ' . self::q(array_slice($reg, $w)) . ' is not shown');
                    break;
                }
                return null;
            }
            $kind = self::cmp($word, $doc, $role === 'middle' || ($role === 'given' && $w > 0));
            if ($kind === 'none') {
                if ($role === 'given' && $w > 0) {
                    $issues[] = self::issue('possible', 'given name ' . self::q(array_slice($reg, $w)) . ' is not shown');
                    break;
                }
                return null;
            }
            if ($kind !== 'exact') {
                $issues[] = self::issue('possible', self::kindText($kind, $role === 'given' && $w > 0 ? 'second' : $role, $word, $doc));
            }
            $len++;
        }
        if ($len === 0) {
            return null;
        }
        return ['len' => $len, 'issues' => $issues];
    }

    /** A labelled field must contain the whole part and nothing else. */
    private static function whole(array $reg, array $value, string $role): ?array
    {
        $r = self::part($reg, $value, 0, $role);
        if ($r === null) {
            $s = Validator::similarity(implode('', $reg), implode('', $value));
            return $s >= self::threshold() && strlen(implode('', $reg)) >= 4
                ? ['len' => count($value), 'issues' => [self::issue('possible', 'small spelling difference in ' . self::roleName($role) . ' (' . implode(' ', $value) . ')')]]
                : null;
        }
        if ($r['len'] < count($value)) {
            $extra = implode(' ', array_slice($value, $r['len']));
            if (in_array($extra, self::SUFFIXES, true)) {
                return $r + ['suffix' => $extra]; // compared with the applicant's suffix by the caller
            }
            return $role === 'given'
                ? ['len' => count($value), 'issues' => array_merge($r['issues'], [self::issue('possible', 'the document shows an extra given name (' . $extra . ')')])]
                : null;
        }
        return $r;
    }

    /** exact | initial | abbrev | ocr | fuzzy | none */
    private static function cmp(string $reg, string $doc, bool $allowInitial): string
    {
        if ($reg === $doc) {
            return 'exact';
        }
        if ($allowInitial && strlen($doc) === 1 && $doc === $reg[0]) {
            return 'initial';
        }
        if ((self::ABBREV[$doc] ?? null) === $reg) {
            return 'abbrev';
        }
        $fixed = strtr($doc, self::OCR_FIX);
        if ($fixed !== $doc && $fixed === $reg) {
            return 'ocr';
        }
        if (strlen($reg) >= 4 && strlen($fixed) >= 3 && Validator::similarity($reg, $fixed) >= self::threshold()) {
            return 'fuzzy';
        }
        return 'none';
    }

    private static function kindText(string $kind, string $role, string $reg, string $doc): string
    {
        return match ($kind) {
            'initial' => self::roleName($role) . ' initial "' . $doc . '" instead of "' . $reg . '"',
            'abbrev'  => '"' . $doc . '" is short for "' . $reg . '"',
            default   => 'small spelling difference in ' . self::roleName($role) . ' ("' . $doc . '" vs "' . $reg . '")',
        };
    }

    private static function suffixIssue(array $p, array $t, int $at, bool $comma = false): array
    {
        $doc = $t[$at] ?? null;
        if ($doc === ',') {
            $doc = $t[$at + 1] ?? null;
        }
        return self::suffixCompare($p['suffix'], in_array($doc, self::SUFFIXES, true) ? $doc : null);
    }

    /** Applicant's suffix (JR, SR, III) against the one on the document; either may be missing. */
    private static function suffixCompare(?string $reg, ?string $docSuffix): array
    {
        if ($docSuffix === $reg) {
            return [];
        }
        if ($reg && !$docSuffix) {
            return [self::issue('possible', 'suffix ' . $reg . ' is not shown')];
        }
        if (!$reg && $docSuffix) {
            return [self::issue('possible', 'the document adds the suffix ' . $docSuffix)];
        }
        return [self::issue('mismatch', 'suffix is ' . $docSuffix . ', not ' . $reg)];
    }

    /* ----------------------------------------------------------- helpers */

    private static function issue(string $level, string $text): array
    {
        return ['level' => $level, 'text' => $text];
    }

    private static function statusOf(array $issues): string
    {
        $levels = array_column($issues, 'level');
        if (in_array('mismatch', $levels, true)) {
            return 'mismatch';
        }
        return $levels ? 'possible' : 'match';
    }

    private static function better(?array $a, array $b): array
    {
        if ($a === null) {
            return $b;
        }
        $rank = ['match' => 2, 'possible' => 1, 'mismatch' => 0];
        $ra = $rank[self::statusOf($a['issues'])];
        $rb = $rank[self::statusOf($b['issues'])];
        if ($rb !== $ra) {
            return $rb > $ra ? $b : $a;
        }
        return count($b['issues']) < count($a['issues']) ? $b : $a;
    }

    /** For a mismatch: the line that looks most like a name of this person (same last or first name). */
    private static function closestLine(array $p, array $rawLines): ?string
    {
        $best = null;
        $bestScore = 0.0;
        foreach ($rawLines as $raw) {
            $norm = ' ' . self::normalize($raw) . ' ';
            $score = 0.0;
            if (str_contains($norm, ' ' . implode(' ', $p['last']) . ' ')) {
                $score += 1;
            }
            if (str_contains($norm, ' ' . $p['given'][0] . ' ')) {
                $score += 0.6;
            }
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $raw;
            }
        }
        return $best !== null ? str_limit($best, 120) : null;
    }

    private static function roleName(string $role): string
    {
        return ['given' => 'first name', 'second' => 'second given name', 'middle' => 'middle', 'last' => 'last name'][$role] ?? 'name';
    }

    private static function q(array $words): string
    {
        return '"' . implode(' ', $words) . '"';
    }

    private static function threshold(): float
    {
        return (float)config('validation.fuzzy_threshold', 0.8);
    }
}

/**
 * Display status for a check row or array. A passed check flagged for the
 * Secretary becomes "possible_match" (name) or "confirm_details" (document details).
 */
function check_display_status(array $c): string
{
    $status = (string)($c['status'] ?? $c['result_status'] ?? '');
    $remarks = (string)($c['remarks'] ?? '');
    if ($status === 'needs_correction' && str_starts_with($remarks, WRONG_DOC_PREFIX)) {
        return 'wrong_document';
    }
    if ($status !== 'verified') {
        return $status;
    }
    if (str_starts_with($remarks, NAME_POSSIBLE_PREFIX)) {
        return 'possible_match';
    }
    return str_starts_with($remarks, DETAILS_CONFIRM_PREFIX) ? 'confirm_details' : $status;
}

/** Name result as sent to the browser (scanner, pre-check). */
function name_match_public(?array $m): ?array
{
    if ($m === null) {
        return null;
    }
    return [
        'status'     => $m['status'],
        'label'      => ['match' => 'Match', 'possible' => 'Possible match', 'mismatch' => 'Mismatch'][$m['status']] ?? $m['status'],
        'registered' => $m['registered'],
        'found'      => $m['found'],
        'shown'      => $m['shown'] ?? null,
        'format'     => $m['format'],
        'reasons'    => $m['reasons'],
    ];
}

/** Live name comparison for one uploaded document (null when the document does not require the name). */
function document_name_match(array $app, array $reqDoc, ?array $doc): ?array
{
    if (!$doc || (int)($reqDoc['check_name'] ?? 1) !== 1 || ($doc['ocr_status'] ?? '') !== 'completed') {
        return null;
    }
    return NameMatcher::match((string)$app['first_name'], (string)($app['middle_name'] ?? ''), (string)$app['last_name'], (string)$doc['ocr_text']);
}

/**
 * Documents flagged in the latest validation run: a possible name match or
 * details that could not be read. The Secretary must confirm them before endorsing.
 */
function flagged_name_checks(int $appId): array
{
    return array_values(array_filter(latest_validation($appId)['checks'], fn($c) => in_array(check_display_status($c), ['possible_match', 'confirm_details'], true)));
}

/** Badge for a name result: Match, Possible match or Mismatch. */
function name_match_badge(?array $m): string
{
    if ($m === null) {
        return '';
    }
    [$label, $tone, $ic] = [
        'match' => ['Name: Match', 'success', 'check-circle'],
        'possible' => ['Name: Possible match', 'warning', 'alert-triangle'],
        'mismatch' => ['Name: Mismatch', 'danger', 'alert-circle'],
    ][$m['status']];
    return '<span class="badge badge-' . $tone . '"' . ($m['reasons'] ? ' data-tip="' . e(implode('; ', $m['reasons'])) . '"' : '') . '>' . icon($ic, 13) . e($label) . '</span>';
}

/** Application name vs document name, as shown beside the original document. */
function render_name_box(?array $m): string
{
    if ($m === null) {
        return '';
    }
    $html = '<div class="name-box mb-2"><div class="row-between"><strong>Name check</strong>' . name_match_badge($m) . '</div>'
        . '<dl class="name-cmp"><dt>Application</dt><dd>' . e($m['registered']) . '</dd>'
        . '<dt>Document</dt><dd>' . ($m['found'] !== null ? '“' . e($m['found']) . '”' : '<span class="muted">Not found</span>')
        . ($m['format'] ? ' <span class="muted tiny">(' . e($m['format']) . ')</span>' : '') . '</dd></dl>';
    if ($m['reasons']) {
        $html .= '<p class="tiny mt-1">' . e(ucfirst(implode('; ', $m['reasons']))) . '.</p>';
    }
    if ($m['status'] === 'possible') {
        $html .= '<p class="tiny muted mt-1">Compare with the original before endorsing.</p>';
    }
    return $html . '</div>';
}

