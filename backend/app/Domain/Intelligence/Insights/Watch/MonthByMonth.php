<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Watch;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\HistoricalCoverage;
use App\Domain\Intelligence\Insights\AnswersNobody;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\HasLimits;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Reading;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Support\Figures;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * What the detectors of the guardians share: one question of the query engine, the same span before,
 * whole months in a row, and a finding whose sentences stand in `watch.php` of each language.
 *
 * They stand beside the detectors of the decision center and not among them, because they look at months
 * in a row and at members of a total, which that page would have to work out each time it is opened.
 */
abstract class MonthByMonth implements AnswersNobody, Detector, SaysWhatItCouldNotCompare
{
    use HasLimits;

    /** @var array<string, string> */
    protected const USUAL = [];

    /** @var list<string> */
    protected const SCALES = [];

    public function __construct(protected readonly QueryEngine $engine, protected readonly Reading $reading) {}

    public function usual(): array
    {
        return static::USUAL;
    }

    public function scales(): array
    {
        return static::SCALES;
    }

    protected function limit(string $name): BigDecimal
    {
        return BigDecimal::of($this->at($name));
    }

    /** @var array<string, true> */
    private array $notCompared = [];

    public function notCompared(): array
    {
        return array_map(strval(...), array_keys($this->notCompared));
    }

    /** What it came to in one of the two spans is not known. That is no fall, and no recovery either. */
    protected function couldNotCompare(string $subject): void
    {
        $this->notCompared[$subject] = true;
    }

    /** @param  array<string, mixed>  $query */
    protected function ask(array $query, MetricContext $context, ?User $user): QueryResult
    {
        return $this->engine->run(AnalyticsQuery::asked($query, $user, $context), $context);
    }

    /**
     * Each member of a dimension with what it came to, largest first.
     *
     * @param  list<string>  $metrics
     * @return array{members: array<string, array{label: string, of: array<string, ?BigDecimal>}>, all: bool}
     */
    protected function members(array $metrics, string $dimension, MetricContext $context, ?User $user, int $limit = AnalyticsQuery::MAX_LIMIT): array
    {
        $result = $this->ask(['metrics' => $metrics, 'dimensions' => [$dimension], 'sort' => $metrics[0], 'direction' => 'desc', 'limit' => $limit, 'totals' => false], $context, $user);
        $members = [];

        foreach ($result->rows as $row) {
            $key = $row->keys[$dimension] ?? null;

            if ($key !== null) {
                $members[(string) $key] = [
                    'label' => (string) ($row->labels[$dimension] ?? $key),
                    'of' => array_map(fn (mixed $one): ?BigDecimal => $one instanceof Metric ? $this->reading->amount($one) : null, $row->metrics),
                ];
            }
        }

        return ['members' => $members, 'all' => $result->totalGroups <= $limit];
    }

    /**
     * Whole months up to the end of the days asked for, oldest first, as far back as every one is known.
     *
     * @return array<string, BigDecimal> the first day of the month and what it came to
     */
    protected function months(string $metric, int $count, MetricContext $context, ?User $user): array
    {
        $found = [];

        foreach ($this->ask(['metrics' => [$metric], 'grain' => 'month', 'limit' => $count + 1, 'totals' => false], $context->withRange(self::monthsUntil($context, $count)), $user)->rows as $row) {
            $value = $row->metrics[$metric] ?? null;
            $found[substr((string) $row->bucket, 0, 10)] = $value instanceof Metric ? $this->reading->amount($value) : null;
        }

        krsort($found);
        $run = [];
        $readFrom = HistoricalCoverage::importedFrom([MetricRegistry::get($metric)->source], $context)?->toDateString() ?? '';

        foreach ($found as $month => $value) {
            // A month that was read in part holds less than was sold, and nothing in its sum says so.
            if ($value === null || $month < $readFrom) {
                break;
            }

            $run[$month] = $value;
        }

        return array_reverse($run, true);
    }

    /**
     * As many whole months as the days asked for come to, and as many before them.
     *
     * Wages, rent and depreciation are posted once a month. Thirty days hold two month-ends or none, so what
     * the ledger says is laid beside itself by the month and not by the day.
     *
     * @return array{0: DateRange, 1: DateRange}
     */
    public static function monthsBeside(MetricContext $context): array
    {
        $count = max(1, intdiv($context->range->days() + 15, 30));
        $all = self::monthsUntil($context, 2 * $count);
        $half = CarbonImmutable::parse($all->startDate(), BusinessTime::zone())->addMonthsNoOverflow($count);

        return [DateRange::of($half, CarbonImmutable::parse($all->endDate(), BusinessTime::zone())), DateRange::of(CarbonImmutable::parse($all->startDate(), BusinessTime::zone()), $half->subDay())];
    }

    /** The last whole months that ended by the last day asked for. */
    public static function monthsUntil(MetricContext $context, int $count): DateRange
    {
        $last = CarbonImmutable::parse($context->range->endDate(), BusinessTime::zone());
        $end = $last->isSameDay($last->endOfMonth()) ? $last->startOfDay() : $last->startOfMonth()->subDay()->startOfDay();

        return DateRange::of($end->startOfMonth()->subMonths($count - 1), $end);
    }

    /**
     * How many of the last steps went the same way, and how far that came.
     *
     * @param  array<string, BigDecimal>  $months
     * @return array{steps: int, from: string, to: string, first: BigDecimal, last: BigDecimal}|null null where the last step went the other way
     */
    protected static function run(array $months, bool $down): ?array
    {
        $keys = array_keys($months);
        $at = count($keys) - 1;
        $steps = 0;

        while ($at > 0 && $months[$keys[$at]]->compareTo($months[$keys[$at - 1]]) === ($down ? -1 : 1)) {
            $at--;
            $steps++;
        }

        return $steps === 0 ? null : ['steps' => $steps, 'from' => $keys[$at], 'to' => end($keys), 'first' => $months[$keys[$at]], 'last' => end($months)];
    }

    /** A part of a whole, out of a hundred, or null where there is no whole. */
    protected static function share(?BigDecimal $part, ?BigDecimal $whole): ?BigDecimal
    {
        return $part === null || $whole === null || ! $whole->isPositive() ? null : $part->multipliedBy(100)->dividedBy($whole, 6, RoundingMode::HalfUp);
    }

    /** @param  array<array-key, ?BigDecimal>  $amounts */
    protected static function sum(array $amounts): BigDecimal
    {
        return array_reduce($amounts, static fn (BigDecimal $sum, ?BigDecimal $one): BigDecimal => $one === null ? $sum : $sum->plus($one), BigDecimal::zero());
    }

    protected static function plain(BigDecimal $number, int $scale = 1): string
    {
        return (string) $number->toScale($scale, RoundingMode::HalfUp);
    }

    /**
     * A finding, with its sentences out of `watch.<key>`: title, body, method and what to look at first.
     *
     * @param  array<string, string|array{en: string, ar: string}>  $with  what stands in the sentences. Names go in `names`
     * @param  array<string, mixed>  $figures
     * @param  array<string, string>  $names  names of members, set apart in an Arabic sentence
     * @param  list<array{kind: string, id: int|string, name: string}>  $named
     * @param  array{route: string, query?: array<string, mixed>}|null  $where
     */
    protected function found(
        MetricContext $context,
        string $severity,
        array $with,
        array $figures,
        BigDecimal $weight,
        string $direction = Insight::DOWN,
        ?string $subject = null,
        array $names = [],
        array $named = [],
        ?array $where = null,
        ?DateRange $over = null,
        ?string $words = null,
    ): Insight {
        $words ??= $this->key();
        $over ??= $context->range;
        $with += ['from' => $over->startDate(), 'to' => $over->endDate()];
        $say = static function (string $line) use ($words, $with, $names): array {
            $in = static fn (string $locale): string => (string) __("watch.{$words}.{$line}", [
                ...array_map(static fn (string|array $one): string => is_array($one) ? $one[$locale] : ($locale === 'ar' ? Figures::inline($one) : $one), $with),
                ...array_map(static fn (string $name): string => $locale === 'ar' ? Figures::name($name) : $name, $names),
            ], $locale);

            return ['en' => $in('en'), 'ar' => $in('ar')];
        };

        return new Insight(
            kind: $this->key(), severity: $severity, title: $say('title'), body: $say('body'), figures: $figures, where: $where,
            method: $say('method'), direction: $direction, companyIds: $context->companyIds, weight: $weight->toFloat(), subject: $subject,
            period: ['start' => $over->startDate(), 'end' => $over->endDate()], action: $say('action'), named: $named,
        );
    }

    /** More members than one answer holds: what is left out would read as lost. */
    protected static function tooMany(): Unavailable
    {
        return new Unavailable(Unavailable::METRIC_UNAVAILABLE, ['en' => (string) __('watch.too_many', [], 'en'), 'ar' => (string) __('watch.too_many', [], 'ar')]);
    }

    /** For a question that is asked of the whole, and answers nothing of the parts that are known. */
    protected static function partlyKnown(): Unavailable
    {
        return new Unavailable(Unavailable::METRIC_UNAVAILABLE, ['en' => (string) __('watch.partly_known', [], 'en'), 'ar' => (string) __('watch.partly_known', [], 'ar')]);
    }

    /** @return list<string> */
    protected static function andAlso(string ...$permissions): array
    {
        return array_values(array_unique(array_merge([], ...array_map(Permissions::figuresNeed(...), $permissions))));
    }
}
