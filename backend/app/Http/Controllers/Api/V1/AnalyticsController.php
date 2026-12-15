<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\CompanyContext;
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
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\MetricDefinition;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\TaxPresentation;
use App\Domain\Intelligence\ValueType;
use App\Domain\Reporting\AdHocView;
use App\Domain\Reporting\MissingPdfBrowser;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Reporting\ReportWriter;
use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsExportRequest;
use App\Http\Requests\AnalyticsQueryRequest;
use App\Http\Requests\AnalyticsRequest;
use App\Http\Requests\ForecastRequest;
use App\Models\Company;
use App\Models\SyncCheckpoint;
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
                    'total_groups' => $comparison['total_groups'],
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
     * The view on the screen, as a file.
     *
     * Section 16 asks that an export match the exact displayed view, and a ranking somebody
     * assembled a moment ago is the hardest case for that: the breakdown, the figures, the
     * order and the page size were all chosen in the browser, and none of them is in any
     * catalogue. So the file is made from the same validated question the screen asked —
     * re-run here rather than re-specified, through the same registries, the same company
     * scope and the same tax presentation, with the comparison paired over the whole filtered
     * set before anything is ordered or paged, exactly as the table did it.
     *
     * Nothing executable crosses this boundary either. The client names metrics, dimensions
     * and an order; the columns are the registries' own labels and the SQL is the registries'
     * own expressions. A reader who may not see a figure is refused it by the engine before a
     * single row is written, and the file is filed in the same export history, behind the same
     * single-use token and the same expiry, as every declared report.
     */
    public function export(AnalyticsExportRequest $request, AdHocView $view, ReportRunner $runner): JsonResponse
    {
        $format = $request->fileFormat();

        if ($format === 'pdf' && ReportWriter::browser() === null) {
            return response()->json([
                'error' => 'pdf_unavailable',
                // @redaction-exempt — a fixed sentence about this server's own missing
                // capability, carrying no external input.
                'message' => (new MissingPdfBrowser)->getMessage(),
                'formats' => ['csv', 'xlsx'],
            ], 503);
        }

        $companies = app(CompanyContext::class);

        if ($companies->isEmpty()) {
            return response()->json([
                'error' => 'no_companies',
                'message' => 'You have not been granted access to any company.',
            ], 403);
        }

        $query = $request->analyticsQuery();
        $context = $request->metricContext();
        $mode = $request->comparison();
        $wholeSet = $request->wholeSet();
        $range = $context->range;

        $export = $runner->runView(
            $request->user(),
            $format,
            // The question itself goes on the audit row. "Somebody exported a ranking" is not
            // an answer to "which figures left the building"; this is.
            [
                'from' => $range->start->toDateString(),
                'to' => $range->end->toDateString(),
                'currency' => $context->reportingCurrency,
                'companies' => $companies->ids(),
                'query' => $query->jsonSerialize(),
                'compare' => $mode,
                'scope' => $wholeSet ? 'all' : 'page',
            ],
            [
                'locale' => app()->getLocale(),
                'period' => $range->start->toDateString().' → '.$range->end->toDateString(),
                'companies' => Company::query()
                    ->whereIn('id', $companies->ids())
                    ->get()
                    ->map(fn (Company $c): string => $c->displayName())
                    ->implode(', '),
                'currency' => $context->reportingCurrency,
                'generated' => CarbonImmutable::now(BusinessTime::zone())->format('Y-m-d H:i'),
                'synced' => $this->syncedAt(),
            ],
            fn (string $locale): array => $view->build(
                $query,
                $context,
                $request->user(),
                $locale,
                $mode,
                $request->input('compare_start'),
                $request->input('compare_end'),
                $wholeSet,
            ),
        );

        return response()->json([
            'data' => [
                'id' => $export->id,
                'format' => $export->format,
                'status' => $export->status,
                'row_count' => $export->row_count,
                'file_size' => $export->file_size,
                'expires_at' => $export->expires_at?->toIso8601String(),
                'download_url' => $export->status === 'completed'
                    ? url('/api/v1/exports/download/'.$export->download_token)
                    : null,
            ],
            'meta' => [
                'scope' => $wholeSet ? 'all' : 'page',
                'retention_hours' => (int) config('premier.exports.retention_hours', 48),
            ],
        ], 201);
    }

    /** When the mirrored data behind a file was last refreshed, in business time. */
    private function syncedAt(): ?string
    {
        $last = SyncCheckpoint::query()->max('last_success_at');

        return $last === null
            ? null
            : CarbonImmutable::parse($last)->timezone(BusinessTime::zone())->format('Y-m-d H:i');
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

        /*
         * The engine was asked for the newest page, so chronological order is restored here
         * before a single figure is read. Everything downstream — the gap count, the trailing
         * incomplete trim, `Series::of()`, the fit — depends on the buckets being in order, and
         * a reversed series would fit a rising history as a falling one.
         */
        $ordered = array_reverse(is_array($result->rows) ? $result->rows : iterator_to_array($result->rows));

        foreach ($ordered as $row) {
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
                'anomaly_threshold' => $request->threshold() ?? AnomalyDetector::THRESHOLD,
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
                        : null,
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
