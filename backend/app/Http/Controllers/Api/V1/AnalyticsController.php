<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\ProvenanceLine;
use App\Domain\Business\Profiles\BusinessProfile;
use App\Domain\Business\Subscriptions\SubscriptionAvailability;
use App\Domain\Intelligence\Aggregation;
use App\Domain\Intelligence\ComparisonEngine;
use App\Domain\Intelligence\ComparisonMode;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Forecast\Outlook;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\HistoricalCoverage;
use App\Domain\Intelligence\MetricDefinition;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\TaxPresentation;
use App\Domain\Intelligence\ValueType;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Navigation\DrilldownRegistry;
use App\Domain\Reporting\AdHocView;
use App\Domain\Reporting\MissingPdfBrowser;
use App\Domain\Reporting\ReportMeta;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Reporting\ReportWriter;
use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsExportRequest;
use App\Http\Requests\AnalyticsQueryRequest;
use App\Http\Requests\AnalyticsRequest;
use App\Http\Requests\ForecastRequest;
use App\Models\Company;
use App\Models\OdooConnection;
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
        private readonly Outlook $outlook,
    ) {}

    /**
     * The metrics this reader may ask for, with the full contract of each.
     *
     * Filtered by permission, so the interface never offers a switch that answers "not permitted",
     * and then narrowed to what the companies in scope actually do — V3 §15's business profile.
     *
     * The two filters are not the same kind of thing, and the response keeps them apart.
     * Permission decides what a reader may see; a profile decides what is worth putting in front
     * of them. So `data` is narrowed and `off_profile` names what was set aside, with the figures
     * still answerable by id for anything — a saved report, a dashboard, an AI tool — that was
     * built before the business was classified. A profile is the shape of the product, not a
     * boundary; the boundary is above.
     *
     * A company nobody has classified narrows nothing, which is what every install showed before
     * profiles existed.
     */
    public function metrics(AnalyticsRequest $request): JsonResponse
    {
        $metrics = MetricRegistry::permitted($request->user());
        $profile = BusinessProfile::forCompanies(app(CompanyContext::class)->ids());

        $relevant = $profile->metricIds(array_keys($metrics));
        $offProfile = array_values(array_diff(array_keys($metrics), $relevant));

        $shown = array_intersect_key($metrics, array_flip($relevant));

        return response()->json([
            'data' => array_values($shown),
            'meta' => [
                'groups' => $this->groupsOf($shown),
                'aggregations' => Aggregation::all(),
                'value_types' => ValueType::all(),
                'total' => count($shown),
                'of' => count(MetricRegistry::all()),
                'permitted' => count($metrics),
                // Permitted, computable, and set aside as not worth offering to this business.
                // Named rather than silently dropped, so an interface can show them behind
                // "everything else" instead of pretending they do not exist.
                'off_profile' => $offProfile,
                'profile' => $profile->describe(),
                'permissions' => Permissions::namesForFigures(array_map(static fn (MetricDefinition $metric): string => $metric->permission, $shown)),
                /*
                 * Where each figure's `drilldown` can be opened, for the reader asking.
                 *
                 * Filtered by the target's own permission, which is the permission its route
                 * enforces — `DrilldownRegistryTest` is what makes those the same sentence. A
                 * reader who may see revenue but not invoices still gets the figure, and the
                 * target it names is simply not in this map, so the interface renders the figure
                 * without a link rather than offering one that 403s on click. Offering a dead
                 * link is worse than offering none: the reader learns there is something there
                 * and that they are not allowed it, which is a disclosure in itself.
                 *
                 * The `drilldown` on each definition stays as it is, a bare id, and this map is
                 * what resolves it: a figure whose id is absent here is one this reader cannot
                 * follow.
                 *
                 * **Published, and not yet read by anything.** Neither client resolves the id
                 * through it — `grep drilldowns resources/js` finds one prose comment and
                 * `mobile/lib`'s `drilldown` is an unrelated boolean on an analysis node. So this
                 * is a contract offered rather than a contract in use, which is worth saying
                 * plainly: the next person to change its shape should know that nothing will
                 * break, and the next person to build a drilldown should know it is here.
                 */
                'drilldowns' => $this->drilldowns($request),
                // Whether recurring revenue is even possible here. Published for the profiles
                // that would otherwise show a subscription module: §17 forbids inferring
                // subscriptions from repeated invoices, so a SaaS company whose Odoo records
                // none must be told that, not shown an MRR tile reading zero.
                'subscriptions' => $this->subscriptionSource($profile),
            ],
        ]);
    }

    /**
     * The drilldown targets this reader may actually open.
     *
     * @return array<string, array<string, mixed>>
     */
    private function drilldowns(AnalyticsRequest $request): array
    {
        $user = $request->user();
        $open = [];

        foreach (DrilldownRegistry::all() as $id => $target) {
            if ($user->hasPermission($target->permission)) {
                $open[$id] = $target->toArray();
            }
        }

        return $open;
    }

    /**
     * The subscription source behind the companies in scope, for the profiles that need one.
     *
     * Null for every other profile: a trading company has no subscription question to answer,
     * and an answer it did not ask for is noise on the only screen that matters.
     *
     * Read from what the probe recorded on each account, never worked out here. A screen reads
     * the mirror; only the mirror reads Odoo.
     *
     * @return array{relevant:bool, connections:list<array{connection_id:int, state:string, shape:?string, label:?string, label_ar:?string, probed_at:?string, reason:?string, message:array{en:string, ar:string}}>}|null
     */
    private function subscriptionSource(BusinessProfile $profile): ?array
    {
        if (array_intersect($profile->activities, ['saas', 'software']) === []) {
            return null;
        }

        $connections = OdooConnection::query()
            ->whereIn('id', Company::withoutGlobalScopes()
                ->whereIn('id', app(CompanyContext::class)->ids())
                ->distinct()
                ->pluck('odoo_connection_id'))
            ->orderBy('id')
            ->get();

        return [
            'relevant' => true,
            'connections' => $connections
                ->map(fn (OdooConnection $connection): array => SubscriptionAvailability::of($connection)->toArray())
                ->all(),
        ];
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
            return response()->json([...MissingPdfBrowser::answer(), 'formats' => ['csv', 'xlsx']], 503);
        }

        $companies = app(CompanyContext::class);

        if ($companies->isEmpty()) {
            return response()->json([
                'error' => 'no_companies',
                'message' => 'You have not been granted access to any company.',
                'message_ar' => 'لم تُمنح صلاحية على أي شركة.',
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
                // The reporting currency's own precision, beside the code. A record row carries its
                // document currency's; this is for the figures stated in the reporting currency.
                'currency_decimals' => CurrencyPrecision::for($context->reportingCurrency),
                'companies' => $companies->ids(),
                'query' => $query->jsonSerialize(),
                'compare' => $mode,
                'scope' => $wholeSet ? 'all' : 'page',
            ],
            [
                'locale' => app()->getLocale(),
                'period' => ReportMeta::period($range->start->toDateString(), $range->end->toDateString(), app()->getLocale()),
                'companies' => Company::query()
                    ->whereIn('id', $companies->ids())
                    ->get()
                    ->map(fn (Company $c): string => $c->displayName())
                    ->implode(', '),
                'currency' => $context->reportingCurrency,
                // The reporting currency's own precision, beside the code. A record row carries its
                // document currency's; this is for the figures stated in the reporting currency.
                'currency_decimals' => CurrencyPrecision::for($context->reportingCurrency),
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
        // Scoped to the accounts in the reader's own scope, and the OLDEST successful step of
        // each: see `ProvenanceLine`, which implements both halves of the rule once. Read
        // unscoped off the checkpoints, this reported the newest step of every account — so a
        // figure drawn from an account a month behind carried another account's freshness.
        return app(ProvenanceLine::class)->statedAt();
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
     * unavailable bucket is dropped from the series rather than read as zero — a month the mirror
     * could not measure is not a month the business did not trade. An estimated one stays in and is
     * said to be one, and where most of the history may hold the cost of a sale nothing is projected.
     */
    public function forecast(ForecastRequest $request): JsonResponse
    {
        $context = $request->metricContext();
        $grain = $request->input('grain') ?? Grain::suggest($context->range);

        $outlook = $this->outlook->project(
            $request->historyQuery($grain),
            $context,
            $grain,
            $request->horizon(),
            $request->method(),
            $request->threshold(),
        );

        return response()->json([
            'data' => [
                'history' => $outlook['history'],
                'projection' => $outlook['projection'],
                'anomalies' => $outlook['anomalies'],
                'stockouts' => $outlook['stockouts'],
            ],
            'meta' => $outlook['meta'],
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
