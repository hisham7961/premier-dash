<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\InventoryMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\Reorder\InventoryPosition;
use App\Domain\Intelligence\Reorder\PolicyReader;
use App\Domain\Intelligence\Reorder\ReorderEngine;
use App\Domain\Intelligence\Reorder\ReorderRecommendation;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReorderRequest;
use Illuminate\Http\JsonResponse;

/**
 * V3 §34: what to buy, how much of it, and why — per company and product.
 *
 * Read-only, like everything else here. Nothing on this route creates a purchase order anywhere,
 * in this platform or in Odoo: a recommendation is an argument an owner reads and acts on in their
 * own purchasing system, and §58 forbids the alternative outright.
 *
 * Behind `inventory.view`. The demand behind a quantity needs `sales.view` as well, which is not
 * on the route: a reader who holds the first and not the second gets the shelf, the supplier's wait
 * and a refusal naming the permission the quantity needed, rather than a 403 on the whole screen or
 * — worse — a quantity computed as though nothing were selling.
 */
class ReorderController extends Controller
{
    public function __construct(
        private readonly ReorderEngine $engine,
        private readonly PolicyReader $policies,
        private readonly InventoryMetrics $inventory,
    ) {}

    public function index(ReorderRequest $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::INVENTORY_VIEW), 403);

        $context = $request->metricContext();
        $asked = $request->productIds();
        $products = $asked === [] ? $this->lowStockCandidates($context) : $asked;

        $recommendations = $this->engine->recommend($products, $context);
        $kept = $this->filtered($recommendations, $request->risks(), $request->actionableOnly());
        $budgets = $this->policies->budgets($context);

        return response()->json([
            'data' => $request->groupBy() === 'supplier'
                ? $this->bySupplier($kept, $budgets['suppliers'])
                : array_map(static fn (ReorderRecommendation $r): array => $r->jsonSerialize(), $kept),
            'meta' => [
                'grouped_by' => $request->groupBy(),
                'companies' => $context->companyIds,
                'products_asked' => count($products),
                'products_from' => $asked === [] ? 'low_stock_list' : 'request',
                'recommendations' => count($kept),
                'actionable' => count(array_filter(
                    $kept,
                    static fn (ReorderRecommendation $r): bool => $r->actionable(),
                )),
                'by_risk' => $this->byRisk($kept),
                'estimated_cost' => ReorderRecommendation::totalByCurrency($kept),
                'company_budgets' => $budgets['companies'],
                /*
                 * §34 lists a purchase budget among the inputs, and this is as far as a budget can
                 * honestly be taken here: `inventory_thresholds.purchase_budget` carries no
                 * currency, while a cost is in the currency its last purchase order was agreed in.
                 * Reported side by side for a reader to judge, never subtracted — a remaining
                 * budget computed across currencies is a figure with no meaning, and dropping lines
                 * to fit a budget would be the platform deciding what not to buy.
                 */
                'budgets_are_not_enforced' => 'A budget is reported beside the cost, not applied to '
                    .'it: no recommendation is withheld to fit one, and no remaining figure is '
                    .'computed across currencies.',
                'budgets_are_not_enforced_ar' => 'تُعرض الميزانية بجانب التكلفة لا تُطبَّق عليها: '
                    .'لا تُحجب توصية لتناسبها، ولا يُحسب متبقٍّ عبر عملات مختلفة.',
                'position' => InventoryPosition::definition(),
                'history_months' => ReorderEngine::HISTORY_MONTHS,
                'horizon' => ReorderEngine::HORIZON,
                'max_products' => ReorderEngine::MAX_PRODUCTS,
                // Said on the payload rather than only in the documentation, because this is the
                // one screen in the platform where a reader might reasonably expect otherwise.
                'never_creates_purchase_orders' => 'These are recommendations. Nothing here writes '
                    .'to Odoo or raises a purchase order.',
                'never_creates_purchase_orders_ar' => 'هذه توصيات. ولا شيء هنا يكتب في أودو أو '
                    .'ينشئ طلب شراء.',
                'risks' => ReorderRecommendation::RISKS,
            ],
        ]);
    }

    /**
     * The products a reorder question is about when the caller names none.
     *
     * The configured low-stock list, which is the set an owner already watches. Its limitation is
     * worth stating: that list needs a threshold somebody typed, and §34's whole argument is that a
     * reorder point should be computed instead — so a product with no threshold never appears here
     * and has to be named. Reading the forecast over a whole catalogue is not a synchronous answer,
     * which is why the default is a watch list rather than everything.
     *
     * @return list<int>
     */
    private function lowStockCandidates(MetricContext $context): array
    {
        return array_values(array_unique(array_map(
            static fn (array $row): int => (int) $row['product_id'],
            $this->inventory->lowStock($context, ReorderEngine::MAX_PRODUCTS),
        )));
    }

    /**
     * @param  array<int, array<int, ReorderRecommendation>>  $recommendations
     * @param  list<string>  $risks
     * @return list<ReorderRecommendation>
     */
    private function filtered(array $recommendations, array $risks, bool $actionableOnly): array
    {
        $out = [];

        foreach ($recommendations as $byProduct) {
            foreach ($byProduct as $recommendation) {
                if ($risks !== [] && ! in_array($recommendation->risk, $risks, true)) {
                    continue;
                }

                if ($actionableOnly && ! $recommendation->actionable()) {
                    continue;
                }

                $out[] = $recommendation;
            }
        }

        // Worst first: a reorder list is read from the top, and what is already out of stock is
        // what an owner wants to see before anything else.
        usort($out, static function (ReorderRecommendation $a, ReorderRecommendation $b): int {
            return [array_search($a->risk, ReorderRecommendation::RISKS, true), $a->productName]
                <=> [array_search($b->risk, ReorderRecommendation::RISKS, true), $b->productName];
        });

        return $out;
    }

    /**
     * §34's supplier-grouped report.
     *
     * A purchase order goes to one supplier, so this is the shape the work is actually done in. The
     * supplier is the one this company's own purchase history names, which means a product whose
     * wait could not be measured has no supplier to group under and appears under "unknown" rather
     * than being dropped: a product nobody has bought before is exactly the one worth noticing.
     *
     * @param  list<ReorderRecommendation>  $kept
     * @param  array<int, string>  $supplierBudgets
     * @return list<array<string, mixed>>
     */
    private function bySupplier(array $kept, array $supplierBudgets): array
    {
        $groups = [];

        foreach ($kept as $recommendation) {
            $id = $recommendation->leadTime->supplierId;
            $key = $id === null ? 'unknown' : (string) $id;

            $groups[$key]['supplier_id'] ??= $id;
            $groups[$key]['supplier'] ??= $recommendation->leadTime->supplierName;
            $groups[$key]['company_ids'][$recommendation->companyId] = true;
            $groups[$key]['items'][] = $recommendation->jsonSerialize();
            $groups[$key]['recommendations'][] = $recommendation;
        }

        return array_values(array_map(static function (array $group) use ($supplierBudgets): array {
            $id = $group['supplier_id'];

            return [
                'supplier_id' => $id,
                'supplier' => $group['supplier'] ?? null,
                'company_ids' => array_keys($group['company_ids']),
                'items' => $group['items'],
                'count' => count($group['items']),
                'actionable' => count(array_filter(
                    $group['recommendations'],
                    static fn (ReorderRecommendation $r): bool => $r->actionable(),
                )),
                'estimated_cost' => ReorderRecommendation::totalByCurrency($group['recommendations']),
                'purchase_budget' => $id === null ? null : ($supplierBudgets[$id] ?? null),
            ];
        }, $groups));
    }

    /**
     * @param  list<ReorderRecommendation>  $kept
     * @return array<string, int>
     */
    private function byRisk(array $kept): array
    {
        $out = array_fill_keys(ReorderRecommendation::RISKS, 0);

        foreach ($kept as $recommendation) {
            $out[$recommendation->risk]++;
        }

        return $out;
    }
}
