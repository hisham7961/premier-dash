<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\InventoryMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\ProvenanceLine;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Intelligence\Reorder\Decision;
use App\Domain\Intelligence\Reorder\DecisionLog;
use App\Domain\Intelligence\Reorder\InventoryPosition;
use App\Domain\Intelligence\Reorder\PolicyReader;
use App\Domain\Intelligence\Reorder\ReorderEngine;
use App\Domain\Intelligence\Reorder\ReorderRecommendation;
use App\Domain\Reporting\MissingPdfBrowser;
use App\Domain\Reporting\ReorderView;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Reporting\ReportWriter;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReorderDecisionRequest;
use App\Http\Requests\ReorderExportRequest;
use App\Http\Requests\ReorderHistoryRequest;
use App\Http\Requests\ReorderRequest;
use App\Http\Support\GateWords;
use App\Http\Support\WaitingChanges;
use App\Http\Support\Words;
use App\Models\Approval;
use App\Models\Company;
use App\Models\Product;
use App\Models\ReorderDecision;
use App\Models\User;
use App\Providers\Intelligence\BuyingDecisions;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * V3 §34: what to buy, how much of it, why — and what somebody here decided about it.
 *
 * Read-only against Odoo, like everything else. Nothing on these routes creates a purchase order
 * anywhere: a recommendation is an argument an owner reads and acts on in their own purchasing
 * system, and §58 forbids the alternative outright. The decision routes write to this platform's
 * own table and to nothing else — that is what §34 means by a *local* approval.
 *
 * Behind `inventory.view`. The demand behind a quantity needs `sales.view` as well, which is not
 * on the route: a reader who holds the first and not the second gets the shelf, the supplier's wait
 * and a refusal naming the permission the quantity needed, rather than a 403 on the whole screen or
 * — worse — a quantity computed as though nothing were selling. Deciding needs
 * `inventory.decide_reorder` on top, because looking at a recommendation and committing somebody's
 * money to it are different acts. A decision passes the gate every approval passes, and where the
 * business wants two people it waits there until the second has answered.
 */
class ReorderController extends Controller
{
    public function __construct(
        private readonly ReorderEngine $engine,
        private readonly PolicyReader $policies,
        private readonly InventoryMetrics $inventory,
        private readonly DecisionLog $decisions,
        private readonly BuyingDecisions $buying,
        private readonly WaitingChanges $changes,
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
        $standing = $this->decisions->current($products, $context);
        $waiting = $this->waiting($products, $context, $request->user());

        return response()->json([
            'data' => $request->groupBy() === 'supplier'
                ? $this->bySupplier($kept, $budgets['suppliers'], $standing, $waiting)
                : array_map(fn (ReorderRecommendation $r): array => $this->payload($r, $standing, $waiting), $kept),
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
                // What choosing a band would show, so it is counted before one is chosen.
                'by_risk' => $this->byRisk($this->filtered($recommendations, [], $request->actionableOnly())),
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
                'decision_statuses' => ReorderDecision::STATUSES,
                'can_decide' => $request->user()->hasPermission(Permissions::INVENTORY_DECIDE_REORDER),
                // One person decides, unless the business has asked for two.
                'needs_somebody_else' => ApprovalOperation::needsASecondPerson(ApprovalOperation::REORDER_APPROVE),
            ],
        ]);
    }

    /**
     * Record what somebody decided about one recommendation. §34's local approval, rejection and note.
     *
     * The decision is filed against whatever the engine says at this moment, recomputed here rather
     * than taken from the client: a quantity a caller supplies is a quantity a caller can invent,
     * and the whole value of storing the figure is that it is the one the arithmetic produced.
     *
     * Where the client tells us which figure it had on screen and that figure has since moved, the
     * decision is refused with both numbers rather than recorded against the new one. An owner
     * clicking approve on 200 units has not approved 240, and a screen that files the 240 under
     * their name because it refreshed between the render and the click has forged a decision.
     *
     * With `seen_digest` they answer a request somebody else is waiting on, for the figures in that
     * request. Where the decision takes a second person and this is the first, it waits: 202, with
     * the request in place of a decision.
     */
    public function decide(ReorderDecisionRequest $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::INVENTORY_DECIDE_REORDER), 403);

        $context = $request->metricContext();
        $companyId = $request->companyId();
        $productId = $request->productId();

        if (! in_array($companyId, $context->companyIds, true)) {
            return response()->json([
                'error' => 'company_out_of_scope',
                'message' => 'That company is not one you have been granted, so a decision cannot be '
                    .'filed against it.',
                'message_ar' => 'تلك الشركة ليست ضمن ما مُنحت، فلا يمكن تسجيل قرار عليها.',
            ], 403);
        }

        $scoped = $context->withCompanies([$companyId]);
        $product = Product::query()->find($productId);

        if ($product === null) {
            return response()->json([
                'error' => 'unknown_product',
                'message' => 'No product with that id is in the data you can see.',
                'message_ar' => 'لا يوجد منتج بهذا المعرّف ضمن البيانات التي يمكنك رؤيتها.',
            ], 422);
        }

        $status = $request->status();

        /*
         * A withdrawal is not a decision about a figure, so it stores none and does not need one
         * computed. Running a forecast to record "never mind" would be work done to fill a column
         * that the log deliberately leaves empty.
         */
        $against = $status === ReorderDecision::CLEARED
            ? null
            : ($this->engine->recommend([$productId], $scoped)[$companyId][$productId] ?? null);

        $user = $request->user();
        $seen = $request->seenDigest();

        // What was approved is ordered on that approval, for the figures it was given for.
        $answer = $status === ReorderDecision::ORDERED
            ? $this->buying->order($scoped, $product, $user, self::asShown($request->againstQuantity()), $request->note(), $request->reference())
            : null;

        if ($answer === null) {
            // Whoever answers a request answers for its figures, which do not move.
            $stale = $seen === null ? $this->staleFigure($request->againstQuantity(), $against) : null;

            if ($stale !== null) {
                return response()->json($stale, 409);
            }

            $answer = $this->buying->decide($scoped, $product, $status, $user, $against, $request->note(), $request->reference(), $seen);
        }

        [$decision, $problems, $waits] = $answer;

        if ($problems !== []) {
            return GateWords::refusal($problems, 'planning', $seen, $waits?->payload_digest);
        }

        // Taking back what waited decides nothing: whatever stood before stands.
        $stands = $decision ?? $this->decisions->current([$productId], $scoped)[$companyId][$productId] ?? null;

        return response()->json([
            'data' => [
                'decision' => $stands?->jsonSerialize(),
                'recommendation' => $against?->jsonSerialize(),
                'waiting' => $waits === null ? null : $this->waitingSaid($waits, $user),
            ],
            'meta' => [
                'waits' => $waits === null ? null : Words::text('planning.buying_waits_for_somebody_else'),
                'never_creates_purchase_orders' => 'This status is this platform\'s own. No purchase '
                    .'order was raised and nothing was written to Odoo.',
                'never_creates_purchase_orders_ar' => 'هذه الحالة خاصة بهذه المنصّة. لم يُنشأ طلب شراء '
                    .'ولم يُكتب شيء في أودو.',
            ],
        ], match (true) {
            $waits !== null => 202,
            $decision === null => 200,
            default => 201,
        });
    }

    /**
     * The decision that stands for each product, per company. §34's record, read back.
     */
    public function decisions(ReorderRequest $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::INVENTORY_VIEW), 403);

        $context = $request->metricContext();
        $standing = $this->decisions->current($request->productIds(), $context);
        $flat = [];

        foreach ($standing as $byProduct) {
            foreach ($byProduct as $decision) {
                $flat[] = $decision->jsonSerialize();
            }
        }

        return response()->json([
            'data' => $flat,
            'meta' => [
                'companies' => $context->companyIds,
                'products_asked' => count($request->productIds()),
                'decisions' => count($flat),
                'open' => count(array_filter($flat, static fn (array $d): bool => $d['open'] === true)),
                'statuses' => ReorderDecision::STATUSES,
                'can_decide' => $request->user()->hasPermission(Permissions::INVENTORY_DECIDE_REORDER),
            ],
        ]);
    }

    /**
     * Every decision ever taken about one product in one company, newest first.
     *
     * The sequence is the point. "Approved at two hundred, cleared, approved again at two hundred
     * and forty" is a different story from "approved", and only the log tells it.
     */
    public function history(ReorderHistoryRequest $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::INVENTORY_VIEW), 403);

        $context = $request->metricContext();
        $companyId = $request->companyId();

        if (! in_array($companyId, $context->companyIds, true)) {
            return response()->json([
                'error' => 'company_out_of_scope',
                'message' => 'That company is not one you have been granted.',
                'message_ar' => 'تلك الشركة ليست ضمن ما مُنحت.',
            ], 403);
        }

        $log = $this->decisions->history($companyId, $request->productId(), $context);

        return response()->json([
            'data' => array_map(
                static fn (Decision $decision): array => $decision->jsonSerialize(),
                $log,
            ),
            'meta' => [
                'company_id' => $companyId,
                'product_id' => $request->productId(),
                'decisions' => count($log),
                'append_only' => 'Nothing in this log is edited or deleted. A change of mind is a new '
                    .'entry, so the sequence of decisions survives.',
                'append_only_ar' => 'لا يُعدَّل شيء في هذا السجل ولا يُحذف. وتغيير الرأي قيد جديد، '
                    .'فيبقى تسلسل القرارات.',
            ],
        ]);
    }

    /**
     * §34's export: the same list, as a file, through the same audit trail as every other export.
     *
     * Two permissions, as everywhere else here: `inventory.view` to see a stock figure at all and
     * `reports.export` to carry it out of the building. The file is the question the screen asked —
     * the same products, the same risk filter — re-run rather than re-specified, so a file cannot
     * disagree with the table it came from.
     */
    public function export(ReorderExportRequest $request, ReorderView $view, ReportRunner $runner): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::INVENTORY_VIEW), 403);

        $format = $request->fileFormat();

        if ($format === 'pdf' && ReportWriter::browser() === null) {
            return response()->json([...MissingPdfBrowser::answer(), 'formats' => ['csv', 'xlsx']], 503);
        }

        $context = $request->metricContext();
        $asked = $request->productIds();
        $products = $asked === [] ? $this->lowStockCandidates($context) : $asked;

        $kept = $this->filtered(
            $this->engine->recommend($products, $context),
            $request->risks(),
            $request->actionableOnly(),
        );
        $standing = $this->decisions->current($products, $context);
        $names = Company::query()
            ->whereIn('id', $context->companyIds)
            ->get()
            ->mapWithKeys(static fn (Company $c): array => [$c->id => $c->displayName()])
            ->all();

        $export = $runner->runView(
            $request->user(),
            $format,
            // The question itself goes on the audit row: "somebody exported a reorder list" is not
            // an answer to "which stock levels left the building"; this is.
            [
                'view' => 'reorder',
                'companies' => $context->companyIds,
                'products' => $products,
                'products_from' => $asked === [] ? 'low_stock_list' : 'request',
                'risk' => $request->risks(),
                'actionable_only' => $request->actionableOnly(),
            ],
            [
                'locale' => app()->getLocale(),
                'period' => CarbonImmutable::now(BusinessTime::zone())->toDateString(),
                'companies' => implode(', ', $names),
                'generated' => CarbonImmutable::now(BusinessTime::zone())->format('Y-m-d H:i'),
                'synced' => $this->syncedAt(),
            ],
            fn (string $locale): array => $view->build($kept, $standing, $names, $locale),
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
                'recommendations' => count($kept),
                'retention_hours' => (int) config('premier.exports.retention_hours', 48),
                'never_creates_purchase_orders' => 'A file of recommendations. Nothing in it was '
                    .'ordered, and nothing was written to Odoo.',
                'never_creates_purchase_orders_ar' => 'ملف توصيات. لم يُطلب شيء منه ولم يُكتب شيء '
                    .'في أودو.',
            ],
        ], 201);
    }

    /**
     * Whether the figure the caller was looking at is still the figure, and what to say if not.
     *
     * Compared at the scale the figure was published at rather than at full internal precision, and
     * at the same scale {@see Decision::movedSince()} uses — the client was shown three decimal
     * places, so three decimal places is what it can agree or disagree with. Comparing the
     * untruncated value would refuse every decision ever taken, and the two comparisons disagreeing
     * would accept a decision at the door and then report it as stale on the very next read.
     *
     * @return array<string, mixed>|null
     */
    private function staleFigure(?string $sent, ?ReorderRecommendation $against): ?array
    {
        if ($sent === null) {
            return null;
        }

        $live = Decision::figuresOf($against)['quantity'];
        $claimed = self::asShown($sent);

        if ($live === $claimed) {
            return null;
        }

        return [
            'error' => 'figure_moved',
            'message' => 'The recommendation no longer asks for that quantity, so the decision was '
                .'not recorded. Look at the figure below and decide again.',
            'message_ar' => 'لم تعد التوصية تطلب تلك الكمية، فلم يُسجَّل القرار. انظر الرقم أدناه '
                .'وقرّر من جديد.',
            'you_saw' => $claimed,
            'it_now_asks' => $live,
            'recommendation' => $against?->jsonSerialize(),
        ];
    }

    /** A quantity a client sends back, at the places it was shown with. */
    private static function asShown(?string $sent): ?string
    {
        return $sent === null ? null : (string) BigDecimal::of($sent)->toScale(Decision::SHOWN, RoundingMode::HalfUp);
    }

    /**
     * What waits for somebody's answer, by company and then by product.
     *
     * @param  list<int>  $products
     * @return array<int, array<int, array<string, mixed>>>
     */
    private function waiting(array $products, MetricContext $context, User $reader): array
    {
        $out = [];

        foreach ($products === [] ? [] : $this->buying->waitingAt($context->companyIds, $products) as $one) {
            $out[(int) $one->company_id][(int) $one->subject_id] ??= $this->waitingSaid($one, $reader);
        }

        return $out;
    }

    /**
     * One request that waits. That it waits and who asked is for everybody who sees the product; what
     * was asked is for whoever asked it or may decide it.
     *
     * @return array<string, mixed>
     */
    private function waitingSaid(Approval $request, User $reader): array
    {
        $said = $this->changes->of([$request], $reader, inWords: false)[0];
        $may = $said['is_mine'] || $said['may_withdraw'];

        return [
            ...$said,
            'request_note' => $may ? $said['request_note'] : null,
            'asked' => $may ? array_intersect_key((array) $request->payload, ['decision' => 1, 'quantity' => 1, 'unit' => 1, 'reference' => 1]) : null,
        ];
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
     * One recommendation, with whatever stands decided about it.
     *
     * The decision travels with the figure rather than on a parallel list, because the question a
     * screen asks is "what about this product" and a client that has to join two arrays to answer
     * it will eventually join them wrongly.
     *
     * @param  array<int, array<int, Decision>>  $standing
     * @param  array<int, array<int, array<string, mixed>>>  $waiting
     * @return array<string, mixed>
     */
    private function payload(ReorderRecommendation $recommendation, array $standing, array $waiting): array
    {
        $decision = $standing[$recommendation->companyId][$recommendation->productId] ?? null;

        return [
            ...$recommendation->jsonSerialize(),
            'decision' => $decision?->jsonSerialize(),
            // Null where nothing has moved, which is the common case and reads as silence.
            'decision_moved' => $decision?->movedSince($recommendation->suggestedQuantity),
            'waiting' => $waiting[$recommendation->companyId][$recommendation->productId] ?? null,
        ];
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
     * @param  array<int, array<int, Decision>>  $standing
     * @param  array<int, array<int, array<string, mixed>>>  $waiting
     * @return list<array<string, mixed>>
     */
    private function bySupplier(array $kept, array $supplierBudgets, array $standing, array $waiting): array
    {
        $groups = [];

        foreach ($kept as $recommendation) {
            $id = $recommendation->leadTime->supplierId;
            $key = $id === null ? 'unknown' : (string) $id;

            $groups[$key]['supplier_id'] ??= $id;
            $groups[$key]['supplier'] ??= $recommendation->leadTime->supplierName;
            $groups[$key]['company_ids'][$recommendation->companyId] = true;
            $groups[$key]['items'][] = $this->payload($recommendation, $standing, $waiting);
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
                'decided' => count(array_filter(
                    $group['items'],
                    static fn (array $item): bool => ($item['decision'] ?? null) !== null,
                )),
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
