<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\AnalysisDefinition;
use App\Domain\Intelligence\ComparisonEngine;
use App\Domain\Intelligence\ComparisonMode;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\HistoricalCoverage;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\StatisticsPanel;
use App\Domain\Intelligence\StatisticsRegistry;
use App\Domain\Intelligence\TaxPresentation;
use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsRequest;
use App\Http\Requests\StatisticsPanelRequest;
use Illuminate\Http\JsonResponse;

/**
 * The Statistics Centre.
 *
 * Two endpoints: what can be asked, and the answer to one panel. Every panel is a declared
 * question for the Business Intelligence engine, so a figure here is the same figure the
 * dashboard shows, computed by the same code, and a new panel is a registry entry rather
 * than a new screen.
 *
 * Panels are returned already filtered by what the reader may see, so the workspace cannot
 * offer a card that only answers "not permitted".
 */
class StatisticsController extends Controller
{
    public function __construct(
        private readonly QueryEngine $engine,
        private readonly ComparisonEngine $comparisons,
    ) {}

    /** The workspace: sections, the panels this reader can be shown, and how far back the data goes. */
    public function index(AnalyticsRequest $request): JsonResponse
    {
        $panels = StatisticsRegistry::permitted($request->user());
        $sections = [];

        foreach (StatisticsRegistry::sections() as $id => $section) {
            $inSection = array_values(array_filter(
                $panels,
                static fn (StatisticsPanel $panel): bool => $panel->section === $id,
            ));

            // A section with nothing in it for this reader is not shown as an empty shelf.
            if ($inSection !== []) {
                $sections[] = [...$section, 'panels' => $inSection];
            }
        }

        $coverage = HistoricalCoverage::for($request->metricContext());

        return response()->json([
            'data' => $sections,
            'meta' => [
                'total_panels' => count($panels),
                'of' => count(StatisticsRegistry::all()),
                'grains' => array_map(
                    static fn (string $g): array => ['id' => $g, ...Grain::labels()[$g]],
                    Grain::all(),
                ),
                'suggested_grain' => Grain::suggest($request->dateRange()),
                'ranges' => DateRange::presets(),
                'tax_presentations' => array_map(
                    static fn (string $t): array => ['id' => $t, ...TaxPresentation::labels()[$t]],
                    TaxPresentation::all(),
                ),
                'comparisons' => array_map(
                    static fn (string $c): array => ['id' => $c, ...ComparisonMode::labels()[$c]],
                    ComparisonMode::all(),
                ),
                'coverage' => [
                    'earliest' => $coverage['earliest'],
                    'latest' => $coverage['latest'],
                    'full_range' => HistoricalCoverage::fullRange($request->metricContext(), $coverage)->jsonSerialize(),
                ],
            ],
        ]);
    }

    /**
     * Run one panel.
     *
     * The reader's own period, companies, currency and tax presentation override the panel's
     * defaults; the figures, the grouping and the ranking come from the declaration. The
     * definition that was actually executed comes back with the answer, so the Data Explorer
     * can pick the question up exactly where the panel left it.
     */
    public function panel(StatisticsPanelRequest $request, string $panel): JsonResponse
    {
        $definition = StatisticsRegistry::get($panel)->definition(
            $request->dateRange(),
            (string) $request->input('tax', TaxPresentation::EXCLUDING),
        );

        $definition = $definition->with(array_filter([
            'grain' => $request->input('grain'),
            'sort' => $request->input('sort'),
            'direction' => $request->input('direction'),
            'limit' => $request->input('limit'),
            'compare' => $request->input('compare'),
            'compare_start' => $request->input('compare_start'),
            'compare_end' => $request->input('compare_end'),
            'filters' => $request->input('filters'),
        ], static fn (mixed $v): bool => $v !== null && $v !== ''));

        return $this->execute($definition, $request);
    }

    /**
     * Run an ad-hoc question from the Data Explorer.
     *
     * The same validated configuration a panel or a saved analysis produces, built in the
     * browser instead of declared in the registry. It goes through the identical engine and
     * the identical permission checks — there is no second path.
     */
    public function explore(StatisticsPanelRequest $request): JsonResponse
    {
        $input = $request->input('definition');

        return $this->execute(
            AnalysisDefinition::fromArray(is_array($input) ? $input : $request->all()),
            $request,
        );
    }

    private function execute(AnalysisDefinition $definition, StatisticsPanelRequest $request): JsonResponse
    {
        $resolved = $definition->resolve($request->user(), $request->metricContext());
        /** @var AnalysisDefinition $effective */
        $effective = $resolved['definition'];

        if ($effective->compare !== ComparisonMode::NONE) {
            $comparison = $this->comparisons->run(
                $resolved['query'],
                $resolved['context'],
                $effective->compare,
                $effective->compareStart,
                $effective->compareEnd,
            );

            return response()->json([
                'data' => [
                    'rows' => $comparison['rows'],
                    'totals' => (object) $comparison['totals'],
                    'metrics' => $comparison['current']->metrics,
                    'total_groups' => $comparison['current']->totalGroups,
                ],
                'meta' => [
                    ...$comparison['current']->meta,
                    'comparison' => $comparison['meta'],
                    'definition' => $effective,
                ],
            ]);
        }

        $result = $this->engine->run($resolved['query'], $resolved['context']);

        return response()->json([
            'data' => $result,
            'meta' => [...$result->meta, 'definition' => $effective],
        ]);
    }
}
