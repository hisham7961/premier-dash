<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Watch;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Insights\Reading;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\ValueType;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * What else moved in the same days, for and against a finding.
 *
 * Two figures that moved together are not cause and effect, so nothing here is called a cause. A figure
 * that should have moved with the finding and did not is told as loudly as one that did, and what would
 * look the same without anything being wrong is asked for by name: a season, one large day, a return of
 * goods.
 */
final readonly class WhyItMoved
{
    public const SALES = 'sales';

    public const MARGIN = 'margin';

    public const CUSTOMERS = 'customers';

    public const COSTS = 'costs';

    public const CASH = 'cash';

    public const STOCK = 'stock';

    public const SUPPLY = 'supply';

    public const DELIVERY = 'delivery';

    public const GROWTH = 'growth';

    /** Of a hundred of the days before, on one day: without it there would have been less to fall from. */
    private const ONE_LARGE_DAY = '40';

    /**
     * What is asked beside each kind of finding: the figure, the way it moves where it speaks for the
     * finding, how far it has to move to say anything, and what it is then.
     */
    private const ASKS = [
        self::SALES => [
            ['order_count', 'down', '5', Clue::SUPPORTS], ['average_order_value', 'down', '5', Clue::SUPPORTS],
            ['discount_rate', 'up', '1', Clue::SUPPORTS], ['customer_count', 'down', '5', Clue::SUPPORTS],
            ['invoiced_revenue', 'down', '5', Clue::SUPPORTS], ['returned_value', 'up', '10', Clue::ALTERNATIVE],
        ],
        self::GROWTH => [
            ['order_count', 'up', '5', Clue::SUPPORTS], ['customer_count', 'up', '5', Clue::SUPPORTS],
            ['discount_rate', 'up', '1', Clue::ALTERNATIVE], ['invoiced_revenue', 'up', '5', Clue::SUPPORTS],
        ],
        self::MARGIN => [
            ['discount_rate', 'up', '1', Clue::SUPPORTS], ['average_selling_price', 'down', '3', Clue::SUPPORTS],
            ['cost_of_sales', 'up', '5', Clue::SUPPORTS], ['revenue', 'up', '5', Clue::ALTERNATIVE],
        ],
        self::CUSTOMERS => [
            ['customer_count', 'down', '5', Clue::SUPPORTS], ['order_count', 'down', '5', Clue::SUPPORTS],
            ['delivery_on_time_rate', 'down', '5', Clue::SUPPORTS], ['returned_value', 'up', '10', Clue::SUPPORTS],
            ['revenue_per_customer', 'up', '5', Clue::ALTERNATIVE],
        ],
        self::COSTS => [
            ['expense_entry_count', 'up', '10', Clue::SUPPORTS], ['revenue', 'up', '5', Clue::ALTERNATIVE],
            ['unclassified_expenses', 'up', '10', Clue::ALTERNATIVE],
        ],
        self::CASH => [
            ['collections', 'down', '5', Clue::SUPPORTS], ['purchase_total', 'up', '5', Clue::SUPPORTS],
            ['operating_expenses', 'up', '5', Clue::SUPPORTS], ['invoiced_revenue', 'down', '5', Clue::ALTERNATIVE],
        ],
        self::STOCK => [
            ['qty_ordered', 'up', '5', Clue::SUPPORTS], ['receipt_on_time_rate', 'down', '5', Clue::SUPPORTS],
            ['purchase_order_count', 'down', '10', Clue::SUPPORTS],
        ],
        self::SUPPLY => [
            ['receipt_on_time_rate', 'down', '5', Clue::SUPPORTS], ['purchase_order_count', 'up', '20', Clue::ALTERNATIVE],
        ],
        self::DELIVERY => [
            ['deliveries_due', 'up', '10', Clue::SUPPORTS], ['receipt_on_time_rate', 'down', '5', Clue::SUPPORTS],
        ],
    ];

    /** What a season and one large day are asked of, and the way the finding went. */
    private const MAIN = [
        self::SALES => ['revenue', 'down'], self::GROWTH => ['revenue', 'up'], self::CUSTOMERS => ['revenue', 'down'],
        self::COSTS => ['operating_expenses', 'up'], self::CASH => ['collections', 'down'], self::STOCK => ['qty_ordered', 'up'],
    ];

    public function __construct(private QueryEngine $engine, private Reading $reading) {}

    /** @return list<string> the figures one kind of finding is laid beside */
    public static function figuresOf(string $kind): array
    {
        return array_values(array_unique([...array_column(self::ASKS[$kind] ?? [], 0), ...isset(self::MAIN[$kind]) ? [self::MAIN[$kind][0]] : []]));
    }

    /** The figure a finding of this kind is about, for whoever shows how it went over the months. */
    public static function mainOf(string $kind): ?string
    {
        return self::MAIN[$kind][0] ?? [self::MARGIN => 'margin_percent', self::SUPPLY => 'receipt_on_time_rate', self::DELIVERY => 'delivery_on_time_rate'][$kind] ?? null;
    }

    /** @return array<string, string> each figure that is laid beside such a finding, and the source it is read from */
    public static function readFrom(string $kind): array
    {
        $figures = array_column(self::ASKS[$kind] ?? [], 0);

        return array_combine($figures, array_map(static fn (string $one): string => MetricRegistry::get($one)->source, $figures));
    }

    /**
     * @param  list<string>  $notRead  figures whose books were not read well enough: nothing is concluded from them
     * @return list<Clue>
     */
    public function clues(string $kind, MetricContext $context, array $notRead = []): array
    {
        $clues = array_map(fn (array $ask): Clue => in_array($ask[0], $notRead, true)
            ? self::notRead($ask[0], ...self::spans($kind, $ask[0], $context))
            : $this->clue(self::spans($kind, $ask[0], $context), $context, ...$ask), self::ASKS[$kind] ?? []);

        if (isset(self::MAIN[$kind]) && ! in_array(self::MAIN[$kind][0], $notRead, true)) {
            $clues = [...$clues, ...array_filter([$this->season(self::spans($kind, self::MAIN[$kind][0], $context), $context, ...self::MAIN[$kind]), $this->oneLargeDay(self::spans($kind, self::MAIN[$kind][0], $context), $context, ...self::MAIN[$kind])])];
        }

        return $clues;
    }

    /**
     * The days of the finding and the days before them. What the ledger holds is posted by the month, and so
     * is laid beside itself by the month, with whatever else stands beside a finding about costs.
     *
     * @return array{0: DateRange, 1: DateRange}
     */
    private static function spans(string $kind, string $metric, MetricContext $context): array
    {
        return $kind === self::COSTS || self::isPostedByTheMonth($metric) ? MonthByMonth::monthsBeside($context) : [$context->range, $context->range->previous()];
    }

    /** Wages, rent and depreciation come once a month, so any thirty days hold none, one or two of them. */
    public static function isPostedByTheMonth(string $metric): bool
    {
        return in_array(MetricRegistry::get($metric)->source, [FactSource::OPERATING_EXPENSE_LINES, FactSource::INCOME_LINES, FactSource::RESULT_LINES], true);
    }

    private static function notRead(string $metric, DateRange $days, DateRange $daysBefore): Clue
    {
        $unknown = Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE);

        return new Clue($metric, Clue::UNKNOWN, $metric, $unknown, $unknown, null, MetricRegistry::get($metric)->valueType === ValueType::PERCENT, $days, $daysBefore);
    }

    /** @param  array{0: DateRange, 1: DateRange}  $spans */
    private function clue(array $spans, MetricContext $context, string $metric, string $way, string $least, string $role): Clue
    {
        [$now, $before] = array_map(fn (DateRange $days): Metric => $this->reading->total($metric, $context->withRange($days), null), $spans);
        [$change, $inPoints] = $this->change($metric, $now, $before);

        return new Clue($metric, match (true) {
            $change === null => Clue::UNKNOWN,
            $change->abs()->isLessThan($least) => Clue::STILL,
            $change->isPositive() === ($way === 'up') => $role,
            $role === Clue::ALTERNATIVE => Clue::STILL,
            default => Clue::CONTRADICTS,
        }, $metric, $now, $before, self::text($change), $inPoints, ...$spans);
    }

    /**
     * The same days a year ago, against the days before them: what a season does each year is no news.
     *
     * @param  array{0: DateRange, 1: DateRange}  $spans
     */
    private function season(array $spans, MetricContext $context, string $metric, string $way): ?Clue
    {
        $back = static fn (string $day): string => CarbonImmutable::parse($day)->subYearNoOverflow()->toDateString();
        $aYearAgo = DateRange::of($back($spans[0]->startDate()), $back($spans[0]->endDate()));
        $daysBefore = self::isPostedByTheMonth($metric) ? DateRange::of($back($spans[1]->startDate()), CarbonImmutable::parse($aYearAgo->startDate())->subDay()->toDateString()) : $aYearAgo->previous();
        [$now, $before] = [$this->reading->total($metric, $context->withRange($aYearAgo), null), $this->reading->total($metric, $context->withRange($daysBefore), null)];
        [$change, $inPoints] = $this->change($metric, $now, $before);

        return $change === null || $change->abs()->isLessThan('10') || $change->isPositive() !== ($way === 'up') ? null
            : new Clue('season', Clue::ALTERNATIVE, $metric, $now, $before, self::text($change), $inPoints, $aYearAgo, $daysBefore);
    }

    /**
     * One day that made the span it stands in, so that the other span looks small beside it, or large.
     *
     * @param  array{0: DateRange, 1: DateRange}  $spans
     */
    private function oneLargeDay(array $spans, MetricContext $context, string $metric, string $way): ?Clue
    {
        [$span, $other] = $way === 'up' ? $spans : array_reverse($spans);
        $total = $this->reading->total($metric, $context->withRange($span), null);
        $sum = $this->reading->amount($total);

        if ($sum === null || ! $sum->isPositive() || $span->days() < 7) {
            return null;
        }

        $largest = $this->largestDay($metric, $span, $context);
        $share = $largest === null ? null : $largest[1]->multipliedBy(100)->dividedBy($sum, 2, RoundingMode::HalfUp);

        if ($share === null || $share->isLessThan(self::ONE_LARGE_DAY)) {
            return null;
        }

        // The day the wages are posted is the largest of every month, and explains no difference between two.
        $usual = self::isPostedByTheMonth($metric) ? $this->largestDay($metric, $other, $context) : null;

        return $usual !== null && $usual[1]->multipliedBy(2)->isGreaterThan($largest[1]) ? null
            : new Clue('one_large_day', Clue::ALTERNATIVE, $metric, $largest[0], $total, self::text($share), false, DateRange::of($largest[2], $largest[2]), $span);
    }

    /** @return array{0: Metric, 1: BigDecimal, 2: string}|null the figure, its amount and its day */
    private function largestDay(string $metric, DateRange $span, MetricContext $context): ?array
    {
        $over = $context->withRange($span);
        $largest = null;

        foreach ($this->engine->run(AnalyticsQuery::asked(['metrics' => [$metric], 'grain' => 'day', 'limit' => $span->days() + 1, 'totals' => false], null, $over), $over)->rows as $day) {
            $value = $day->metrics[$metric] ?? null;
            $amount = $value instanceof Metric ? $this->reading->amount($value) : null;

            if ($amount !== null && ($largest === null || $amount->isGreaterThan($largest[1]))) {
                $largest = [$value, $amount, substr((string) $day->bucket, 0, 10)];
            }
        }

        return $largest;
    }

    /** @return array{0: BigDecimal|null, 1: bool} */
    private function change(string $metric, Metric $now, Metric $before): array
    {
        $inPoints = MetricRegistry::get($metric)->valueType === ValueType::PERCENT;
        [$is, $was] = [$this->reading->amount($now), $this->reading->amount($before)];

        return [$inPoints ? ($is === null || $was === null ? null : $is->minus($was)) : $this->reading->change($is, $was), $inPoints];
    }

    private static function text(?BigDecimal $change): ?string
    {
        return $change === null ? null : (string) $change->toScale(1, RoundingMode::HalfUp);
    }
}
