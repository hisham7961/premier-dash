<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Forecast;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\QueryEngine;
use Carbon\CarbonImmutable;

/**
 * What the measured history suggests comes next — once, for everything that asks.
 *
 * This was the `/analytics/forecast` controller action, and it is here because the assistant
 * needed the same answer. A forecast computed a second way for the chat would be a second
 * forecast: the same question could be answered with a different method, a different trim and a
 * different count of buckets it could not measure, and nothing would say which the reader had.
 * *"Do not introduce duplicate financial calculation engines"* covers this as much as it covers
 * revenue.
 *
 * Everything here is arithmetic on an answer the ordinary `QueryEngine` gave. Three parts of it
 * are easy to get wrong and are the reason this is not four lines:
 *
 * - **Order.** The engine is asked for the newest page, because a 600-day window at a page of 500
 *   must keep the recent end rather than the oldest. Chronological order is restored before a
 *   single figure is read; a reversed series fits a rising history as a falling one.
 * - **Unmeasured buckets are not zero.** A month the mirror could not measure is dropped from the
 *   series and counted, not read as a month the business did not trade.
 * - **The trailing bucket is usually a part-figure.** A month that has not finished reads as a
 *   fall, and a method fitted on it projects the fall forward. Incomplete buckets come off the
 *   end and the answer says how many.
 *
 * And a bucket the engine gave as an estimate stays one: {@see DoubtfulBuckets}.
 */
final class Outlook
{
    public function __construct(
        private readonly QueryEngine $engine,
        private readonly ForecastEngine $forecasts,
        private readonly AnomalyDetector $anomalies,
        private readonly StockoutScanner $stockouts,
    ) {}

    /**
     * @return array{
     *     history: list<array{bucket: string, value: string, state?: string, basis?: ?string, basis_ar?: ?string}>,
     *     projection: Projection,
     *     anomalies: list<Anomaly>,
     *     stockouts: StockoutScan,
     *     meta: array<string, mixed>
     * }
     */
    public function project(
        AnalyticsQuery $query,
        MetricContext $context,
        string $grain,
        int $horizon,
        ?string $method = null,
        ?string $threshold = null,
    ): array {
        // One product is told in the unit it is kept in, as its shelf is just below.
        $result = $this->engine->run(count($query->filters['product'] ?? []) === 1 ? $query->inUnitOfProduct() : $query, $context);

        $metric = $query->metrics[0];
        $measured = [];
        $estimates = [];
        $missing = [];
        $gaps = 0;

        $ordered = array_reverse(is_array($result->rows) ? $result->rows : iterator_to_array($result->rows));

        foreach ($ordered as $row) {
            $value = $row->metrics[$metric] ?? null;

            if ($row->bucket === null || $value === null || ! $value->isAvailable() || $value->decimal() === null) {
                $gaps++;

                if ($row->bucket !== null && $value !== null && ! $value->isAvailable()) {
                    $missing[$row->bucket] = $value;
                }

                continue;
            }

            $measured[$row->bucket] = $value->decimal();

            if ($value->isEstimated()) {
                $estimates[$row->bucket] = $value;
            }
        }

        $complete = CarbonImmutable::now(BusinessTime::zone());
        $windowEnd = $context->range->end->endOfDay();
        $usableTo = $windowEnd->lessThan($complete) ? $windowEnd : $complete;
        $incomplete = 0;

        while ($measured !== []) {
            $last = array_key_last($measured);

            if (Grain::bucketEnd($grain, (string) $last)->lessThanOrEqualTo($usableTo)) {
                break;
            }

            unset($measured[$last], $estimates[$last]);
            $incomplete++;
        }

        $series = Series::of($measured);
        $doubtful = new DoubtfulBuckets($estimates, $missing, array_map(strval(...), array_keys($measured)));
        $projection = $doubtful->judge($this->forecasts->project($series, $grain, $horizon, $method));

        return [
            'history' => array_map(
                static fn (string $bucket, string $value): array => ['bucket' => $bucket, 'value' => $value, ...$doubtful->stateOf($bucket)],
                array_keys($measured),
                array_values($measured),
            ),
            'projection' => $projection,
            'anomalies' => $doubtful->sureEnough($this->anomalies->scan($series, $grain, $threshold)),
            /*
             * §33's flag, beside the projection rather than inside it.
             *
             * A bucket in which the shelf was empty records what could be sold, not what was
             * wanted, and every method in `ForecastMethod` reads the two the same way. Nothing
             * here adjusts the history — an adjusted figure would be one no record in Odoo
             * supports — so the scan sits alongside, naming the buckets a reader and a reorder
             * should treat as a floor. It answers for one product and says why when the question
             * was not about one.
             */
            'stockouts' => $this->stockouts->scan(
                array_values(array_map(
                    static fn (mixed $id): int => (int) $id,
                    $query->filters['product'] ?? [],
                )),
                $grain,
                $context,
            ),
            'meta' => [
                ...$result->meta,
                'metric' => $metric,
                'grain' => $grain,
                'horizon' => $horizon,
                'observations' => $series->count(),
                // Said out loud rather than hidden: a window where some buckets could not be
                // measured is a window the projection has holes in, and the reader is owed that.
                'buckets_not_measured' => $gaps,
                // And buckets that have a figure nobody measured. They stay in, and are said to be estimates.
                'buckets_estimated' => count($estimates),
                // Trailing buckets still filling up, left out of both the fit and the chart.
                'buckets_incomplete' => $incomplete,
                /*
                 * And the far end of a window too long for one page.
                 *
                 * The engine counts the groups before it slices the page, so this is the real
                 * shortfall rather than a guess: a 600-day window at a ceiling of 500 reports
                 * 100. The page is taken from the recent end, so what is missing is the oldest
                 * part of the history — said out loud, because a chart that stops short and
                 * does not say so is indistinguishable from a business that was not trading.
                 */
                'buckets_dropped' => max(0, $result->totalGroups - count($ordered)),
                'anomaly_threshold' => $threshold ?? AnomalyDetector::THRESHOLD,
                /*
                 * Why the ring list is empty, when it is empty for want of anything to compare
                 * against rather than because nothing was unusual (FOR-01).
                 *
                 * A period in which most buckets record no trade has a median of nothing, and a
                 * ring drawn against it would say "against a typical 0.000" — the absence of a
                 * baseline wearing the shape of a measurement. The scan draws no rings there, and
                 * a chart with no rings is indistinguishable from a quiet period unless this says
                 * otherwise. Null when there is a baseline, which is the ordinary case.
                 *
                 * Gated on the floor as well, because below it `hasBaseline()` says no for the
                 * other reason entirely — the scan does not run at all — and the window's
                 * shortness is already stated by `observations` and by the projection's own
                 * sentence. Printing "no typical month" over a three-month window would answer
                 * a question nobody asked and conceal the one that matters.
                 */
                'anomalies_unavailable' => $series->count() >= AnomalyDetector::FLOOR
                    && ! $this->anomalies->hasBaseline($series, $grain)
                        ? Unavailable::noBaseline(Grain::noun($grain), Grain::noun($grain, 'ar'))
                        : $doubtful->noBaseline(),
                // Whole sentences about the history itself, for whoever shows it or answers from it.
                'notes' => $doubtful->notes($projection),
                'methods' => array_map(
                    static fn (string $id): array => [
                        'id' => $id,
                        ...ForecastMethod::label($id),
                        'minimum_observations' => ForecastMethod::minimumObservations(
                            $id,
                            ForecastMethod::seasonFor($grain),
                        ),
                    ],
                    ForecastMethod::ALL,
                ),
            ],
        ];
    }
}
