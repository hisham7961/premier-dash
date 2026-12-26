<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Analytics\Support\CommercialBasis;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Delta;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\ResultRow;

/**
 * What a file says about the figures in it that nobody measured.
 *
 * A file outlives the screen it was taken from, and an estimate in it reads as a counted figure unless
 * the file says otherwise. The number stays a number, so a program can still read it: its state stands
 * in a column of its own beside it, and why it is an estimate stands above the rows.
 *
 * The column is there for a figure that may be an estimate somewhere in the file and for no other. A
 * file in which everything was measured has the columns it always had.
 *
 * The sentences are also what the assistant and a report on the screen say of the same figures.
 */
final class FigureStates
{
    /** The words the two clients use for the same three states. */
    private const WORDS = [
        Metric::OK => ['en' => 'Measured', 'ar' => 'مقاس'],
        Metric::ESTIMATED => ['en' => 'Estimate', 'ar' => 'تقدير'],
        Metric::UNAVAILABLE => ['en' => 'Not available', 'ar' => 'غير متاح'],
    ];

    /** The same three for a program, which is told them in one language whatever the file is in. */
    public const CODES = [
        Metric::OK => 'measured',
        Metric::ESTIMATED => 'estimated',
        Metric::UNAVAILABLE => 'unavailable',
    ];

    /**
     * @param  array<string, bool>  $told  by figure, whether its state has a column
     * @param  list<string>  $notes
     * @param  list<string>  $doubted  the figures a note is about
     */
    private function __construct(
        private readonly array $told,
        private readonly array $notes,
        private readonly array $doubted,
        private readonly bool $arabic,
    ) {}

    /**
     * For figures of one period, of which this is the first page.
     *
     * The columns are written before the rows further on are read. A total is worked out over all of
     * them, so a total that was measured has no estimate anywhere below it. One that could not be
     * worked out says nothing either way, and where rows are still to come the column stands.
     */
    public static function of(QueryResult $first, bool $moreRows, bool $arabic): self
    {
        $told = [];
        $notes = [];

        foreach ($first->metrics as $id) {
            $total = $first->totals[$id] ?? null;
            $marked = self::estimateAmong(array_map(static fn (ResultRow $row): ?Metric => $row->metrics[$id] ?? null, $first->rows));
            $told[$id] = $marked !== null || $total?->isEstimated() === true || ($moreRows && $total?->isAvailable() !== true);
            $notes[$id] = self::note($id, $total, $marked, $arabic, 'for this period', 'عن هذه الفترة');
        }

        $notes = array_filter($notes);

        return new self($told, self::eachReasonOnce(array_values($notes), $arabic), array_keys($notes), $arabic);
    }

    /**
     * For two periods side by side, with every row of the file here.
     *
     * @param  list<array<string, mixed>>  $rows  as `ComparisonEngine` pairs them
     * @param  array<string, Delta>  $totals
     * @param  list<string>  $metrics
     */
    public static function ofPairs(array $rows, array $totals, array $metrics, bool $arabic): self
    {
        $told = [];
        $notes = [];
        $doubted = [];

        foreach ($metrics as $id) {
            $sides = ['current' => null, 'comparison' => null];

            foreach (array_keys($sides) as $side) {
                $sides[$side] = self::estimateAmong(array_map(static fn (array $row): mixed => $row['metrics'][$id][$side] ?? null, $rows));
            }

            $total = $totals[$id] ?? null;
            $told[$id] = array_filter($sides) !== [] || self::estimateAmong([$total?->current, $total?->comparison]) !== null;
            $said = array_filter([
                self::note($id, $total?->current, $sides['current'], $arabic, 'for this period', 'عن هذه الفترة'),
                self::note($id, $total?->comparison, $sides['comparison'], $arabic, 'for the period it is compared with', 'عن فترة المقارنة'),
            ]);
            $notes = [...$notes, ...array_values($said)];

            if ($said !== []) {
                $doubted[] = $id;
            }
        }

        $notes = self::eachReasonOnce($notes, $arabic);

        if (in_array(true, $told, true)) {
            $notes[] = $arabic
                ? 'التغيّر المحسوب من تقدير هو تقدير أيضاً.'
                : 'A change worked out from an estimate is an estimate too.';
        }

        return new self($told, $notes, $doubted, $arabic);
    }

    /**
     * One figure as a program finds it: its digits, its state, and what it was estimated from or why
     * there is none.
     *
     * @return array{0: ?string, 1: string, 2: ?string}
     */
    public static function fields(?Metric $figure, bool $arabic): array
    {
        $locale = $arabic ? 'ar' : 'en';

        if ($figure === null || ! $figure->isAvailable()) {
            return [null, self::CODES[Metric::UNAVAILABLE], $figure?->explained()[$locale]];
        }

        return [$figure->decimal(), self::CODES[$figure->isEstimated() ? Metric::ESTIMATED : Metric::OK], $figure->basisIn($locale)];
    }

    /** The same figures where each brings its state with it and no column is needed. */
    public function withoutColumns(): self
    {
        return new self([], $this->notes, $this->doubted, $this->arabic);
    }

    public function told(string $metric): bool
    {
        return $this->told[$metric] ?? false;
    }

    /** What the column beside a figure is headed. */
    public function heading(string $figure): string
    {
        return $figure.($this->arabic ? ': مقاس أم تقدير' : ': measured or estimate');
    }

    /**
     * Figures as the cells they take: each of them, and then their state where it has a column.
     *
     * Where it has none the word goes into the cell. A bare number would say that it was measured.
     *
     * @return list<string>
     */
    public function cells(string $metric, ?Metric ...$figures): array
    {
        $told = $this->told($metric);
        $cells = array_map(fn (?Metric $figure): string => $this->cell($figure, ! $told), array_values($figures));

        return $told ? [...$cells, $this->state(...$figures)] : $cells;
    }

    /**
     * Why figures of this file are estimates or missing, a sentence to each.
     *
     * @return list<string>
     */
    public function notes(): array
    {
        return $this->notes;
    }

    /**
     * The figures those sentences are about, by their id.
     *
     * @return list<string>
     */
    public function doubted(): array
    {
        return $this->doubted;
    }

    /**
     * One figure as text.
     *
     * One that is not available writes why, never a nought and never a blank: in a spreadsheet both
     * read as "nothing sold", and one of them is wrong.
     */
    private function cell(?Metric $figure, bool $marked): string
    {
        if ($figure === null) {
            return '';
        }

        if (! $figure->isAvailable()) {
            return (string) $figure->explained()[$this->arabic ? 'ar' : 'en'];
        }

        return $figure->decimal().($marked && $figure->isEstimated() ? ' ('.($this->arabic ? 'تقدير' : 'estimate').')' : '');
    }

    private function state(?Metric ...$figures): string
    {
        $there = array_values(array_filter($figures));

        if ($there === []) {
            return '';
        }

        $state = match (true) {
            self::estimateAmong($there) !== null => Metric::ESTIMATED,
            array_filter($there, static fn (Metric $figure): bool => $figure->isAvailable()) !== [] => Metric::OK,
            default => Metric::UNAVAILABLE,
        };

        return self::WORDS[$state][$this->arabic ? 'ar' : 'en'];
    }

    /**
     * A reason that several figures share is told in full with the first of them. A reader who meets the same
     * three sentences under every figure stops reading at the second.
     *
     * @param  list<array{0: string, 1: string}>  $notes
     * @return list<string>
     */
    private static function eachReasonOnce(array $notes, bool $arabic): array
    {
        $told = [];

        return array_map(static function (array $note) use (&$told, $arabic): string {
            [$says, $why] = $note;
            $isTold = $why !== '' && in_array($why, $told, true);
            $told[] = $why;

            return trim($says.' '.($isTold ? ($arabic ? 'والسبب هو نفسه.' : 'The reason is the same.') : $why));
        }, $notes);
    }

    /**
     * What is said above the rows about one figure and why, or nothing where all of it was measured.
     *
     * @return array{0: string, 1: string}|null
     */
    private static function note(string $id, ?Metric $total, ?Metric $marked, bool $arabic, string $when, string $whenAr): ?array
    {
        $definition = MetricRegistry::get($id);
        $name = $arabic ? $definition->labelAr : $definition->label;
        $locale = $arabic ? 'ar' : 'en';

        if ($total?->isEstimated() === true) {
            return [$arabic ? "{$name}: تقدير {$whenAr}، لا رقم مقاس." : "{$name} is an estimate {$when} and not a measured figure.", (string) $total->basisIn($locale)];
        }

        $withheld = $total !== null && ! $total->isAvailable() && ($marked !== null || CommercialBasis::countedBehind($total) !== []);

        return match (true) {
            $withheld => [$arabic ? "{$name}: لا رقم للمجموع {$whenAr}." : "{$name} has no total {$when}.", (string) $total->explained()[$locale]],
            $marked !== null => [$arabic ? "{$name}: في الصفوف تقديرات {$whenAr}." : "{$name} holds estimates {$when}.", (string) $marked->basisIn($locale)],
            default => null,
        };
    }

    /** @param  list<mixed>  $figures */
    private static function estimateAmong(array $figures): ?Metric
    {
        foreach ($figures as $figure) {
            if ($figure instanceof Metric && $figure->isEstimated()) {
                return $figure;
            }
        }

        return null;
    }
}
