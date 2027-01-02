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
    /** Whose rows these are, which check found them or which part of a paper they are, where the first column says it. */
    private const WHOSE = ['company', 'entity', 'section', 'part', 'check'];

    /** Rows looked at before it is decided whether they are kept together by company. */
    private const LOOKED_AT = 40;

    /** More of them would be a table and no head. */
    private const LEADS = 4;

    /** A text longer than this is a sentence and stands under its row, over the whole width of the table. */
    private const SENTENCE = 70;

    /** A remark is made of few rows, so a sheet is not laid wide for one that is longer than this. */
    private const BRIEF = 48;

    /** What is told of a row goes with it to the next sheet up to this length, and over the edge of the sheet from there on. */
    private const LONG = 900;

    /** A name up to this long stands on one line, for it is what a row is found by. */
    private const NAME = 36;

    /** What every row says alike may be as long as the registered name of a company: said once, it takes one line over the table and no column. */
    private const SAID_ONCE = 60;

    /** A column that says something of a row only where there is something to say. */
    private const REMARK = '/(^|_)(note|reason|remark)s?(_|$)/';

    /** A figure as it comes, with its currency behind it where each column of a table is in another one. */
    private const A_FIGURE = '/^([-+]?)(\d+)(\.\d+)?(%?)( [A-Z]{3})?$/';

    /** A figure with three places and more, estimated or not, and the sign or the words of its unit. A currency is none. */
    private const A_LONG_ONE = '/^((?:about |نحو )?)([-+]?\d+\.\d{3,})(%| (?![A-Z]{3}$)\pL[\pL ]{2,20}|)$/u';

    /** What is said of a leading figure in so many letters stands beside its name. */
    private const BESIDE = 32;

    /** What the drawing takes of the sheet, of a hundred. */
    private const DRAWN = 18;

    /** A figure the platform worked out of what it has, with the word that says so. */
    private const ABOUT = '/^(about|نحو) (.+)$/u';

    /** The mark of a file: one word of so many signs, which nobody reads across a row. */
    private const A_MARK = '/^[0-9a-f]{40,}$/';

    /** From so many rows on, a column with nothing in any of them is named under the table. */
    private const ROWS = 3;

    /** So many of the first rows with one reason for a missing figure, and it is said once for all of them. */
    private const USUAL = 4;

    /** The room that is kept over a table for what all its rows say, which is known with the last of them. In bytes. */
    private const KEPT = 1500;

    /** And for how many each check found. */
    private const KEPT_FOR_CHECKS = 16000;

    /** @var array<string, array<string, array{figure: string, says: string}>> the totals of each company's statement, by what they are of */
    private array $comesTo = [];

    /** @var list<array{figure: string, says: string}> what a statement in parts comes down to */
    private array $whole = [];

    private bool $isWholeAlone = false;

    /** @var array{0: string, 1: array<string, list<string>>}|null the name of the row just read and what is said of it, where it has nothing else to say */
    private ?array $silent = null;

    /** @var array<int, bool> whether a column of the table being written has said anything in its own place */
    private array $isSaid = [];

    /** @var array<int, bool> whether a column is one of sentences, all of which stand under their rows */
    private array $isUnder = [];

    /** @var array<int, string|false> what every row of the table being written says in a column of words, false once one says something else */
    private array $alike = [];

    /** @var array{0: string, 1: string}|null the word that stands for most missing figures of the table, and why they are missing */
    private ?array $usual = null;

    private bool $isOfAStatement = false;

    /** Whether no account of a statement has a number, as in books that are typed here. Its totals are then known by their words alone. */
    private bool $isWithoutNumbers = false;

    /** @var (\Closure(list<string>, int): ?bool)|null whether a number among values of every kind is a sum of money */
    private ?\Closure $isASum = null;

    /** @var array{figure: string, says: string}|null */
    private ?array $longest = null;

    private ?BigDecimal $length = null;

    /** @var list<string> */
    private array $headers = [];

    /** @var array<string, array{figure: string, says: string}> the first figure of each part of a list of figures */
    private array $opens = [];

    /** @var array{figure: string, says: string, about?: string}|null what a view says first at a glance */
    private ?array $atAGlance = null;

    /** A code stands quiet under the name it belongs to, and not before it or in a column of its own: the column of the code, and those that may hold the name. */
    private const UNDER_THE_NAME = ['key' => ['label'], 'reference' => ['label', 'title']];

    /** The columns that say in a word or two how a row stands, and as many letters as stay on one line there. */
    private const HOW_IT_STANDS = ['state', 'status', 'quality', 'standing', 'result'];

    private const STANDS = 14;

    /** What a total of a statement is called. */
    private const A_TOTAL = '/^(Total|Net|Gross|Difference|إجمالي|الإجمالي|مجموع|المجموع|صافي|الفرق)(?!\pL)/u';

    /** What divides the rows of one company once more, and heads them then. */
    private const AREA = 'module';

    /** @var array<int, int>  The column of a code, and the one it stands under. */
    private array $tucked = [];

    /** The column that heads the rows within a company, where they come one area after the other. */
    private ?int $area = null;

    /** @param  array<string, mixed>  $meta  with the `columns` and `column_types` of this table */
    public function __construct(private readonly PageWidth $width, private readonly array $meta, private readonly bool $isDrawn = true, private readonly bool $leads = false) {}

    /**
     * @param  resource  $handle
     * @param  list<string>  $headers
     * @param  Generator<int, list<string|int|null>>  $rows
     * @return int how many rows there were, printed or not
     */
    public function write($handle, array $headers, Generator $rows, int $atMost = PHP_INT_MAX): int
    {
        $headers = array_values($headers);
        $types = array_values((array) ($this->meta['column_types'] ?? []));
        // A column of which nobody says what it holds is read as words.
        $classes = array_pad(self::classes($types), count($headers), '');
        $drawn = $this->drawnColumn();
        $money = array_search('currency', $this->keys(), true);
        $mixed = $money === false ? false : array_search('value', $this->keys(), true);
        $isStatement = in_array('account', $this->keys(), true) && in_array('line', $this->keys(), true);
        $first = $this->first($rows);
        $this->headers = $headers;
        $this->isSaid = [];
        $this->alike = [];
        $place = null;

        // Where most of a column are sentences the short ones stand under their rows as well, and nobody looks for them in two places.
        foreach ($headers as $at => $header) {
            $told = array_filter(array_map(static fn (array $row): string => (string) (array_values($row)[$at] ?? ''), $first), static fn (string $one): bool => $one !== '');
            $this->isUnder[$at] = $at > 0 && $header !== '' && $classes[$at] === '' && count(array_filter($told, static fn (string $one): bool => mb_strlen($one) > self::SENTENCE)) * 2 > count($told);
        }

        // A column of values that is said to be text holds sums, counts and words. Where most of it are figures it is set as
        // one, and a number with no currency beside it keeps its digits as they came: it may be the number of somebody.
        if ($mixed !== false && ($classes[$mixed] ?? '') === '' && self::isMostlyFigures(array_column($first, $mixed))) {
            $classes[$mixed] = 'num';
        }

        // Estimates, shares and sums that came as text, because a word, a sign or a currency stands with them, are figures all the same.
        foreach ($classes as $at => $class) {
            $of = array_column(array_map(array_values(...), $first), $at);
            $classes[$at] = $class === '' && $at > 0 && (self::areWorkedOut($of) || (($types[$at] ?? '') === 'number' && (self::isMostlyFigures($of) || self::isFiguresAndReasons($of)))) ? 'num' : $class;
        }

        if ($this->isDrawn && ($this->keys()[0] ?? '') === 'scenario' && $first !== [] && count($first) < self::ROWS * 2) {
            return $this->turned($handle, $headers, $first);
        }

        $this->isASum = $mixed === false ? null : static fn (array $cells, int $index): ?bool => $index === $mixed && is_numeric($cells[$index]) ? ($cells[$money] ?? '') !== '' : null;

        $isOfFigures = ($this->keys()[0] ?? '') === 'figure' && in_array('value', $this->keys(), true);
        $isInParts = $this->isInParts();
        // What each check found is read by the sentence that is true of it.
        $evidence = array_search('evidence', $this->keys(), true);
        $found = $this->isDrawn && $evidence !== false && array_slice($this->keys(), 0, 2) === ['check', 'note'] ? new FoundByCheck : null;

        // What it is seen by is short of one record and long of the next: it stands in one place for all of them.
        if ($found !== null) {
            $this->isUnder[$evidence] = true;
        }

        $isGrouped = $isInParts || $found !== null || (in_array($this->keys()[0] ?? '', self::WHOSE, true) && self::isOfFew($first, $this->isPaper() ? 2 : 3));
        $this->tucked = ! $isStatement && ! $isInParts ? $this->codes($classes, $first) : [];
        $this->area = match (true) {
            $found !== null => 1,
            $this->isDrawn && $isGrouped && ! $isInParts => $this->areaOf($first),
            default => null,
        };
        $this->width->table($headers);

        if ($drawn !== null) {
            $this->width->besides(self::DRAWN);
        }

        $hasRoom = ! $isStatement && ! $isOfFigures && ! $this->leads && (! $this->isPaper() || $isInParts);
        $this->usual = $hasRoom ? self::usual($first, $classes) : null;
        $this->isOfAStatement = $isStatement;
        $numbers = $isStatement ? (int) array_search('account', $this->keys(), true) : 0;
        $this->isWithoutNumbers = $isStatement && array_filter($first, static fn (array $row): bool => (string) (array_values($row)[$numbers] ?? '') !== '') === [];
        $count = 0;
        $whose = null;
        $part = null;
        $area = null;
        $silent = null;
        // A heading waits for what it heads.
        $held = '';

        $rows = self::again($first, $rows);

        foreach ($found?->ordered($rows) ?? $rows as $row) {
            if (++$count > $atMost) {
                continue;
            }

            // As it is. On a printed page nothing is taken for a formula, and a mark against that would be read.
            // The hour of a day that has none is not said.
            $cells = array_map(static fn ($value): string => (string) preg_replace('/^(\d{4}-\d\d-\d\d) 00:00:00$/', '$1', Figures::plain((string) $value)), array_values($row));
            $cells = $this->shortened($this->inWords($cells));

            if ($count === 1 && $hasRoom) {
                $place = (int) ftell($handle);
                fwrite($handle, str_repeat(' ', self::KEPT + ($found === null ? 0 : self::KEPT_FOR_CHECKS)));
            }

            if ($count === 1 || ($isGrouped && ! $isInParts && ($cells[0] !== $whose || ($found !== null && $cells[1] !== $area)))) {
                $isOfTheSame = $found !== null && $cells[0] === $whose;
                fwrite($handle, $this->silence($silent, count($cells) - (int) $isGrouped + (int) ($drawn !== null)).self::afterAll($held));
                $silent = null;
                $held = '';
                fwrite($handle, ($count === 1 ? '' : '</tbody></table>').self::head($headers, $classes, $isInParts ? '' : ($isGrouped ? $cells[0] : null), $drawn === null ? null : $headers[$drawn], ! $isStatement && ! $isOfFigures && ! $isInParts, $this->width->place(), $found === null ? null : $cells[1], $isOfTheSame, $isOfTheSame && $found->areFew()));
                $whose = $isInParts ? null : $cells[0];
                $area = $found === null ? null : $cells[1];
            }

            if ($this->area !== null && $cells[$this->area] !== $area) {
                fwrite($handle, $this->silence($silent, count($cells) - 1 + (int) ($drawn !== null)));
                $silent = null;
                $area = $cells[$this->area];
                fwrite($handle, '<tr class="part"><td colspan="'.(count($cells) - 1 + (int) ($drawn !== null)).'"><bdi>'.e($area).'</bdi></td></tr>');
            }

            if ($isInParts) {
                if ($cells[0] !== $whose) {
                    $whose = $cells[0];
                    fwrite($handle, '<tr class="part"><td colspan="'.(count($cells) - 1).'"><bdi>'.e($whose !== '' ? $whose : ($this->isArabic() ? 'الإجماليات' : 'Totals')).'</bdi></td></tr>');
                }

                $this->comeToTheWhole($cells);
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

            // A view that begins with nought leads with the first of its figures that is none.
            if ($this->leads && ($count === 1 || ($this->atAGlance !== null && preg_match('/[1-9]/', strip_tags($this->atAGlance['figure'])) !== 1))) {
                $this->openAtAGlance($cells);
            }

            $row = $this->row($cells, $classes, $isGrouped, $isStatement, $drawn);

            // Several rows after each other of which one sentence is all there is to say are named together over it.
            if ($this->silent !== null && $this->silent[1] === ($silent[1] ?? null)) {
                $silent[0][] = $this->silent[0];

                continue;
            }

            fwrite($handle, $this->silence($silent, count($cells) - (int) $isGrouped + (int) ($drawn !== null)));
            $silent = null;

            if ($this->silent !== null && $held === '' && ! $isOfFigures && ! $isInParts) {
                $silent = [[$this->silent[0]], $this->silent[1], $row];

                continue;
            }

            if (str_starts_with($row, '<tr class="part">')) {
                [$row, $held] = [$held, $row];
            } else {
                [$row, $held] = [$held.$row, ''];
            }

            fwrite($handle, $row);
        }

        fwrite($handle, $this->silence($silent, count($headers) - (int) $isGrouped + (int) ($drawn !== null)).self::afterAll($held));

        if ($count === 0) {
            // One table alone tells by its columns what would have stood there, in a line where no sheet is wide enough for
            // their headings; one of several says it in a line as well.
            fwrite($handle, match (true) {
                ! $this->isDrawn => '<p class="note">'.($this->isArabic() ? 'لا صفوف هنا.' : 'No rows here.').'</p>',
                $this->width->isWiderThanASheet() => '<p class="note">'.($this->isArabic() ? 'ما يُقال في كل صف: ' : 'What is said in each row: ').implode($this->isArabic() ? '، ' : ', ', array_map(static fn (string $header): string => '<bdi>'.e($header).'</bdi>', $headers)).'.</p>',
                default => self::head($headers, $classes, isInFives: false).'</tbody></table>',
            });

            if ($this->isDrawn && $this->width->isWiderThanASheet()) {
                $this->width->forget();
            }

            return 0;
        }

        $alike = $this->alike($place === null && ! $isStatement ? 0 : $count).$this->usually();
        $glance = (string) $found?->glance();
        $alike = (strlen($glance) > self::KEPT_FOR_CHECKS ? '' : $glance).$alike;
        fwrite($handle, '</tbody></table>'.$this->shares($isGrouped, $drawn !== null, $count));

        if ($place !== null && $alike !== '') {
            $end = (int) ftell($handle);
            fseek($handle, $place);
            fwrite($handle, $alike);
            fseek($handle, $end);
        }

        return $count;
    }

    /** Whether these are the parts of one paper read from top to foot. How many lines it has is then no answer to anything. */
    public function isPaper(): bool
    {
        return in_array($this->keys()[0] ?? '', ['section', 'part', 'field'], true);
    }

    /** A statement whose every line comes to a total: its parts head their lines within one table, and its totals are the last of them. */
    private function isInParts(): bool
    {
        return ($this->keys()[0] ?? '') === 'section' && in_array('total', $this->keys(), true);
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
            $this->whole !== [] => array_slice($this->whole, -self::LEADS),
            $common !== null => count($this->comesTo) > self::LEADS ? [] : array_values(array_column($this->comesTo, $common)),
            $this->opens !== [] => array_slice(array_values($this->opens), 0, self::LEADS),
            $this->longest !== null => [$this->longest],
            default => [],
        };
    }

    /** @return array{figure: string, says: string, about?: string}|null the figure a view leads with */
    public function atAGlance(): ?array
    {
        return $this->atAGlance;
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
     * @param  string|null  $sentence  what is true of every row of it, which stands over them
     * @param  bool  $isOfTheSame  more of what the table before it is of, so its name is quiet beside the sentence
     * @param  bool  $isBare  its columns are those of the table before it, and so few rows do not name them again
     */
    public static function head(array $headers, array $classes, ?string $whose = null, ?string $drawn = null, bool $isInFives = true, int $place = 0, ?string $sentence = null, bool $isOfTheSame = false, bool $isBare = false): string
    {
        $across = '<th colspan="'.(count($headers) - (int) ($whose !== null) + (int) ($drawn !== null)).'">';
        $cells = '';

        foreach ($headers as $index => $header) {
            if ($whose === null || $index > 0) {
                $cells .= '<th'.self::classed($classes[$index] ?? '').'><bdi>'.e($header).'</bdi></th>';
            }
        }

        return '<table class="t'.$place.($isInFives ? ' fives' : '').($isOfTheSame ? ' more' : '').($isBare ? ' few' : '').'">'
            .'<colgroup>'.str_repeat('<col>', count($headers) - (int) ($whose !== null) + (int) ($drawn !== null)).'</colgroup><thead>'
            .(($whose ?? '') === '' || $isOfTheSame ? '' : '<tr class="whose">'.$across.'<bdi>'.e($whose).'</bdi></th></tr>')
            .(($sentence ?? '') === '' ? '' : '<tr class="sentence">'.$across.($isOfTheSame ? '<small><bdi>'.e($whose).'</bdi></small>' : '').'<bdi>'.e($sentence).'</bdi></th></tr>')
            .($isBare ? '' : '<tr>'.$cells.($drawn === null ? '' : '<th class="drawn"><bdi>'.e($drawn).'</bdi></th>').'</tr>').'</thead><tbody>';
    }

    /** A figure in three-digit groups, with what stands after the point and its currency quieter. The digits are those it came with. */
    public static function figure(string $value): string
    {
        if (preg_match(self::A_FIGURE, self::ungrouped($value), $of) !== 1) {
            return e($value);
        }

        return $of[1].preg_replace('/\B(?=(\d{3})+$)/', ',', $of[2]).(($of[3] ?? '') === '' ? '' : '<i>'.$of[3].'</i>').($of[4] ?? '').(isset($of[5]) ? ' <i>'.trim($of[5]).'</i>' : '');
    }

    /** One figure and nothing else, estimated or not. It keeps its own place even where the rest of its column are sentences. */
    private static function isAFigure(string $value): bool
    {
        return preg_match(self::A_FIGURE, self::ungrouped((string) preg_replace(self::ABOUT, '$2', $value))) === 1;
    }

    /** A figure that came in groups of three, without them. Anything else is as it was. */
    private static function ungrouped(string $value): string
    {
        return (string) preg_replace_callback('/^[-+]?\d{1,3}(?:,\d{3})+(?!\d)/', static fn (array $of): string => str_replace(',', '', $of[0]), $value);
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
     * A few suppositions held against each other: a row for each figure and a column for each of them, for side by side
     * their figures need two metres of paper. What is measured begins each group of rows.
     *
     * @param  resource  $handle
     * @param  list<string>  $headers
     * @param  list<list<string|int|null>>  $rows
     */
    private function turned($handle, array $headers, array $rows): int
    {
        $keys = $this->keys();
        $rows = array_map(fn (array $row): array => $this->shortened(array_map(static fn ($value): string => (string) preg_replace('/^(\d{4}-\d\d-\d\d)\.\.(\d{4}-\d\d-\d\d)$/', '$1 – $2', Figures::plain((string) $value)), array_values($row))), $rows);
        $classes = ['', ...array_fill(0, count($rows), 'num')];
        $this->headers = ['', ...array_column($rows, 0)];
        $this->isUnder = [];
        $this->width->table($this->headers);
        fwrite($handle, str_replace('<table class="', '<table class="turned ', self::head($this->headers, $classes, isInFives: false, place: $this->width->place())));

        foreach (array_slice($headers, 1, null, true) as $at => $header) {
            $cells = [$header, ...array_column($rows, $at)];

            if (implode('', array_slice($cells, 1)) !== '' || preg_match(self::REMARK, $keys[$at] ?? '') !== 1) {
                $row = $this->row($cells, $classes, false, false, null);
                $isNew = preg_match('/_measured$|^break_even_revenue$|^cash_/', $keys[$at] ?? '') === 1;
                fwrite($handle, $isNew ? (string) preg_replace('/^<tr(?: class="([^"]*)")?>/', '<tr class="new $1">', $row) : $row);
            }
        }

        $this->alike = [];
        fwrite($handle, '</tbody></table>'.$this->shares(false, false, 1));

        return count($rows);
    }

    /** A line of a statement that heads nothing is said of what stands over it, and stays with it. */
    private static function afterAll(string $held): string
    {
        return $held === '' ? '' : '<tr class="last">'.mb_substr($held, mb_strlen('<tr class="part">'));
    }

    /**
     * A code whose words are known is read in them. A file for a program keeps it.
     *
     * @param  list<string>  $cells
     * @return list<string>
     */
    private function inWords(array $cells): array
    {
        foreach ((array) ($this->meta['words'] ?? []) as $key => $words) {
            $at = array_search($key, $this->keys(), true);

            if ($at !== false && isset($cells[$at])) {
                $cells[$at] = (string) ($words[$cells[$at]] ?? $cells[$at]);
            }
        }

        return $cells;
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
        $isShown = false;
        $codes = [];

        foreach ($this->tucked as $at => $name) {
            if (($cells[$at] ?? '') !== '') {
                $codes[$name] = '<small class="code"><bdi>'.PageWidth::breakable($cells[$at]).'</bdi></small>';
                $this->width->cell($name, $cells[$at], false);
            }
        }

        foreach ($cells as $index => $value) {
            $class = $classes[$index] ?? '';

            if (isset($this->tucked[$index]) || $index === $this->area) {
                $this->isSaid[$index] = false;
                $out .= '<td></td>';

                continue;
            }

            // The reason most of the missing figures have stands over the table, and its first words where the figure would.
            if ($class === 'num' && $this->usual !== null && $value === $this->usual[0].': '.$this->usual[1]) {
                $value = $this->usual[0];
            }

            if ($index > 0 && $value !== '' && ((($this->isUnder[$index] ?? false) && ! self::isAFigure($value)) || mb_strlen($value) > match (true) {
                $class === 'num' => self::NAME, preg_match(self::REMARK, $this->keys()[$index] ?? '') === 1 => self::BRIEF, default => self::SENTENCE,
            } || preg_match(self::A_MARK, $value) === 1)) {
                $value = SameButForTheDay::of($value, $this->isArabic());
                $sentence = $this->isArabic() ? ReportWriter::fenced(Figures::inSentence($value)) : PageWidth::breakable($value);
                // What is said of several columns of one row is said once, for all of them.
                // A line of a statement that is a sentence has no heading before it: it is the line.
                $told[$sentence][] = $isStatement && ($this->keys()[$index] ?? '') === 'line' ? '' : '<bdi>'.e($this->headers[$index] ?? '').'</bdi>';
                $length += count($told[$sentence]) === 1 ? mb_strlen($value) : 0;
                $this->isSaid[$index] ??= false;
                $value = '';
            }

            if ($value !== '') {
                $isShown = $isShown || $index > (int) $isGrouped;
                $this->isSaid[$index] = true;
            }

            // The headings of a statement name no currency, and that is no other one.
            if (($index > 0 || ! $isGrouped) && ! ($isStatement && $value === '')) {
                $this->alike[$index] = $class !== 'num' && mb_strlen($value) <= self::SAID_ONCE && ($this->alike[$index] ?? $value) === $value ? $value : false;
            }

            // Why there is no figure is a sentence, and may take a second line. It stands where the figure would.
            $isWhy = $class === 'num';
            $class = match (true) {
                $class === 'num' && preg_match('/\pL{3}/u', $value) === 1 && ! self::isAFigure($value) => '',
                $class === '' && preg_match('/^\d{4}-\d\d-\d\d( \d\d:\d\d)?$/', $value) === 1 => 'tight',
                // How a row stands is a word or two, and they stay beside each other.
                $class === '' && $value !== '' && mb_strlen($value) <= self::STANDS && in_array($this->keys()[$index] ?? '', self::HOW_IT_STANDS, true) => 'tight',
                default => $class,
            };
            $isWhy = $isWhy && $class === '';
            $this->width->cell($index, $class === 'num' ? strip_tags(self::figure($value)) : $value, $class !== '' || ($index === 0 && ! $isGrouped && mb_strlen($value) <= self::NAME));

            if ($index > 0 || ! $isGrouped) {
                $mark = match (true) {
                    $class === 'num' && preg_match('/^[-+]?0(\.0+)?%?$/', $value) === 1 => 'num nil',
                    $class !== 'num' && $index === 0 => trim('first '.$class.(mb_strlen($value) <= self::NAME && preg_match('/^[-+]?\\d[\\d,.]*%?$/', $value) !== 1 ? ' whole' : '')),
                    default => $isWhy ? 'why' : $class,
                };
                // What stands on one line is given nowhere to break.
                $out .= '<td'.self::classed($mark).'>'.(str_ends_with($mark, 'whole') ? '<bdi>'.e($value).'</bdi>' : self::isolated($value, match ($this->isASum?->__invoke($cells, $index)) {
                    // An estimate, a share and a sum are written alike in a column of every kind.
                    true => 'num', false => '', null => $class === '' && preg_match('/^(about|نحو) |%$|\d [A-Z]{3}$/u', $value) === 1 && self::isAFigure($value) ? 'num' : $class,
                })).($codes[$index] ?? '').'</td>';
            }
        }

        if ($is === 'sum') {
            $this->comeTo($cells, $isGrouped);
        }

        $name = $cells[array_find_key($cells, fn (string $one, int $at): bool => $at >= (int) $isGrouped && $at !== $this->area && ! isset($this->tucked[$at])) ?? 0] ?? '';
        $this->silent = $told !== [] && ! $isShown && $is === '' && $drawn === null && $name !== '' ? [$name, $told] : null;

        return '<tr'.self::classed(trim($is.($told === [] ? '' : ' led'))).'>'.$out.($drawn === null ? '' : $this->bar($cells, $drawn)).'</tr>'
            .($told === [] ? '' : '<tr class="told'.($length > self::LONG ? ' long' : '').'"><td colspan="'.(count($cells) - (int) $isGrouped + (int) ($drawn !== null)).'">'
                .implode('', array_map(fn (string $sentence, array $of): string => '<p>'.(array_filter($of) === [] ? '' : '<b>'.implode($this->isArabic() ? '، ' : ', ', array_filter($of)).'</b> ').$sentence.'</p>', array_keys($told), $told)).'</td></tr>');
    }

    /**
     * Rows that one sentence says everything of, under one line with all their names. A row alone stands as it is.
     *
     * @param  array{0: list<string>, 1: array<string, list<string>>, 2: string}|null  $silent  their names, what is said of them, and the first of them
     */
    private function silence(?array $silent, int $columns): string
    {
        if ($silent === null || count($silent[0]) === 1) {
            return $silent[2] ?? '';
        }

        return '<tr class="led"><td class="first" colspan="'.$columns.'">'.implode($this->isArabic() ? '، ' : ', ', array_map(static fn (string $name): string => '<bdi>'.e($name).'</bdi>', $silent[0])).'</td></tr>'
            .mb_substr($silent[2], (int) mb_strpos($silent[2], '<tr class="told'));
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

        if ($figures !== [] && $this->isWithoutNumbers && preg_match(self::A_TOTAL, $cells[(int) array_search('line', $this->keys(), true)]) !== 1) {
            return '';
        }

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
     * What a statement in parts comes down to: the totals that only the whole has, and where there is none the last.
     *
     * @param  list<string>  $cells
     */
    private function comeToTheWhole(array $cells): void
    {
        $said = array_combine(array_slice($this->keys(), 0, count($cells)), $cells);

        if ($said['section'] !== '' || $said['total'] === '') {
            return;
        }

        $isOfTheWhole = ($said['companies'] ?? '') === '';
        $this->whole = $isOfTheWhole && $this->isWholeAlone ? $this->whole : [];
        $this->isWholeAlone = $isOfTheWhole;
        $this->whole[] = [
            'figure' => self::figure($said['total']).self::unit((string) ($said['currency'] ?? '')),
            'says' => '<bdi>'.e((string) ($said['line'] ?? '')).'</bdi>',
        ];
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

    /**
     * The first figure of a view, where it is known: a sentence that says why there is none leads nothing.
     *
     * @param  list<string>  $cells
     */
    private function openAtAGlance(array $cells): void
    {
        $said = array_combine(array_slice($this->keys(), 0, count($cells)), $cells);
        [$about, $value] = preg_match(self::ABOUT, $said['value'] ?? '', $of) === 1 ? [$of[1], $of[2]] : ['', $said['value'] ?? ''];

        if (preg_match(self::A_FIGURE, self::ungrouped($value)) === 1 && ($this->atAGlance === null || preg_match('/[1-9]/', $value) === 1)) {
            // Of how many it is one stands with it. A sentence stays under its row.
            $more = $said['more'] ?? '';
            $whole = $more === '' || mb_strlen($more) > self::BESIDE ? '' : ($this->isArabic() ? '، ' : ', ').'<bdi>'.e($more).'</bdi>';
            $this->atAGlance = ['figure' => self::figure($value), 'says' => '<bdi>'.e($cells[0]).'</bdi>'.$whole, ...($about === '' ? [] : ['about' => e($about)])];
        }
    }

    /**
     * What every row says alike stands once over the table and takes no column of it: a sheet is as wide as what tells its rows apart.
     * Where there is no room for the line the columns stay.
     */
    private function alike(int $rows): string
    {
        // Of a statement nothing is taken but the currency the head of the file names.
        if ($this->isOfAStatement) {
            $named = $this->meta['currency'] ?? null;
            $this->alike = $named === null ? [] : array_filter($this->alike, fn (string|false $one, int $at): bool => $one === $named && ($this->keys()[$at] ?? '') === 'currency', ARRAY_FILTER_USE_BOTH);

            return '';
        }

        $this->alike = $rows < self::ROWS ? [] : array_filter($this->alike, fn (string|false $one, int $at): bool => $one !== false && $one !== '' && ($this->headers[$at] ?? '') !== '', ARRAY_FILTER_USE_BOTH);

        // The first column is what a row is found by. Where it says the same of all of them another one tells them apart, or it stays.
        if (isset($this->alike[0]) && array_filter(array_keys($this->headers), fn (int $at): bool => ! isset($this->alike[$at]) && ($this->isSaid[$at] ?? false)) === []) {
            unset($this->alike[0]);
        }

        if ($this->alike === []) {
            return '';
        }

        // The currency the head of the file names is not named a second time over its one table.
        $told = array_filter($this->alike, fn (string $one, int $at): bool => ($this->keys()[$at] ?? '') !== 'currency' || ! $this->isDrawn || $one !== ($this->meta['currency'] ?? null), ARRAY_FILTER_USE_BOTH);

        if ($told === []) {
            return '';
        }

        $said = array_map(fn (int $at, string $one): string => '<bdi>'.e($this->headers[$at]).'</bdi>: <b><bdi>'.e($one).'</bdi></b>', array_keys($told), $told);
        $line = '<p class="note">'.($this->isArabic() ? 'في كل صف: ' : 'On every row: ').implode($this->isArabic() ? '، ' : ', ', $said).'.</p>';

        if (strlen($line) + strlen($this->usually()) > self::KEPT) {
            $this->alike = [];

            return '';
        }

        return $line;
    }

    /** Why a figure is missing where the table says so and no more. */
    private function usually(): string
    {
        if ($this->usual === null) {
            return '';
        }

        [$word, $why] = $this->usual;

        return '<p class="note">'.($this->isArabic() ? 'حيث لا يُذكر إلا «'.e($word).'»: '.ReportWriter::fenced(Figures::inSentence($why)) : 'Where it says no more than “'.e($word).'”: '.PageWidth::breakable($why)).'</p>';
    }

    /**
     * What most of the missing figures of a table are missing for, where it is a word, two points and a sentence.
     *
     * @param  list<list<string|int|null>>  $rows
     * @param  list<string>  $classes
     * @return array{0: string, 1: string}|null
     */
    private static function usual(array $rows, array $classes): ?array
    {
        $said = [];

        foreach ($rows as $row) {
            $reasons = array_filter(array_values($row), static fn (mixed $one, int $at): bool => $at > 0 && ($classes[$at] ?? '') === 'num' && preg_match('/^\pL[\pL ]{2,19}: .{20,240}$/u', (string) $one) === 1, ARRAY_FILTER_USE_BOTH);

            foreach (array_unique($reasons) as $one) {
                $said[$one] = ($said[$one] ?? 0) + 1;
            }
        }

        arsort($said);
        $most = array_key_first($said);

        return $most === null || $said[$most] < self::USUAL ? null : explode(': ', (string) $most, 2);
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
            $isLeft = isset($this->alike[$at]) || ($this->isSaid[$at] ?? null) === false || (! isset($this->isSaid[$at]) && $isRemark) || $isEmpty;

            if ($isEmpty) {
                $empty[] = '<bdi>'.e($this->headers[$at]).'</bdi>';
            }

            if ($isLeft && ($at > 0 || isset($this->alike[0]) || isset($this->tucked[0]))) {
                $this->width->leave($at);
                $child = ':nth-child('.($at + 1 - (int) $isGrouped).')';
                // A cell over several columns is no cell of this one.
                $rules .= $table.' col'.$child.','.$table.' tr>'.$child.':not([colspan]){display:none}';
            }
        }

        if (isset($this->alike[0]) || isset($this->tucked[0])) {
            $next = array_find_key($this->headers, fn (string $header, int $at): bool => ! isset($this->alike[$at]) && ($this->isSaid[$at] ?? false));
            $rules .= $table.' td:nth-child('.($next + 1).'):not([colspan]){font-weight:600}';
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
     * would then be nothing keeps its own. The same holds of a figure in times, hours or days, and of one worked out where
     * things stand beside each other. An amount and a rate have a currency or nothing behind them and keep all they came with.
     *
     * @param  list<string>  $cells
     * @return list<string>
     */
    private function shortened(array $cells): array
    {
        $types = array_values((array) ($this->meta['column_types'] ?? []));

        foreach ($cells as $at => $value) {
            if (preg_match(self::A_LONG_ONE, $value, $of) === 1 && ($of[3] !== '' || ($types[$at] ?? '') === ValueType::PERCENT || (strlen($of[2]) - (int) strpos($of[2], '.') > 5 && str_starts_with($this->keys()[$at] ?? '', 'of_')))) {
                $short = BigDecimal::of($of[2])->toScale(2, RoundingMode::HalfUp);
                $cells[$at] = $short->isZero() ? $value : $of[1].$short.$of[3];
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

    /**
     * The codes that stand under a name here. One every row leaves out has nothing to stand there, and one that is the only thing
     * told of a row stays where it is.
     *
     * @param  list<string>  $classes
     * @param  list<list<string|int|null>>  $rows
     * @return array<int, int>
     */
    private function codes(array $classes, array $rows): array
    {
        $found = [];

        foreach (self::UNDER_THE_NAME as $code => $names) {
            $at = array_search($code, $this->keys(), true);
            $name = array_find(array_map(fn (string $one): int|false => array_search($one, $this->keys(), true), $names), static fn (int|false $one): bool => $one !== false);

            if ($at !== false && $name !== null && ($classes[$at] ?? '') === '' && array_filter($rows, static fn (array $row): bool => trim((string) (array_values($row)[$name] ?? '')) === '') === []) {
                $found[$at] = $name;
            }
        }

        return $found;
    }

    /** @param  list<list<string|int|null>>  $rows */
    private function areaOf(array $rows): ?int
    {
        $at = array_search(self::AREA, $this->keys(), true);

        if ($at === false || $at === 0 || count($this->keys()) < 5) {
            return null;
        }

        $turns = 0;

        foreach ($rows as $n => $row) {
            [$whose, $area] = [array_values($row)[0], array_values($row)[$at]];

            if (($area ?? '') === '') {
                return null;
            }

            $turns += (int) ($n === 0 || [$whose, $area] !== [array_values($rows[$n - 1])[0], array_values($rows[$n - 1])[$at]]);
        }

        return $turns * 3 <= count($rows) * 2 ? $at : null;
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

    /**
     * Figures, and where there is none a sentence that says why. The sentence stands under its row.
     *
     * @param  list<string|int|null>  $values
     */
    private static function isFiguresAndReasons(array $values): bool
    {
        $said = array_filter(array_map(strval(...), $values), static fn (string $one): bool => $one !== '');
        $figures = array_filter($said, is_numeric(...));

        return $figures !== [] && array_filter($said, static fn (string $one): bool => ! is_numeric($one) && mb_strlen($one) <= self::NAME) === [];
    }

    /** @param  list<string|int|null>  $values */
    private static function areWorkedOut(array $values): bool
    {
        $said = array_filter(array_map(strval(...), $values), static fn (string $one): bool => $one !== '' && mb_strlen($one) <= self::NAME);
        $figures = array_filter($said, static fn (string $one): bool => preg_match(self::ABOUT, $one) === 1 || preg_match('/%$|\d [A-Z]{3}$/', $one) === 1);
        $all = array_filter($said, static fn (string $one): bool => preg_match(self::A_FIGURE, self::ungrouped((string) preg_replace(self::ABOUT, '$2', $one))) === 1);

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
