<?php
/**
 * Minimal dependency-free PDF writer (A4 landscape tables, Helvetica).
 * Enough for printable AYUDA-CHECK reports without Composer packages.
 */
declare(strict_types=1);

final class SimplePdf
{
    private array $pages = [];
    private string $cur = '';
    private bool $open = false;
    public float $w = 841.89;
    public float $h = 595.28;

    /** Helvetica glyph widths for ASCII 32..126 (1/1000 em) */
    private const WIDTHS = [
        278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556,
        278, 278, 584, 584, 584, 556, 1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667,
        611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833,
        556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584,
    ];

    public function addPage(): void
    {
        if ($this->open) {
            $this->pages[] = $this->cur;
        }
        $this->cur = '';
        $this->open = true;
    }

    public static function enc(string $s): string
    {
        $s = str_replace(['₱', "\r", "\n", "\t"], ['PHP ', ' ', ' ', ' '], $s);
        $out = @mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
        return $out === false ? preg_replace('/[^\x20-\x7E]/', '?', $s) : $out;
    }

    private static function esc(string $s): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
    }

    private static function rgb(array $c): string
    {
        return sprintf('%.3F %.3F %.3F', $c[0] / 255, $c[1] / 255, $c[2] / 255);
    }

    public function textWidth(string $s, float $size, bool $bold = false): float
    {
        $s = self::enc($s);
        $w = 0;
        $len = strlen($s);
        for ($i = 0; $i < $len; $i++) {
            $o = ord($s[$i]);
            $w += ($o >= 32 && $o <= 126) ? self::WIDTHS[$o - 32] : 556;
        }
        return $w * $size / 1000 * ($bold ? 1.06 : 1.0);
    }

    public function text(float $x, float $y, string $s, float $size = 10, bool $bold = false, array $color = [32, 43, 39]): void
    {
        $this->cur .= sprintf("BT /%s %.2F Tf %s rg %.2F %.2F Td (%s) Tj ET\n", $bold ? 'F2' : 'F1', $size, self::rgb($color), $x, $this->h - $y, self::esc(self::enc($s)));
    }

    public function textRight(float $xRight, float $y, string $s, float $size = 10, bool $bold = false, array $color = [32, 43, 39]): void
    {
        $this->text($xRight - $this->textWidth($s, $size, $bold), $y, $s, $size, $bold, $color);
    }

    public function rect(float $x, float $y, float $w, float $h, ?array $fill = null, ?array $stroke = null, float $lw = 0.5): void
    {
        $op = $fill && $stroke ? 'B' : ($fill ? 'f' : 'S');
        $this->cur .= ($fill ? self::rgb($fill) . " rg\n" : '') . ($stroke ? self::rgb($stroke) . " RG {$lw} w\n" : '')
            . sprintf("%.2F %.2F %.2F %.2F re %s\n", $x, $this->h - $y - $h, $w, $h, $op);
    }

    public function line(float $x1, float $y1, float $x2, float $y2, array $color = [206, 216, 211], float $lw = 0.5): void
    {
        $this->cur .= sprintf("%s RG %.2F w %.2F %.2F m %.2F %.2F l S\n", self::rgb($color), $lw, $x1, $this->h - $y1, $x2, $this->h - $y2);
    }

    /** Word-wrap to a width; long words are cut. Returns at most $maxLines lines. */
    public function wrap(string $s, float $maxW, float $size, bool $bold = false, int $maxLines = 3): array
    {
        $words = preg_split('/\s+/', trim($s)) ?: [''];
        $lines = [];
        $line = '';
        foreach ($words as $word) {
            $try = $line === '' ? $word : $line . ' ' . $word;
            if ($this->textWidth($try, $size, $bold) <= $maxW) {
                $line = $try;
                continue;
            }
            if ($line !== '') {
                $lines[] = $line;
            }
            while ($this->textWidth($word, $size, $bold) > $maxW && mb_strlen($word) > 1) {
                $cut = mb_strlen($word);
                while ($cut > 1 && $this->textWidth(mb_substr($word, 0, $cut), $size, $bold) > $maxW) $cut--;
                $lines[] = mb_substr($word, 0, $cut);
                $word = mb_substr($word, $cut);
            }
            $line = $word;
        }
        $lines[] = $line;
        if (count($lines) > $maxLines) {
            $lines = array_slice($lines, 0, $maxLines);
            $last = $lines[$maxLines - 1];
            while ($last !== '' && $this->textWidth($last . '...', $size, $bold) > $maxW) $last = mb_substr($last, 0, -1);
            $lines[$maxLines - 1] = $last . '...';
        }
        return $lines;
    }

    public function output(): string
    {
        if ($this->open) {
            $this->pages[] = $this->cur;
            $this->open = false;
        }
        $n = count($this->pages);
        $objs = [];
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];
        $next = 5;
        $pageObjs = [];
        foreach ($this->pages as $i => $content) {
            $content = str_replace(['{PAGE}', '{PAGES}'], [(string)($i + 1), (string)$n], $content);
            $stream = function_exists('gzcompress') ? gzcompress($content) : $content;
            $filter = function_exists('gzcompress') ? ' /Filter /FlateDecode' : '';
            $pageId = $next++;
            $contentId = $next++;
            $kids[] = "$pageId 0 R";
            $pageObjs[$pageId] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>', $this->w, $this->h, $contentId);
            $pageObjs[$contentId] = "<< /Length " . strlen($stream) . "$filter >>\nstream\n" . $stream . "\nendstream";
        }
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $n . ' >>';
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objs += $pageObjs;
        ksort($objs);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "$id 0 obj\n$body\nendobj\n";
        }
        $xref = strlen($pdf);
        $max = max(array_keys($objs));
        $pdf .= "xref\n0 " . ($max + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $max; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }
        $pdf .= "trailer\n<< /Size " . ($max + 1) . " /Root 1 0 R /Info << /Producer (AYUDA-CHECK) /Title (AYUDA-CHECK Report) >> >>\nstartxref\n$xref\n%%EOF";
        return $pdf;
    }
}
