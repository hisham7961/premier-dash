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
    private const SHEET = 273.0;

    /** And of one that stands upright: 186 there, and what the count of characters errs by. */
    private const UPRIGHT = 208.0;

    private const MARGINS = 24.0;

    private const PROPORTION = 1.41421356;

    /** A column is given no more room than this for a sentence, in ems. */
    private const LONG = 30.0;

    /** Up to so many ems a text is a word or two, and is not broken for the sake of a longer one. */
    private const SHORT = 9.0;

    /** What a short text takes of what the count of its characters says, which is measured on the widest font. */
    private const DRAWN = 0.8;

    /** One em of the cells, and the space either side of what is in one. */
    private const EM = 3.0;

    private const PADDING = 3.8;

    /** A word longer than this may be broken: a code, a digest, an address with nowhere to wrap. */
    private const LONGEST_WORD = 24;

    /** No page of a PDF may be wider, whatever is on it. */
    private const WIDEST = 5000.0;

    /** @var array<int, float> of the table being written */
    private array $columns = [];

    /** @var array<int, float> how long the longest text of each column is, on two lines where it may take them */
    private array $calm = [];

    /** @var array<int, float> how long the longest text of each column is, up to a measure */
    private array $long = [];

    private int $tables = 0;

    /** How much wider the sheet has to be for the drawing beside the columns. */
    private float $beside = 1.0;

    private float $widest = 0.0;

    /** What the widest of them would like to have. */
    private float $calmest = 0.0;

    /** @param  list<string>  $headers */
    public function table(array $headers): void
    {
        $this->close();
        $this->columns = array_map(static fn (string $header): float => 1.1 * self::longestWord($header), array_values($headers));
        $this->calm = $this->columns;
        // A heading may take three lines, and no more.
        $this->long = array_map(static fn (string $header, float $least): float => max($least, self::ems($header) / 2.6), array_values($headers), $this->columns);
        $this->tables++;
    }

    /** A drawing takes this share of the sheet, of a hundred, beside the columns of the table being written. */
    public function besides(int $drawing): void
    {
        $this->beside = 100 / (100 - $drawing);
    }

    /** The place of the table being written among those of the document. */
    public function place(): int
    {
        return $this->tables;
    }

    /**
     * How much of a sheet each column of the table being written is given, so that the names have what the long
     * headings of figures would take from them. Asked once its last row is written.
     *
     * @return list<float> of a hundred
     */
    public function shares(): array
    {
        $inMillimetres = static fn (float $ems): float => $ems * self::EM + self::PADDING;
        $wide = array_map($inMillimetres, array_values($this->long));
        $least = array_map($inMillimetres, array_values($this->columns));

        // Two or three short words that nearly every row has, such as a state, would take two lines in each of them. They keep
        // their own width, and what is missing is taken from the columns whose texts are long.
        $room = max(self::SHEET, $this->beside * array_sum($least) * 1.03) / $this->beside;
        $isShort = array_map(static fn (float $ems): bool => $ems <= self::SHORT, array_values($this->long));
        $ofShort = self::DRAWN * array_sum(array_filter($wide, static fn (int $at): bool => $isShort[$at], ARRAY_FILTER_USE_KEY));
        $ofLong = array_sum(array_filter($wide, static fn (int $at): bool => ! $isShort[$at], ARRAY_FILTER_USE_KEY));

        if (array_sum($wide) > $room && $ofLong > 0) {
            $left = max($room - $ofShort, array_sum(array_filter($least, static fn (int $at): bool => ! $isShort[$at], ARRAY_FILTER_USE_KEY)));
            $wide = array_map(static fn (float $one, float $atLeast, bool $keeps): float => $keeps ? $one * self::DRAWN : max($atLeast, $one * $left / $ofLong), $wide, $least, $isShort);
        }

        return array_map(static fn (float $one): float => round(100 * $one / max(1.0, array_sum($wide)), 2), $wide);
    }

    /** One cell, and whether it stays on one line whatever its length. */
    public function cell(int $column, string $value, bool $onOneLine): void
    {
        $this->columns[$column] = max($this->columns[$column] ?? 0.0, $onOneLine ? self::ems($value) : self::longestWord($value));
        $this->calm[$column] = max($this->calm[$column] ?? 0.0, $onOneLine ? self::ems($value) : self::ems($value) / 2);
        $this->long[$column] = max($this->long[$column] ?? 0.0, min(self::LONG, self::ems($value)));
    }

    /** A column of the table being written that is not printed after all. */
    public function leave(int $column): void
    {
        $this->columns[$column] = $this->calm[$column] = $this->long[$column] = -self::PADDING / self::EM;
    }

    /** Whether the table being written is wider than a sheet that lies, as far as it is known. */
    public function isWiderThanASheet(): bool
    {
        return $this->beside * array_sum(array_map(static fn (float $ems): float => $ems * self::EM + self::PADDING, $this->columns)) > self::SHEET;
    }

    /** The table being written is not printed after all. */
    public function forget(): void
    {
        $this->beside = 1.0;
        $this->columns = $this->calm = [];
    }

    /** Whether a sheet that stands upright holds every table, with no name on more than two lines. */
    public function isUpright(): bool
    {
        $this->close();

        return $this->calmest <= self::UPRIGHT;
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

        return '<style>@page { size: '.$width.'mm '.$height.'mm; } @page :first { @top-center { content: "'.$said.'"; direction: '.($language === 'ar' ? 'rtl' : 'ltr').'; font-weight: 600; } }</style>';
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
        $this->widest = max($this->widest, $this->beside * array_sum(array_map(static fn (float $ems): float => $ems * self::EM + self::PADDING, $this->columns)));
        $this->calmest = max($this->calmest, $this->widest, $this->beside * array_sum(array_map(static fn (float $ems): float => $ems * self::EM + self::PADDING, $this->calm)));
        $this->beside = 1.0;
        $this->columns = [];
        $this->calm = [];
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

        // A vowel mark stands over its letter and takes no room beside it.
        $over = preg_match_all('/\p{Mn}/u', $value) ?: 0;

        return $narrow * 0.34 + $wide * 0.8 + (mb_strlen($value) - $narrow - $wide - $over) * 0.65;
    }
}
