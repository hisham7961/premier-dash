<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Files;

/**
 * How wide the pages of a printed report have to be for every column to be on them.
 *
 * A figure is never broken across two lines, so a table of many figures can need more than a sheet of
 * A4, and what did not fit used to run off the edge with nothing to say that it had. The pages are made
 * as wide as the widest table needs instead, in the proportions of a sheet, and each of them says so.
 * Printed fitted to the page, it is an A4 sheet again.
 *
 * Worked out from the characters while the rows are written, because the page has to be decided before
 * a browser has laid anything out. It errs on the wide side.
 */
final class PageWidth
{
    /** Between the margins of an A4 sheet on its side. */
    private const SHEET = 277.0;

    private const MARGINS = 20.0;

    private const PROPORTION = 1.41421356;

    /** One em of the cells, and the space either side of what is in one. */
    private const EM = 3.0;

    private const PADDING = 3.8;

    /** A word longer than this may be broken: a code, a digest, an address with nowhere to wrap. */
    private const LONGEST_WORD = 24;

    /** No page of a PDF may be wider, whatever is on it. */
    private const WIDEST = 5000.0;

    /** @var array<int, float> of the table being written */
    private array $columns = [];

    private float $widest = 0.0;

    /** @param  list<string>  $headers */
    public function table(array $headers): void
    {
        $this->close();
        $this->columns = array_map(static fn (string $header): float => 1.1 * self::longestWord($header), array_values($headers));
    }

    /** One cell, and whether it stays on one line whatever its length. */
    public function cell(int $column, string $value, bool $onOneLine): void
    {
        $this->columns[$column] = max($this->columns[$column] ?? 0.0, $onOneLine ? self::ems($value) : self::longestWord($value));
    }

    /** What the pages have to be told, or nothing where a sheet is wide enough. */
    public function style(string $language): string
    {
        $this->close();

        if ($this->widest <= self::SHEET) {
            return '';
        }

        $width = min(self::WIDEST, round($this->widest * 1.03 + self::MARGINS, 1));
        $height = round($width / self::PROPORTION, 1);
        $said = $language === 'ar'
            ? 'الجدول أعرض من ورقة A4. اطبعه ملائماً لحجم الصفحة.'
            : 'The table is wider than an A4 sheet. Print it fitted to the page.';

        return '<style>@page { size: '.$width.'mm '.$height.'mm; @bottom-right { content: "'.$said.'"; '
            .'font-family: "Noto Sans Arabic", "DejaVu Sans", sans-serif; font-size: 7.5pt; color: #5b6176; } }</style>';
    }

    /** The same text with somewhere to break in a word that has nowhere. Escaped here, a piece at a time. */
    public static function breakable(string $value): string
    {
        return implode('', array_map(
            static fn (string $piece): string => mb_strlen($piece) <= self::LONGEST_WORD
                ? e($piece)
                : implode('<wbr>', array_map(e(...), mb_str_split($piece, self::LONGEST_WORD))),
            preg_split('/(\s+)/u', $value, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$value],
        ));
    }

    private function close(): void
    {
        $this->widest = max($this->widest, array_sum(array_map(static fn (float $ems): float => $ems * self::EM + self::PADDING, $this->columns)));
        $this->columns = [];
    }

    private static function longestWord(string $value): float
    {
        $widest = 0.0;

        foreach (preg_split('/\s+/u', $value) ?: [] as $word) {
            $widest = max($widest, self::ems(mb_substr($word, 0, self::LONGEST_WORD)));
        }

        return $widest;
    }

    /** The width of a run of characters, by what kind each is. Measured on the widest font a server has. */
    private static function ems(string $value): float
    {
        $narrow = preg_match_all('/[.,:;|\'!\s]/u', $value) ?: 0;
        $wide = preg_match_all('/[A-Z%@&]/', $value) ?: 0;

        return $narrow * 0.34 + $wide * 0.8 + (mb_strlen($value) - $narrow - $wide) * 0.65;
    }
}
