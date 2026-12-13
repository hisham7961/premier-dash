<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Aggregation;
use App\Domain\Intelligence\ComparisonEngine;
use App\Domain\Intelligence\ComparisonMode;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\FactSource;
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
