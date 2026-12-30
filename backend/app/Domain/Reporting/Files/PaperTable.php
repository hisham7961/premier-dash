<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Files;

use App\Domain\Intelligence\ValueType;
use App\Domain\Reporting\ReportWriter;
use App\Domain\Support\Figures;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Generator;

/**
 * The rows of a report as they stand on paper, and what its first sheet can lead with.
 *
 * Three things are read off the shape the report declares and none of them is worked out. The rows of one
 * company stand under its name, which the head of the table repeats on every sheet, where they come one after
 * another. A line of a statement with no account is a heading where it has no figure, and a total where it has
 * one. And where one column of money is in one currency, each row is drawn as long as it is large.
 *
 * Rows are written as they come. What only the last of them settles, the longest bar and the widths, is said to
 * the page after them.
 */
final class PaperTable
{
    /** Whose rows these are, or which part of a paper, where the first column says it. */
    private const WHOSE = ['company', 'entity', 'section', 'part'];

    /** Rows looked at before it is decided whether they are kept together by company. */
    private const LOOKED_AT = 40;

    /** More of them would be a table and no head. */
    private const LEADS = 4;

    /** A text longer than this is a sentence and stands under its row, over the whole width of the table. */
    private const SENTENCE = 70;

    /** What is told of a row goes with it to the next sheet up to this length, and over the edge of the sheet from there on. */
    private const LONG = 900;

    /** A name up to this long stands on one line, for it is what a row is found by. */
    private const NAME = 36;

    /** A column that says something of a row only where there is something to say. */
    private const REMARK = '/(^|_)(note|reason|remark)s?(_|$)/';

    /** A figure as it comes, with its currency behind it where each column of a table is in another one. */
    private const A_FIGURE = '/^([-+]?)(\d+)(\.\d+)?(%?)( [A-Z]{3})?$/';

    /** What the drawing takes of the sheet, of a hundred. */
    private const DRAWN = 18;

    /** A figure the platform worked out of what it has, with the word that says so. */
    private const ABOUT = '/^(about|نحو) (.+)$/u';

    /** The mark of a file: one word of so many signs, which nobody reads across a row. */
    private const A_MARK = '/^[0-9a-f]{40,}$/';

    /** From so many rows on, a column with nothing in any of them is named under the table. */
    private const ROWS = 3;

    /** @var array<string, array<string, array{figure: string, says: string}>> the totals of each company's statement, by what they are of */
    private array $comesTo = [];

    /** @var array<int, bool> whether a column of the table being written has said anything in its own place */
    private array $isSaid = [];

    /** @var (\Closure(list<string>, int): ?bool)|null whether a number among values of every kind is a sum of money */
    private ?\Closure $isASum = null;

    /** @var array{figure: string, says: string}|null */
    private ?array $longest = null;

    private ?BigDecimal $length = null;

    /** @var list<string> */
    private array $headers = [];

    /** @var array<string, array{figure: string, says: string}> the first figure of each part of a list of figures */
    private array $opens = [];

    /** @param  array<string, mixed>  $meta  with the `columns` and `column_types` of this table */
    public function __construct(private readonly PageWidth $width, private readonly array $meta, private readonly bool $isDrawn = true) {}

    /**
     * @param  resource  $handle
     * @param  list<string>  $headers
     * @param  Generator<int, list<string|int|null>>  $rows
     * @return int how many rows there were, printed or not
     */
    public function write($handle, array $headers, Generator $rows, int $atMost = PHP_INT_MAX): int
    {
        $headers = array_values($headers);
        $classes = self::classes((array) ($this->meta['column_types'] ?? []));
        $drawn = $this->drawnColumn();
        $money = array_search('currency', $this->keys(), true);
        $mixed = $money === false ? false : array_search('value', $this->keys(), true);
        $isStatement = in_array('account', $this->keys(), true) && in_array('line', $this->keys(), true);
        $first = $this->first($rows);
        $this->headers = $headers;
        $this->isSaid = [];

        // A column of values that is said to be text holds sums, counts and words. Where most of it are figures it is set as
        // one, and a number with no currency beside it keeps its digits as they came: it may be the number of somebody.
        if ($mixed !== false && ($classes[$mixed] ?? '') === '' && self::isMostlyFigures(array_column($first, $mixed))) {
            $classes[$mixed] = 'num';
        }

        // Estimates and shares that came as text, because a word or a sign stands with them, are figures all the same.
        foreach ($classes as $at => $class) {
            $classes[$at] = $class === '' && $at > 0 && self::areWorkedOut(array_column(array_map(array_values(...), $first), $at)) ? 'num' : $class;
        }

        $this->isASum = $mixed === false ? null : static fn (array $cells, int $index): ?bool => $index === $mixed && is_numeric($cells[$index]) ? ($cells[$money] ?? '') !== '' : null;

        $isOfFigures = ($this->keys()[0] ?? '') === 'figure' && in_array('value', $this->keys(), true);
        $isGrouped = in_array($this->keys()[0] ?? '', self::WHOSE, true) && self::isOfFew($first, $this->isPaper() ? 2 : 3);
        $this->width->table($headers);

        if ($drawn !== null) {
            $this->width->besides(self::DRAWN);
        }

        $count = 0;
        $whose = null;
        $part = null;

        foreach (self::again($first, $rows) as $row) {
            if (++$count > $atMost) {
                continue;
            }

            // As it is. On a printed page nothing is taken for a formula, and a mark against that would be read.
            // The hour of a day that has none is not said.
            $cells = array_map(static fn ($value): string => (string) preg_replace('/^(\d{4}-\d\d-\d\d) 00:00:00$/', '$1', Figures::plain((string) $value)), array_values($row));
            $cells = $this->shortened($cells);

            if ($count === 1 || ($isGrouped && $cells[0] !== $whose)) {
                fwrite($handle, ($count === 1 ? '' : '</tbody></table>').self::head($headers, $classes, $isGrouped ? $cells[0] : null, $drawn === null ? null : $headers[$drawn], ! $isStatement && ! $isOfFigures, $this->width->place()));
                $whose = $cells[0];
            }

            if ($isOfFigures) {
                [$of, $name] = [...array_reverse(explode(' — ', $cells[0], 2)), ''];
                [$of, $name] = $name === '' ? ['', $cells[0]] : [$name, $of];

                if ($of !== '' && $of !== $part) {
                    fwrite($handle, '<tr class="part"><td colspan="'.count($cells).'"><bdi>'.e($of).'</bdi></td></tr>');
                    $part = $of;
                }

                $this->open($of, $cells);
                $cells[0] = $name;
            }

            fwrite($handle, $this->row($cells, $classes, $isGrouped, $isStatement, $drawn));
        }

        if ($count === 0) {
            // One table alone tells by its columns what would have stood there; one of several says it in a line.
            fwrite($handle, $this->isDrawn ? self::head($headers, $classes, isInFives: false).'</tbody></table>'
                : '<p class="note">'.($this->isArabic() ? 'لا صفوف هنا.' : 'No rows here.').'</p>');

            return 0;
        }

        fwrite($handle, '</tbody></table>'.$this->shares($isGrouped, $drawn !== null, $count));

        return $count;
    }

    /** Whether these are the parts of one paper read from top to foot. How many lines it has is then no answer to anything. */
    public function isPaper(): bool
    {
        return in_array($this->keys()[0] ?? '', ['section', 'part', 'field'], true);
    }

    /** What the page is told once the last row is known. */
    public function style(): string
    {
        return $this->length === null ? '' : '<style>:root{--longest:'.$this->length.'}</style>';
    }

    /**
     * The figures this table comes down to: what the statement of each company ends with, or the longest row of
     * one that is drawn. Each stands in the table as well, and nothing is where there is none.
     *
     * @return list<array{figure: string, says: string}>
     */
    public function leads(): array
    {
        $common = $this->comesTo === [] ? null : array_key_last(array_intersect_key(...array_values($this->comesTo)));

        return match (true) {
            $common !== null => count($this->comesTo) > self::LEADS ? [] : array_values(array_column($this->comesTo, $common)),
            $this->opens !== [] => array_slice(array_values($this->opens), 0, self::LEADS),
            $this->longest !== null => [$this->longest],
            default => [],
        };
    }

    /**
     * The class for each column, from the report's own declared types.
     *
     * A figure belongs at the end of its column so decimal points line up and the digits stay the same width
     * between rows. A date must not break in half across two lines because a hyphen offered somewhere to wrap.
     * Neither is guessed from the text in the cell: the report declared what each column holds.
     *
     * @param  array<int|string, mixed>  $types
     * @return list<string>
     */
    public static function classes(array $types): array
    {
        return array_map(static fn (mixed $type): string => match ((string) $type) {
            ValueType::MONEY, ValueType::QUANTITY, ValueType::COUNT, ValueType::PERCENT, ValueType::DECIMAL => 'num',
            'date' => 'tight',
            default => '',
        }, array_values($types));
    }

    /**
     * @param  list<string>  $headers
     * @param  list<string>  $classes
     */
    public static function head(array $headers, array $classes, ?string $whose = null, ?string $drawn = null, bool $isInFives = true, int $place = 0): string
    {
        $cells = '';

        foreach ($headers as $index => $header) {
            if ($whose === null || $index > 0) {
                $cells .= '<th'.self::classed($classes[$index] ?? '').'><bdi>'.e($header).'</bdi></th>';
            }
        }

        return '<table class="t'.$place.($isInFives ? ' fives' : '').'">'
            .'<colgroup>'.str_repeat('<col>', count($headers) - (int) ($whose !== null) + (int) ($drawn !== null)).'</colgroup><thead>'
            .($whose === null ? '' : '<tr class="whose"><th colspan="'.(count($headers) - 1 + (int) ($drawn !== null)).'"><bdi>'.e($whose).'</bdi></th></tr>')
            .'<tr>'.$cells.($drawn === null ? '' : '<th class="drawn"><bdi>'.e($drawn).'</bdi></th>').'</tr></thead><tbody>';
    }

    /** A figure in three-digit groups, with what stands after the point and its currency quieter. The digits are those it came with. */
    public static function figure(string $value): string
    {
        if (preg_match(self::A_FIGURE, $value, $of) !== 1) {
            return e($value);
        }

        return $of[1].preg_replace('/\B(?=(\d{3})+$)/', ',', $of[2]).(($of[3] ?? '') === '' ? '' : '<i>'.$of[3].'</i>').($of[4] ?? '').(isset($of[5]) ? ' <i>'.trim($of[5]).'</i>' : '');
    }

    /**
     * One cell's content, kept in its own direction.
     *
     * An Arabic report is laid out right to left, and the text in a cell inherits that. A Latin company name then
     * has its full stop moved to the front — `.Medora Trading Co` — and, far worse, a negative figure has its
     * minus sign moved to the end: `-30.16` is printed as `30.16-`, which a reader takes for a different number.
     * Both are the bidirectional algorithm doing what it is specified to do to a neutral character in a paragraph
     * it does not know the direction of.
     *
     * So each cell says what it is. A figure is marked left to right outright, because a number has no strong
     * character to infer a direction from and the sign belongs on the left in both languages. Everything else is
     * isolated with the direction read from its own first strong character, which keeps an Arabic name Arabic and
     * a Latin one Latin in the same column.
     */
    public static function isolated(string $value, string $class): string
    {
        return match (true) {
            // The word before an estimate stands where the line begins, and the figure keeps its own direction.
            $class === 'num' && preg_match(self::ABOUT, $value, $of) === 1 => '<i>'.$of[1].'</i> <bdi dir="ltr">'.self::figure($of[2]).'</bdi>',
            $class === 'num' => '<bdi dir="ltr">'.self::figure($value).'</bdi>',
            // A number in a column of words is still a number, and may be a code.
            preg_match('/^[-+]?\d[\d,.]*%?$/', $value) === 1 => '<bdi dir="ltr">'.e($value).'</bdi>',
            default => '<bdi>'.PageWidth::breakable($value).'</bdi>',
        };
    }

    /**
     * @param  list<string>  $cells
     * @param  list<string>  $classes
     */
    private function row(array $cells, array $classes, bool $isGrouped, bool $isStatement, ?int $drawn): string
    {
        $is = $isStatement ? $this->kind($cells, $classes) : '';
        $out = '';
        $told = [];
        $length = 0;

        foreach ($cells as $index => $value) {
            $class = $classes[$index] ?? '';

            if ($index > 0 && (mb_strlen($value) > ($class === 'num' ? self::NAME : self::SENTENCE) || preg_match(self::A_MARK, $value) === 1)) {
                $sentence = $this->isArabic() ? ReportWriter::fenced(Figures::inSentence($value)) : PageWidth::breakable($value);
                // What is said of several columns of one row is said once, for all of them.
                $told[$sentence][] = '<bdi>'.e($this->headers[$index] ?? '').'</bdi>';
                $length += count($told[$sentence]) === 1 ? mb_strlen($value) : 0;
                $this->isSaid[$index] ??= false;
                $value = '';
            }

            if ($value !== '') {
                $this->isSaid[$index] = true;
            }

            // Why there is no figure is a sentence, and may take a second line.
            $class = match (true) {
                $class === 'num' && preg_match('/\pL{3}/u', $value) === 1 && preg_match(self::A_FIGURE, (string) preg_replace(self::ABOUT, '$2', $value)) !== 1 => '',
                $class === '' && preg_match('/^\d{4}-\d\d-\d\d( \d\d:\d\d)?$/', $value) === 1 => 'tight',
                default => $class,
            };
            $this->width->cell($index, $class === 'num' ? strip_tags(self::figure($value)) : $value, $class !== '' || ($index === 0 && ! $isGrouped && mb_strlen($value) <= self::NAME));

            if ($index > 0 || ! $isGrouped) {
                $mark = match (true) {
                    $class === 'num' && preg_match('/^[-+]?0(\.0+)?%?$/', $value) === 1 => 'num nil',
                    $class !== 'num' && $index === 0 => trim('first '.$class.(mb_strlen($value) <= self::NAME && preg_match('/^[-+]?\\d[\\d,.]*%?$/', $value) !== 1 ? ' whole' : '')),
                    default => $class,
                };
                // What stands on one line is given nowhere to break.
                $out .= '<td'.self::classed($mark).'>'.(str_ends_with($mark, 'whole') ? '<bdi>'.e($value).'</bdi>' : self::isolated($value, match ($this->isASum?->__invoke($cells, $index)) {
                    true => 'num', false => '', null => $class,
                })).'</td>';
            }
        }

        if ($is === 'sum') {
            $this->comeTo($cells, $isGrouped);
        }

        return '<tr'.self::classed(trim($is.($told === [] ? '' : ' led'))).'>'.$out.($drawn === null ? '' : $this->bar($cells, $drawn)).'</tr>'
            .($told === [] ? '' : '<tr class="told'.($length > self::LONG ? ' long' : '').'"><td colspan="'.(count($cells) - (int) $isGrouped + (int) ($drawn !== null)).'">'
                .implode('', array_map(fn (string $sentence, array $of): string => '<p><b>'.implode($this->isArabic() ? '، ' : ', ', $of).'</b> '.$sentence.'</p>', array_keys($told), $told)).'</td></tr>');
    }

    /**
     * A heading of a statement, a total, or a line like any other.
     *
     * @param  list<string>  $cells
     * @param  list<string>  $classes
     */
    private function kind(array $cells, array $classes): string
    {
        if ($cells[(int) array_search('account', $this->keys(), true)] !== '') {
            return '';
        }

        $figures = array_filter($cells, static fn (string $value, int $at): bool => ($classes[$at] ?? '') === 'num' && $value !== '', ARRAY_FILTER_USE_BOTH);
        $note = array_search('note', $this->keys(), true);

        return $figures !== [] ? 'sum' : ($note !== false && $cells[$note] !== '' ? '' : 'part');
    }

    /**
     * A total of a statement. The last that every company has is what it comes to: one that only the books of a
     * single company call for, such as what they are out by, stands in the table.
     *
     * @param  list<string>  $cells
     */
    private function comeTo(array $cells, bool $isGrouped): void
    {
        $said = array_combine(array_slice($this->keys(), 0, count($cells)), $cells);

        // The two sides of a trial balance come to the same, so one of them says it.
        $of = isset($said['amount']) ? 'amount' : 'debit';

        if (($said[$of] ?? '') !== '') {
            $whose = (string) ($said['company'] ?? '');
            unset($this->comesTo[$whose][$said['line']]);
            $this->comesTo[$whose][$said['line']] = [
                'figure' => self::figure($said[$of]).self::unit((string) ($said['currency'] ?? '')),
                'says' => ($isGrouped || $whose !== '' ? '<bdi>'.e($whose).'</bdi><br>' : '').'<bdi>'.e((string) $said['line']).'</bdi>'.($of === 'amount' ? '' : ($this->isArabic() ? '، ' : ', ').'<bdi>'.e($this->headers[(int) array_search($of, $this->keys(), true)] ?? '').'</bdi>'),
            ];
        }
    }

    /**
     * The first figure of each part of a list of figures: what was sold, what was earned, what came in.
     *
     * @param  list<string>  $cells
     */
    private function open(string $part, array $cells): void
    {
        $said = array_combine(array_slice($this->keys(), 0, count($cells)), $cells);

        if (preg_match('/\d/', $said['value'] ?? '') === 1 && ($part !== '' || $this->opens === [])) {
            $this->opens[$part] ??= [
                'figure' => self::figure($said['value']).self::unit((string) ($said['currency'] ?? '')),
                'says' => '<bdi>'.e($part === '' ? $said['figure'] : mb_substr($said['figure'], mb_strlen($part) + 3)).'</bdi>',
            ];
        }
    }

    /** How the columns of this table share the sheet. A company's name stands over them and has none. */
    private function shares(bool $isGrouped, bool $isDrawn, int $rows): string
    {
        $rest = $isDrawn ? 100 - self::DRAWN : 100;
        $rules = '';
        $table = '.t'.$this->width->place();
        $empty = [];

        // A column all of whose sentences stand under their rows, or a note nobody wrote, is a heading over nothing.
        foreach (array_keys($this->headers) as $at) {
            $isRemark = preg_match(self::REMARK, $this->keys()[$at] ?? '') === 1;
            $isEmpty = ! isset($this->isSaid[$at]) && ! $isRemark && $at > 0 && $rows >= self::ROWS && $this->headers[$at] !== '';
            $isLeft = ($this->isSaid[$at] ?? null) === false || (! isset($this->isSaid[$at]) && $isRemark) || $isEmpty;

            if ($isEmpty) {
                $empty[] = '<bdi>'.e($this->headers[$at]).'</bdi>';
            }

            if ($isLeft && $at > 0) {
                $this->width->leave($at);
                $child = ':nth-child('.($at + 1 - (int) $isGrouped).')';
                $rules .= $table.' col'.$child.','.$table.' tr:not(.told,.part,.whose)>'.$child.'{display:none}';
            }
        }

        $shares = array_slice($this->width->shares(), (int) $isGrouped);

        foreach ($shares as $at => $share) {
            $rules .= '.t'.$this->width->place().' col:nth-child('.($at + 1).'){width:'.round($share * $rest / max(1.0, array_sum($shares)), 2).'%}';
        }

        return '<style>'.$rules.($isDrawn ? '.t'.$this->width->place().' col:last-child{width:'.self::DRAWN.'%}' : '').'</style>'
            .($empty === [] ? '' : '<p class="note">'.($this->isArabic() ? 'لا شيء في أي صف: ' : 'Empty in every row: ').implode($this->isArabic() ? '، ' : ', ', $empty).'.</p>');
    }

    /**
     * A share worked out to twelve places is read to two; the workbook of the same report has all of them. One that
     * would then be nothing keeps its own.
     *
     * @param  list<string>  $cells
     * @return list<string>
     */
    private function shortened(array $cells): array
    {
        $types = array_values((array) ($this->meta['column_types'] ?? []));

        foreach ($cells as $at => $value) {
            if (preg_match('/^([-+]?\d+\.\d{3,})(%?)$/', $value, $of) === 1 && ($of[2] === '%' || ($types[$at] ?? '') === ValueType::PERCENT)) {
                $short = BigDecimal::of($of[1])->toScale(2, RoundingMode::HalfUp);
                $cells[$at] = $short->isZero() ? $value : $short.$of[2];
            }
        }

        return $cells;
    }

    /** @param  list<string>  $cells */
    private function bar(array $cells, int $drawn): string
    {
        $value = BigDecimal::of(is_numeric($cells[$drawn] ?? '') ? $cells[$drawn] : '0');
        $long = $value->abs();

        if ($long->isZero()) {
            return '<td class="drawn"></td>';
        }

        if ($this->length === null || $long->isGreaterThan($this->length)) {
            $this->length = $long;
            $this->longest = null;
        }

        if ($this->isCourse()) {
            $this->longest = [
                'figure' => self::figure($cells[$drawn]).self::unit((string) ($this->meta['currency'] ?? '')),
                'says' => e($this->isArabic() ? 'الرصيد في آخر الفترة الأخيرة' : 'Balance at the end of the last period').($this->isArabic() ? '، ' : ', ').'<bdi>'.e($cells[0]).'</bdi>',
            ];
        } elseif ($value->isPositive() && $this->longest === null && $long->isEqualTo($this->length)) {
            $name = implode($this->isArabic() ? '، ' : ', ', $this->names($cells));
            $this->longest = [
                'figure' => self::figure($cells[$drawn]).self::unit((string) ($this->meta['currency'] ?? '')),
                'says' => '<bdi>'.e($name).'</bdi>'.($this->isArabic() ? '، الأعلى هنا' : ', the highest here'),
            ];
        }

        return '<td class="drawn"><s'.($value->isNegative() ? ' class="less"' : '').' style="--of:'.$long.'"></s></td>';
    }

    /**
     * What a row is called: the words it begins with, or what stands beside its rank.
     *
     * @param  list<string>  $cells
     * @return list<string>
     */
    private function names(array $cells): array
    {
        $first = array_search('num', self::classes((array) $this->meta['column_types']), true);
        $names = $first === 0 ? array_slice($cells, 1, 1) : array_slice($cells, 0, max(1, (int) $first));

        return array_values(array_filter($names, static fn (string $one): bool => $one !== ''));
    }

    /** The first column of money, where all of it is in the one currency the file names and says the same thing. */
    private function drawnColumn(): ?int
    {
        if (! $this->isDrawn || ($this->meta['currency'] ?? '') === '' || preg_grep('/currency|unit|measure|figure|scenario/', $this->keys()) !== []) {
            return null;
        }

        if ($this->isCourse()) {
            return (int) array_search('closing', $this->keys(), true);
        }

        $at = array_search(ValueType::MONEY, array_values((array) ($this->meta['column_types'] ?? [])), true);

        return $at === false || $at === 0 ? null : (int) $at;
    }

    /** What is there at the end of each of several days: a row begins where the one before it ended. */
    private function isCourse(): bool
    {
        return array_diff(['bucket', 'opening', 'closing'], $this->keys()) === [];
    }

    /** @return list<string> */
    private function keys(): array
    {
        return array_values(array_map(strval(...), (array) ($this->meta['columns'] ?? [])));
    }

    private function isArabic(): bool
    {
        return ($this->meta['locale'] ?? 'en') === 'ar';
    }

    private static function unit(string $currency): string
    {
        return $currency === '' ? '' : ' <i>'.e($currency).'</i>';
    }

    private static function classed(string $class): string
    {
        return $class === '' ? '' : ' class="'.$class.'"';
    }

    /**
     * @param  Generator<int, list<string|int|null>>  $rows
     * @return list<list<string|int|null>>
     */
    private function first(Generator $rows): array
    {
        $first = [];

        while (count($first) < self::LOOKED_AT && $rows->valid()) {
            $first[] = $rows->current();
            $rows->next();
        }

        return $first;
    }

    /**
     * @param  list<list<string|int|null>>  $first
     * @param  Generator<int, list<string|int|null>>  $rest  what is left of it
     * @return Generator<int, list<string|int|null>>
     */
    private static function again(array $first, Generator $rest): Generator
    {
        foreach ($first as $row) {
            yield $row;
        }

        while ($rest->valid()) {
            yield $rest->current();
            $rest->next();
        }
    }

    /** @param  list<string|int|null>  $values */
    private static function isMostlyFigures(array $values): bool
    {
        $said = array_filter($values, static fn (string|int|null $one): bool => (string) $one !== '');

        return $said !== [] && count(array_filter($said, is_numeric(...))) * 4 >= count($said) * 3;
    }

    /** @param  list<string|int|null>  $values */
    private static function areWorkedOut(array $values): bool
    {
        $said = array_filter(array_map(strval(...), $values), static fn (string $one): bool => $one !== '' && mb_strlen($one) <= self::NAME);
        $figures = array_filter($said, static fn (string $one): bool => preg_match(self::ABOUT, $one) === 1 || str_ends_with($one, '%'));
        $all = array_filter($said, static fn (string $one): bool => preg_match(self::A_FIGURE, (string) preg_replace(self::ABOUT, '$2', $one)) === 1);

        return $figures !== [] && count($all) === count($said);
    }

    /**
     * Whether the first column names somebody for so many rows on end. The parts of a paper are short, and two rows make one.
     *
     * @param  list<list<string|int|null>>  $rows
     */
    private static function isOfFew(array $rows, int $rowsEach): bool
    {
        $changes = 1;

        for ($at = 1; $at < count($rows); $at++) {
            $changes += (int) (array_values($rows[$at])[0] !== array_values($rows[$at - 1])[0]);
        }

        return count($rows) >= $rowsEach * $changes;
    }
}
