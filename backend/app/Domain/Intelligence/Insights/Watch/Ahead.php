<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Watch;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\Forecast\Outlook;
use App\Domain\Intelligence\Forecast\Projection;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * One figure carried on over the months ahead by the engine of forecasts, beside the months that ended.
 *
 * Kept for the run it was worked out in, because the detector and the record of forecasts ask the same.
 */
final class Ahead
{
    private const LOOKS_BACK = 24;

    /** @var array<string, array<string, mixed>> */
    private array $known = [];

    public function __construct(private readonly Outlook $outlook) {}

    /**
     * @return array{
     *     projection: Projection, months: int, from: string, to: string,
     *     expected: ?BigDecimal, low: ?BigDecimal, high: ?BigDecimal, past: ?BigDecimal, past_from: ?string, past_to: ?string
     * } expected and past are over the same number of months, and past only where every one of them is known
     */
    public function of(string $metric, int $months, MetricContext $context, ?User $user): array
    {
        return $this->known[$context->fingerprint($metric, (string) $months, (string) ($user?->id ?? 0))] ??= $this->worked($metric, $months, $context, $user);
    }

    /** @return array<string, mixed> */
    private function worked(string $metric, int $months, MetricContext $context, ?User $user): array
    {
        $over = $context->withRange(MonthByMonth::monthsUntil($context, self::LOOKS_BACK));
        $told = $this->outlook->project(AnalyticsQuery::asked(['metrics' => [$metric], 'grain' => 'month', 'totals' => false, 'limit' => self::LOOKS_BACK + 1], $user, $over), $over, 'month', $months);
        $projection = $told['projection'];
        $first = CarbonImmutable::parse($over->range->endDate())->addDay();
        $past = array_slice(array_values(array_filter($told['history'], static fn (array $one): bool => isset($one['value']))), -$months);
        $lows = array_column($projection->points, 'lower');
        $highs = array_column($projection->points, 'upper');

        return [
            'projection' => $projection, 'months' => $months, 'from' => $first->toDateString(), 'to' => $first->addMonths($months)->subDay()->toDateString(),
            'expected' => $projection->available ? self::sum(array_column($projection->points, 'value')) : null,
            // The edges of single months added up are wider than the edge of the sum, which is the careful side.
            'low' => $lows === [] || in_array(null, $lows, true) ? null : self::sum($lows),
            'high' => $highs === [] || in_array(null, $highs, true) ? null : self::sum($highs),
            'past' => count($past) === $months ? self::sum(array_map(static fn (array $one): BigDecimal => BigDecimal::of($one['value']), $past)) : null,
            'known' => count(array_filter($told['history'], static fn (array $one): bool => isset($one['value']))),
            'past_from' => $past === [] ? null : substr((string) $past[0]['bucket'], 0, 10), 'past_to' => $over->range->endDate(),
        ];
    }

    /** @param  list<BigDecimal>  $amounts */
    private static function sum(array $amounts): BigDecimal
    {
        return array_reduce($amounts, static fn (BigDecimal $sum, BigDecimal $one): BigDecimal => $sum->plus($one), BigDecimal::zero());
    }
}
