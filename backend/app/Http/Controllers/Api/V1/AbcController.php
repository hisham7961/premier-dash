<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Intelligence\Abc\AbcClass;
use App\Domain\Intelligence\Abc\AbcEngine;
use App\Domain\Intelligence\Abc\AbcThresholds;
use App\Domain\Intelligence\Aggregation;
use App\Domain\Intelligence\ComparisonMode;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryEngine;
use App\Http\Controllers\Controller;
use App\Http\Requests\AbcRequest;
use App\Http\Requests\AnalyticsRequest;
use Illuminate\Http\JsonResponse;

/**
 * ABC analysis: which few entities account for most of a figure, and which many account for little.
 *
 * A module of its own rather than a flag on the query endpoint, because the answer is a different
 * shape: a ranking carries a class, a share and a cumulative share per entity, and class summaries
 * beside the rows. It asks its question through the same {@see QueryEngine}
 * all the same, so the revenue a product is classified on is the revenue the dashboard shows for it.
 */
class AbcController extends Controller
{
    /** The entity kinds §32 names, in the order a screen would offer them. */
    private const ENTITIES = ['product', 'brand', 'category', 'customer', 'supplier', 'company'];

    public function __construct(private readonly AbcEngine $abc) {}

    /**
     * What may be classified, and by what.
     *
     * Read from {@see Aggregation} rather than listed, so it cannot drift from what the engine
     * will actually accept: a metric offered here and refused on asking would be the interface
     * telling the reader one thing and the server another.
     */
    public function options(AnalyticsRequest $request): JsonResponse
    {
        $permitted = MetricRegistry::permitted($request->user());

        $eligible = array_values(array_filter(
            $permitted,
            static fn ($definition): bool => in_array(
                $definition->aggregation,
                [Aggregation::ADDITIVE, Aggregation::SEMI_ADDITIVE],
                true,
            ),
        ));

        // In ENTITIES' order rather than the dimension registry's, because this list is read to
        // build a picker and the registry is ordered for its own reasons.
        $entities = array_values(array_filter(array_map(
            static fn (string $id) => DimensionRegistry::has($id) ? DimensionRegistry::get($id) : null,
            self::ENTITIES,
        )));

        return response()->json([
            'data' => [
                'metrics' => $eligible,
                'entities' => $entities,
                'classes' => AbcClass::catalogue(),
                'default_thresholds' => AbcThresholds::default(),
            ],
            'meta' => [
                'eligible' => count($eligible),
                'of' => count($permitted),
                // Named, because an interface that simply omits a figure the owner expects to
                // rank by leaves them looking for it. The reason is the figure's own class.
                'ineligible_aggregations' => [Aggregation::NON_ADDITIVE, Aggregation::RATIO],
                'eligibility' => 'A figure can be classified only where the parts add to the whole, because a cumulative share is a share of a total. Distinct counts and ratios have no parts to apportion.',
                'eligibility_ar' => 'لا يمكن تصنيف رقم إلا إذا كانت أجزاؤه تُجمَع إلى كله، لأن الحصة التراكمية حصةٌ من إجمالي. أما العدّ المميَّز والنسب فلا أجزاء لها تُقسَّم.',
                // Suggested, not enforced. The engine accepts any dimension its fact source
                // supports; these are the entity kinds §32 names, which is what a screen offers.
                'entities_are_suggestions' => true,
            ],
        ]);
    }

    public function index(AbcRequest $request): JsonResponse
    {
        $query = $request->analyticsQuery();
        $context = $request->metricContext();
        $thresholds = $request->thresholds();
        $mode = $request->comparison();

        if ($mode !== ComparisonMode::NONE) {
            $comparison = $this->abc->compare(
                $query,
                $context,
                $thresholds,
                $mode,
                $request->input('compare_start'),
                $request->input('compare_end'),
            );

            return response()->json([
                'data' => [
                    'current' => $comparison['current'],
                    'comparison' => $comparison['comparison'],
                    'movements' => $comparison['movements'],
                    'paired' => $comparison['paired'],
                ],
                'meta' => ['comparison' => $comparison['meta'], 'query' => $query],
            ]);
        }

        $answer = $this->abc->run($query, $context, $thresholds);

        return response()->json([
            'data' => $answer['ranking']->paged($query->offset, $query->limit),
            'meta' => [...$answer['result']->meta, 'query' => $query],
        ]);
    }
}
