<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\Argument;
use App\Domain\Ai\Tools\EngineReading;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Analytics\Kpi\InventoryMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Reorder\InventoryPosition;
use App\Domain\Intelligence\Reorder\ReorderEngine;
use App\Domain\Intelligence\Reorder\ReorderRecommendation;

/**
 * §33 and §34's computed reorder, so the assistant can answer *"which products should I reorder?"*
 *
 * §41's third example question, and the one with the sharpest rule attached to it: §58 says *"Never
 * automatically create purchase orders."* Nothing in this tool writes anywhere. It computes a
 * recommendation and hands it back, and the payload says so in both languages so the sentence
 * reaches the reader rather than only the specification.
 *
 * The arithmetic is `ReorderEngine`, the same class `/inventory/reorder` calls — demand measured
 * from the product's own sales history, the supplier's measured wait, a safety stock from the
 * variability of that demand, and a quantity rounded up to the supplier's packaging. None of it is
 * computed here and none of it is left to the model: §15 forbids delegating the maths, and a model
 * asked to size an order from a shelf figure and a sentence will produce a number that looks right.
 *
 * ## Why it answers with a watch list by default
 *
 * Reading the forecast over a whole catalogue is not a synchronous answer, so with no products named
 * the tool asks the same question the screen does: the configured low-stock list. That list has a
 * limitation worth repeating in the answer — it needs a threshold somebody typed, and §34's whole
 * argument is that a reorder point should be computed instead — so a product with no threshold does
 * not appear unless it is named. The payload says which set it used.
 *
 * ## The two permissions
 *
 * The tool is behind `inventory.view`, as the route is. The demand behind a quantity needs
 * `sales.view` as well, and a reader holding the first and not the second gets the shelf, the
 * supplier's wait and a refusal naming the permission the quantity needed — never a quantity
 * computed as though nothing were selling. That behaviour is the engine's, and it is left alone.
 */
final class ReorderTool implements AiTool
{
    /** Rows sent back. The question is what to order next, not the whole catalogue. */
    private const MAX_ROWS = 20;

    public function __construct(
        private readonly ReorderEngine $engine,
        private readonly InventoryMetrics $inventory,
    ) {}

    public function key(): string
    {
        return 'reorder_suggestions';
    }

    public function purpose(): string
    {
        return 'What to reorder and how much: a computed reorder point and suggested quantity per '
            .'product, from measured demand, the supplier\'s measured lead time, a safety stock '
            .'taken from the variability of that demand, and the supplier\'s packaging. Also the '
            .'risk of each line (out of stock now, below the reorder point, due soon, fine) and the '
            .'date the shelf is expected to empty. With no products named it reads the low-stock '
            .'watch list. Nothing here writes to the accounting system or raises a purchase order.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'product_ids' => [
                    'type' => 'array',
                    'items' => ['type' => 'integer'],
                    'description' => 'Specific products to size, by internal id. Omit to read the '
                        .'low-stock watch list, which is what the screen does.',
                ],
                'actionable_only' => [
                    'type' => 'boolean',
                    'description' => 'Return only lines that call for an order now. Defaults to false, '
                        .'so a product that is fine is visible as being fine.',
                ],
                'limit' => [
                    'type' => 'integer',
                    'minimum' => 1,
                    'maximum' => self::MAX_ROWS,
                    'description' => 'How many lines to return, worst risk first. Defaults to 10.',
                ],
            ],
            'required' => [],
            'additionalProperties' => false,
        ];
    }

    public function ceiling(): string
    {
        // Named products with quantities and supplier lead times.
        return Classification::CONFIDENTIAL;
    }

    public function permission(): ?string
    {
        return Permissions::INVENTORY_VIEW;
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        if ($context->companyIds() === []) {
            throw ToolRefused::noCompanies();
        }

        // The engine reads history for itself; the context's own window is irrelevant to a
        // question about what is on the shelf now, so it is given today both ways rather than
        // whatever period the conversation happened to be about.
        $today = EngineReading::range([], 'today');
        $metricContext = MetricContext::from(
            app(CompanyContext::class),
            $today,
            $context->currency,
            false,
        );

        $asked = $this->products($arguments);
        $products = $asked === [] ? $this->watchList($metricContext) : $asked;

        if ($products === []) {
            return $this->nothingToSize($metricContext, $today);
        }

        $limit = Argument::whole($arguments, 'limit', 10, 1, self::MAX_ROWS);
        $actionableOnly = ($arguments['actionable_only'] ?? false) === true;

        $kept = $this->worstFirst($this->engine->recommend($products, $metricContext), $actionableOnly);
        $rows = array_slice($kept, 0, $limit);

        $entities = [];
        $sources = [];
        $payload = [];

        foreach ($rows as $recommendation) {
            $payload[] = EngineReading::plain($recommendation->jsonSerialize());
            $entities[] = ['kind' => 'product', 'id' => $recommendation->productId, 'name' => $recommendation->productName];
            $sources[] = ['kind' => 'product', 'id' => $recommendation->productId, 'label' => $recommendation->productName];
        }

        return new ToolResult(
            data: [
                'products_asked' => count($products),
                'products_from' => $asked === [] ? 'low_stock_watch_list' : 'named_in_the_question',
                'recommendations' => count($kept),
                'actionable' => count(array_filter(
                    $kept,
                    static fn (ReorderRecommendation $r): bool => $r->actionable(),
                )),
                'by_risk' => $this->byRisk($kept),
                'estimated_cost' => EngineReading::plain(ReorderRecommendation::totalByCurrency($kept)),
                'rows_returned' => count($payload),
                'rows_capped_at' => self::MAX_ROWS,
                'lines' => $payload,
                'risks' => ReorderRecommendation::RISKS,
                'position' => EngineReading::plain(InventoryPosition::definition()),
                'history_months' => ReorderEngine::HISTORY_MONTHS,
            ],
            classification: $entities === [] ? Classification::INTERNAL : Classification::CONFIDENTIAL,
            entities: $entities,
            sources: $sources,
            note: [
                'en' => 'These are recommendations. Nothing here writes to the accounting system or '
                    .'raises a purchase order.'
                    .($asked === [] ? ' Only products on the low-stock watch list were read, so a '
                        .'product with no threshold set is not in this answer.' : ''),
                'ar' => 'هذه توصيات. ولا شيء هنا يكتب في النظام المحاسبي أو ينشئ طلب شراء.'
                    .($asked === [] ? ' ولم تُقرأ إلا منتجات قائمة المخزون المنخفض، فالمنتج بلا حدٍّ '
                        .'مضبوط ليس في هذه الإجابة.' : ''),
            ],
            direction: 'Lead with the lines whose risk is highest and say what each quantity is '
                .'built from — the measured demand, the supplier\'s wait and the safety stock — '
                .'rather than presenting a bare number. Where a line reports a figure as '
                .'unavailable, say which input was missing instead of filling it in: a quantity '
                .'computed as though nothing were selling is worse than no quantity. Never say an '
                .'order has been placed, and do not offer to place one. A cost is an estimate from '
                .'the last agreed purchase price and is reported per currency, never summed across '
                .'currencies.',
        );
    }

    // ------------------------------------------------------------------ helpers

    /**
     * @param  array<string, mixed>  $arguments
     * @return list<int>
     */
    private function products(array $arguments): array
    {
        $asked = $arguments['product_ids'] ?? null;

        if (! is_array($asked)) {
            return [];
        }

        $ids = [];

        foreach ($asked as $id) {
            if (is_int($id) && $id > 0) {
                $ids[] = $id;
            }
        }

        if (count($ids) > ReorderEngine::MAX_PRODUCTS) {
            throw ToolRefused::badArguments(
                'At most '.ReorderEngine::MAX_PRODUCTS.' products can be sized in one answer.'
            );
        }

        return array_values(array_unique($ids));
    }

    /** @return list<int> */
    private function watchList(MetricContext $context): array
    {
        return array_values(array_unique(array_map(
            static fn (array $row): int => (int) $row['product_id'],
            $this->inventory->lowStock($context, ReorderEngine::MAX_PRODUCTS),
        )));
    }

    /**
     * Flattened and ordered by risk, because the answer is read top down.
     *
     * @param  array<int, array<int, ReorderRecommendation>>  $recommendations
     * @return list<ReorderRecommendation>
     */
    private function worstFirst(array $recommendations, bool $actionableOnly): array
    {
        $flat = [];

        foreach ($recommendations as $byProduct) {
            foreach ($byProduct as $recommendation) {
                if ($actionableOnly && ! $recommendation->actionable()) {
                    continue;
                }

                $flat[] = $recommendation;
            }
        }

        $order = array_flip(ReorderRecommendation::RISKS);

        usort($flat, static fn (ReorderRecommendation $a, ReorderRecommendation $b): int => ($order[$a->risk] ?? 99) <=> ($order[$b->risk] ?? 99));

        return $flat;
    }

    /**
     * @param  list<ReorderRecommendation>  $kept
     * @return array<string, int>
     */
    private function byRisk(array $kept): array
    {
        $counts = array_fill_keys(ReorderRecommendation::RISKS, 0);

        foreach ($kept as $recommendation) {
            $counts[$recommendation->risk] = ($counts[$recommendation->risk] ?? 0) + 1;
        }

        return $counts;
    }

    /** Nothing on the watch list is a fact, not an empty table. */
    private function nothingToSize(MetricContext $context, DateRange $today): ToolResult
    {
        return new ToolResult(
            data: [
                'products_asked' => 0,
                'products_from' => 'low_stock_watch_list',
                'recommendations' => 0,
                'as_at' => $today->endDate(),
                'companies' => $context->companyIds,
                'lines' => [],
            ],
            classification: Classification::INTERNAL,
            note: [
                'en' => 'No product in scope is on the low-stock watch list, which needs a threshold '
                    .'somebody set. That is not the same as nothing needing to be reordered: name '
                    .'the products to size them.',
                'ar' => 'لا منتج ضمن النطاق على قائمة المخزون المنخفض، وهي تحتاج حدّاً يضبطه شخص. '
                    .'وهذا ليس كقولنا إنه لا شيء يحتاج إعادة طلب: سمِّ المنتجات ليُحسب لها.',
            ],
            direction: 'Say that the watch list is empty and what that does and does not mean. Do '
                .'not report it as "stock is healthy".',
        );
    }
}
