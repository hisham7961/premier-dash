<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\ResultRow;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * What every detector needs: a figure, the same figure a period earlier, and a ranking.
 *
 * Detectors go through here rather than touching the engine, for the reason §8 gives: *"Do not
 * implement separate financial calculations per screen."* An insight that says revenue fell by
 * a fifth has to agree with the dashboard that says the same thing, and the only way it can is
 * if both read the same engine through the same registry.
 *
 * Everything returns a `Metric`, including when there is nothing to return. A metric that is
 * unavailable says so with a reason, and the detector above decides whether that is an insight
 * ("the figure this needs is not available") or silence. Nothing here returns zero for missing.
 */
final class Reading
{
    public function __construct(private readonly QueryEngine $engine) {}

    /**
     * One total, for the period in the context.
     *
     * @throws InvalidAnalyticsQuery
     */
    public function total(string $metric, MetricContext $context, User $user): Metric
    {
        $result = $this->engine->run(
            AnalyticsQuery::fromArray(['metrics' => [$metric], 'totals' => true], $user, $context->range),
            $context,
        );

        // Draining the generator is what fills the totals: a QueryResult computes as it is read.
        foreach ($result->rows as $ignored) {
            // No per-row work to do here.
        }

        return $result->totals[$metric] ?? Metric::unavailable('data_not_available');
    }

    /**
     * The same total for the period before this one.
     *
     * @throws InvalidAnalyticsQuery
     */
    public function previous(string $metric, MetricContext $context, User $user): Metric
    {
        return $this->total($metric, $context->withRange($context->range->previous()), $user);
    }

    /**
     * A ranking by one dimension, biggest first.
     *
     * @return list<array{key: int|string|null, label: ?string, value: ?BigDecimal}>
     *
     * @throws InvalidAnalyticsQuery
     */
    public function ranking(string $metric, string $dimension, MetricContext $context, User $user, int $limit = 5): array
    {
        $result = $this->engine->run(
            AnalyticsQuery::fromArray([
                'metrics' => [$metric],
                'dimensions' => [$dimension],
                'sort' => $metric,
                'direction' => 'desc',
                'limit' => $limit,
                'totals' => true,
            ], $user, $context->range),
            $context,
        );

        $out = [];

        foreach ($result->rows as $row) {
            /** @var ResultRow $row */
            $value = $row->metrics[$metric] ?? null;

            $out[] = [
                'key' => $row->keys[$dimension] ?? null,
                'label' => isset($row->labels[$dimension]) ? (string) $row->labels[$dimension] : null,
                'value' => $value instanceof Metric ? $this->amount($value) : null,
            ];
        }

        return $out;
    }

    /** A metric's value as a decimal, or null when it has none to give. */
    public function amount(Metric $metric): ?BigDecimal
    {
        if (! $metric->isAvailable()) {
            return null;
        }

        $decimal = $metric->decimal();

        return $decimal === null ? null : BigDecimal::of($decimal);
    }

    /**
     * Percentage change, or null when there is no honest one to state.
     *
     * A zero denominator has no percentage. The brief lists *"handle zero denominators"* among
     * the comparison cases, and the handling is to say nothing rather than to print infinity,
     * 100%, or the new value dressed as a growth rate.
     */
    public function change(?BigDecimal $now, ?BigDecimal $before): ?BigDecimal
    {
        if ($now === null || $before === null || $before->isZero()) {
            return null;
        }

        return $now->minus($before)
            ->dividedBy($before->abs(), 6, RoundingMode::HalfUp)
            ->multipliedBy(100);
    }
}
