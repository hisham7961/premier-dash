<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Aggregation;
use App\Domain\Intelligence\ComparisonEngine;
use App\Domain\Intelligence\ComparisonMode;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Forecast\AnomalyDetector;
use App\Domain\Intelligence\Forecast\ForecastEngine;
use App\Domain\Intelligence\Forecast\ForecastMethod;
use App\Domain\Intelligence\Forecast\Series;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\HistoricalCoverage;
use App\Domain\Intelligence\MetricDefinition;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\TaxPresentation;
use App\Domain\Intelligence\ValueType;
use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsQueryRequest;
use App\Http\Requests\AnalyticsRequest;
use App\Http\Requests\ForecastRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * The Business Intelligence engine, over HTTP.
 *
 * Three endpoints: what can be asked, what it can be cut by, and the answer. Every surface in the
 * product — the Statistics Centre, the Data Explorer, the Reports Centre, the exports and the AI
 * tools — comes through here or through the same engine in process, which is how the same question
 * is guaranteed the same answer wherever it is asked.
 */
class AnalyticsController extends Controller
{
    public function __construct(
        private readonly QueryEngine $engine,
        private readonly ComparisonEngine $comparisons,
        private readonly ForecastEngine $forecasts,
        private readonly AnomalyDetector $anomalies,
    ) {}

    /**
     * The metrics this reader may ask for, with the full contract of each.
     *
     * Filtered by permission, so the interface never offers a switch that answers "not permitted".
     */
    public function metrics(AnalyticsRequest $request): JsonResponse
    {
        $metrics = MetricRegistry::permitted($request->user());

        return response()->json([
            'data' => array_values($metrics),
            'meta' => [
                'groups' => $this->groupsOf($metrics),
                'aggregations' => Aggregation::all(),
                'value_types' => ValueType::all(),
                'total' => count($metrics),
                'of' => count(MetricRegistry::all()),
            ],
        ]);
    }

    /** The dimensions, including the ones the mirror cannot support, each with its reason. */
    public function dimensions(AnalyticsRequest $request): JsonResponse
    {
        $bySource = [];

        foreach (FactSource::all() as $source) {
            $bySource[$source] = DimensionRegistry::forSource($source);
        }

        return response()->json([
            'data' => array_values(DimensionRegistry::all()),
            'meta' => [
                'by_source' => $bySource,
                'grains' => array_map(
                    static fn (string $g): array => ['id' => $g, ...Grain::labels()[$g]],
                    Grain::all(),
                ),
                'tax_presentations' => array_map(
                    static fn (string $t): array => ['id' => $t, ...TaxPresentation::labels()[$t]],
                    TaxPresentation::all(),
                ),
                'comparisons' => array_map(
                    static fn (string $c): array => ['id' => $c, ...ComparisonMode::labels()[$c]],
                    ComparisonMode::all(),
                ),
                'ranges' => DateRange::presets(),
            ],
        ]);
    }

    /** Run a question. */
    public function query(AnalyticsQueryRequest $request): JsonResponse
    {
        $query = $request->analyticsQuery();
        $context = $request->metricContext();
        $mode = $request->comparison();

        if ($mode !== ComparisonMode::NONE) {
            $comparison = $this->comparisons->run(
                $query,
                $context,
                $mode,
                $request->input('compare_start'),
                $request->input('compare_end'),
            );

            return response()->json([
                'data' => [
                    'rows' => $comparison['rows'],
                    'totals' => (object) $comparison['totals'],
                    'metrics' => $comparison['current']->metrics,
                    'total_groups' => $comparison['current']->totalGroups,
                ],
                'meta' => [...$comparison['current']->meta, 'comparison' => $comparison['meta'], 'query' => $query],
            ]);
        }

        $result = $this->engine->run($query, $context);

        return response()->json([
            'data' => $result,
            'meta' => [...$result->meta, 'query' => $query],
        ]);
    }

    /**
     * What the measured history suggests comes next, and which of its buckets it does not explain.
     *
     * The history is read through the same engine as everything else — a projection of revenue
     * starts from the revenue the dashboard shows, never from a second query written for
     * forecasting. What is added here is arithmetic on that answer, and all of it is
     * deterministic: given the same history, the same projection, every time.
     *
     * A metric the reader may not see is refused by the engine before any of this runs, and an
     * estimated or unavailable bucket is dropped from the series rather than read as zero —
     * a month the mirror could not measure is not a month the business did not trade.
     */
    public function forecast(ForecastRequest $request): JsonResponse
    {
        $context = $request->metricContext();
        $grain = $request->input('grain') ?? Grain::suggest($context->range);
        $query = $request->historyQuery($grain);
        $result = $this->engine->run($query, $context);

        $metric = $query->metrics[0];
        $measured = [];
        $gaps = 0;

        foreach ($result->rows as $row) {
            $value = $row->metrics[$metric] ?? null;

            if ($row->bucket === null || $value === null || ! $value->isAvailable() || $value->decimal() === null) {
                $gaps++;

                continue;
            }

            $measured[$row->bucket] = $value->decimal();
        }

        /*
         * A bucket that has not finished is not comparable to the ones before it. The window
         * may stop mid-month, or the month may simply be today's; either way the figure in it
         * is a part-figure, and a method fitted on it reads the missing days as a fall and
         * projects the fall forward. So the trailing incomplete buckets come off the series —
         * and the answer says how many came off, rather than quietly shortening the history.
         */
        $complete = CarbonImmutable::now(BusinessTime::zone());
        $windowEnd = $context->range->end->endOfDay();
        $usableTo = $windowEnd->lessThan($complete) ? $windowEnd : $complete;
        $incomplete = 0;

        while ($measured !== []) {
            $last = array_key_last($measured);

            if (Grain::bucketEnd($grain, (string) $last)->lessThanOrEqualTo($usableTo)) {
                break;
            }

            unset($measured[$last]);
            $incomplete++;
        }

        $series = Series::of($measured);
        $projection = $this->forecasts->project($series, $grain, $request->horizon(), $request->method());

        return response()->json([
            'data' => [
                'history' => array_map(
                    static fn (string $bucket, string $value): array => ['bucket' => $bucket, 'value' => $value],
                    array_keys($measured),
                    array_values($measured),
                ),
                'projection' => $projection,
                'anomalies' => $this->anomalies->scan($series, $grain, $request->threshold()),
            ],
            'meta' => [
                ...$result->meta,
                'metric' => $metric,
                'grain' => $grain,
                'horizon' => $request->horizon(),
                'observations' => $series->count(),
                // Said out loud rather than hidden: a window where some buckets could not be
                // measured is a window the projection has holes in, and the reader is owed that.
                'buckets_not_measured' => $gaps,
                // Trailing buckets still filling up, left out of both the fit and the chart.
                'buckets_incomplete' => $incomplete,
                'anomaly_threshold' => $request->threshold() ?? AnomalyDetector::THRESHOLD,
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
        ]);
    }

    /**
     * How far back the data actually reaches, so a request for "all history" can be honest about
     * what history there is.
     */
    public function coverage(AnalyticsRequest $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::DASHBOARD_VIEW), 403);

        return response()->json(['data' => HistoricalCoverage::for($request->metricContext())]);
    }

    /**
     * @param  array<string, MetricDefinition>  $metrics
     * @return array<string, list<string>>
     */
    private function groupsOf(array $metrics): array
    {
        $groups = [];

        foreach ($metrics as $metric) {
            $groups[$metric->group][] = $metric->id;
        }

        return $groups;
    }
}
