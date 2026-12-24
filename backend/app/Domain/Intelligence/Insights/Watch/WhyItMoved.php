<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Watch;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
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

    /** @return list<Clue> */
    public function clues(string $kind, MetricContext $context): array
    {
        $clues = array_map(fn (array $ask): Clue => $this->clue($context, ...$ask), self::ASKS[$kind] ?? []);

        if (isset(self::MAIN[$kind])) {
            $clues = [...$clues, ...array_filter([$this->season($context, ...self::MAIN[$kind]), $this->oneLargeDay($context, ...self::MAIN[$kind])])];
        }

        return $clues;
    }

    private function clue(MetricContext $context, string $metric, string $way, string $least, string $role): Clue
    {
        [$now, $before] = [$this->reading->total($metric, $context, null), $this->reading->previous($metric, $context, null)];
        [$change, $inPoints] = $this->change($metric, $now, $before);

        return new Clue($metric, match (true) {
            $change === null => Clue::UNKNOWN,
            $change->abs()->isLessThan($least) => Clue::STILL,
            $change->isPositive() === ($way === 'up') => $role,
            $role === Clue::ALTERNATIVE => Clue::STILL,
            default => Clue::CONTRADICTS,
        }, $metric, $now, $before, self::text($change), $inPoints, $context->range, $context->range->previous());
    }

    /** The same days a year ago, against the days before them: what a season does each year is no news. */
    private function season(MetricContext $context, string $metric, string $way): ?Clue
    {
        $days = $context->range;
        $aYearAgo = DateRange::of(CarbonImmutable::parse($days->startDate())->subYear()->toDateString(), CarbonImmutable::parse($days->endDate())->subYear()->toDateString());
        $then = $context->withRange($aYearAgo);
        [$now, $before] = [$this->reading->total($metric, $then, null), $this->reading->previous($metric, $then, null)];
        [$change, $inPoints] = $this->change($metric, $now, $before);

        return $change === null || $change->abs()->isLessThan('10') || $change->isPositive() !== ($way === 'up') ? null
            : new Clue('season', Clue::ALTERNATIVE, $metric, $now, $before, self::text($change), $inPoints, $aYearAgo, $aYearAgo->previous());
    }

    /** One day that made the span it stands in, so that the other span looks small beside it, or large. */
    private function oneLargeDay(MetricContext $context, string $metric, string $way): ?Clue
    {
        $span = $way === 'up' ? $context->range : $context->range->previous();
        $over = $context->withRange($span);
        $total = $this->reading->total($metric, $over, null);
        $sum = $this->reading->amount($total);

        if ($sum === null || ! $sum->isPositive() || $span->days() < 7) {
            return null;
        }

        $days = $this->engine->run(AnalyticsQuery::asked(['metrics' => [$metric], 'grain' => 'day', 'limit' => $span->days() + 1, 'totals' => false], null, $over), $over)->rows;
        $largest = null;

        foreach ($days as $day) {
            $value = $day->metrics[$metric] ?? null;
            $amount = $value instanceof Metric ? $this->reading->amount($value) : null;

            if ($amount !== null && ($largest === null || $amount->isGreaterThan($largest[1]))) {
                $largest = [$value, $amount, substr((string) $day->bucket, 0, 10)];
            }
        }

        $share = $largest === null ? null : $largest[1]->multipliedBy(100)->dividedBy($sum, 2, RoundingMode::HalfUp);

        return $share === null || $share->isLessThan(self::ONE_LARGE_DAY) ? null
            : new Clue('one_large_day', Clue::ALTERNATIVE, $metric, $largest[0], $total, self::text($share), false, DateRange::of($largest[2], $largest[2]), $span);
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
