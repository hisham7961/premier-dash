<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Support\DataVersion;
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
 *
 * Asking the same question twice gets the first answer back. Six detectors reading one period
 * overlap — several of them need this period's revenue, and one needs it only to compare against
 * something else — and on a mirror of three million rows each of those reads is a full
 * aggregation over the fact table at about 210 ms.
 *
 * Measured, this is a small saving and it is worth saying so: with the memo turned off the
 * insights endpoint runs 26 statements against this memo's 24, and the SQL totals are inside
 * run-to-run noise of each other. The duplication that actually cost this screen seconds was
 * one layer down, in the engine asking its own totals question a second time, and it is fixed
 * there rather than hidden here. What the memo earns its place for is the guarantee: a detector
 * added later cannot make the screen pay twice for a figure already on the page.
 *
 * The memo lives on the instance and the instance is bound `scoped`, so it is emptied between
 * requests and between queued jobs, and emptied again whenever anything is written: a figure is
 * never carried from one reader's request into another's, nor across a write, which are the two
 * things that would make this unsafe.
 */
final class Reading
{
    /** Both from the lines of the confirmed orders. */
    private const OF_ONE_READING = ['revenue', 'margin_percent'];

    /** @var array<string, Metric> */
    private array $totals = [];

    /** @var array<string, list<array{key: int|string|null, label: ?string, value: ?BigDecimal}>> */
    private array $rankings = [];

    private int $memoVersion = -1;

    public function __construct(
        private readonly QueryEngine $engine,
        private readonly DataVersion $version,
    ) {}

    /**
     * One total, for the period in the context.
     *
     * @throws InvalidAnalyticsQuery
     */
    public function total(string $metric, MetricContext $context, ?User $user): Metric
    {
        $this->forgetIfTheDataMoved();
        $key = $this->key($context, $user, $metric);

        if (array_key_exists($key, $this->totals)) {
            return $this->totals[$key];
        }

        $metrics = $this->askedWith($metric, $context);
        $result = $this->engine->run(
            AnalyticsQuery::asked(['metrics' => $metrics, 'totals' => true], $user, $context),
            $context,
        );

        // Draining the generator is what fills the totals: a QueryResult computes as it is read.
        foreach ($result->rows as $ignored) {
            // No per-row work to do here.
        }

        foreach ($metrics as $one) {
            $this->totals[$this->key($context, $user, $one)] = $result->totals[$one] ?? Metric::unavailable('data_not_available');
        }

        return $this->totals[$key];
    }

    /**
     * What is read in the same breath: figures added up from the same lines, which one reading gives together.
     * Never one this reader may not have, for which the engine would refuse them all.
     *
     * @return list<string>
     */
    private function askedWith(string $metric, MetricContext $context): array
    {
        return in_array($metric, self::OF_ONE_READING, true)
            ? array_values(array_filter(self::OF_ONE_READING, static fn (string $one): bool => $one === $metric || $context->can(MetricRegistry::get($one)->permission)))
            : [$metric];
    }

    /**
     * The same total for the period before this one.
     *
     * @throws InvalidAnalyticsQuery
     */
    public function previous(string $metric, MetricContext $context, ?User $user): Metric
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
    public function ranking(string $metric, string $dimension, MetricContext $context, ?User $user, int $limit = 5): array
    {
        $this->forgetIfTheDataMoved();
        $key = $this->key($context, $user, $metric, $dimension, $limit);

        if (array_key_exists($key, $this->rankings)) {
            return $this->rankings[$key];
        }

        $result = $this->engine->run(
            AnalyticsQuery::asked([
                'metrics' => [$metric],
                'dimensions' => [$dimension],
                'sort' => $metric,
                'direction' => 'desc',
                'limit' => $limit,
                // No totals row: a ranking is read as a ranking, and the loop below takes only
                // the rows. Left at its default of true, the engine would aggregate the whole
                // period a second time without the grouping to build a figure nothing reads —
                // 211 ms a ranking on the benchmark dataset.
                'totals' => false,
            ], $user, $context),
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

        return $this->rankings[$key] = $out;
    }

    /**
     * Empty the memo when anything has been written since it was filled.
     *
     * Everything in it is then an answer about rows that have changed, so it goes rather than
     * sitting beside the new answers under keys nothing will ask for again. Emptying rather
     * than keying on the version is also what keeps this bounded: a sync job writes thousands
     * of times, and keying would leave a figure behind at every version it passed through.
     */
    private function forgetIfTheDataMoved(): void
    {
        if ($this->memoVersion === $this->version->current()) {
            return;
        }

        $this->totals = [];
        $this->rankings = [];
        $this->memoVersion = $this->version->current();
    }

    /**
     * Everything that makes one reading a different reading from another.
     *
     * Companies, period, reporting currency and tax basis all change the figure, and the user
     * changes which companies and fields are allowed to be in it, so the identity of the reader
     * is part of the identity of the answer. Leaving any of them out would hand one reader a
     * figure computed for another.
     */
    private function key(
        MetricContext $context,
        ?User $user,
        string $metric,
        ?string $dimension = null,
        ?int $limit = null,
    ): string {
        return implode('|', [
            $metric,
            $dimension ?? '-',
            $limit ?? '-',
            implode(',', $context->companyIds),
            $context->range->key(),
            $context->reportingCurrency,
            $context->includeTax ? 'incl' : 'excl',
            $user?->getKey() ?? 'nobody',
        ]);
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
     *
     * A negative one has none either, and that took three cycles to reach this method. `Delta`
     * withholds the percentage over a negative baseline and says why; `GrowthCalculator` does the
     * same; this one divided by `abs()` and returned a number, so a month that went from a loss of
     * 100 to a profit of 50 came back as 150 — and from here it goes into an insight *sentence*,
     * which is harder for a reader to catch than a wrong badge, because prose does not look like
     * arithmetic. Three primitives, one answer.
     */
    public function change(?BigDecimal $now, ?BigDecimal $before): ?BigDecimal
    {
        if ($now === null || $before === null || $before->isZero() || $before->isNegative()) {
            return null;
        }

        return $now->minus($before)
            ->dividedBy($before, 6, RoundingMode::HalfUp)
            ->multipliedBy(100);
    }
}
