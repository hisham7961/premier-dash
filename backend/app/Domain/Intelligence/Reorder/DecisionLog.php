<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Reorder;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Models\ReorderDecision;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Reads and writes V3 §34's local decisions, inside one company's scope and never across it.
 *
 * The table is append-only, so "the decision on this product" is a question about the latest row
 * rather than a column. That is done in SQL with a window function rather than in PHP over every
 * row ever written: a product decided about weekly for two years has a hundred rows and only the
 * last one is an answer.
 *
 * ## Scope
 *
 * Every read is filtered to the companies in the caller's `MetricContext`, which
 * `ResolveCompanyContext` has already intersected with what the user was granted. Every write
 * checks the company the same way before it inserts, because a decision is the one thing here that
 * changes state, and a decision filed against a company the author cannot see would be invisible to
 * them and binding on somebody else.
 *
 * ## Who decides
 *
 * Not asked here. A decision to buy, or not to, passes the one gate every approval on this platform
 * passes (`ApprovalGate`, by `BuyingDecisions` in `Providers\Intelligence`), and what it answered is
 * written down by {@see self::keep()}.
 */
final class DecisionLog
{
    /**
     * Record a decision, against whatever the recommendation said at this moment.
     *
     * The recommendation is optional: a product the engine refused to size can still be decided
     * about, and a decision with no figure behind it is more honest than one with a figure invented
     * to fill the column.
     */
    public function record(
        MetricContext $context,
        int $companyId,
        int $productId,
        string $status,
        User $by,
        ?string $note = null,
        ?string $reference = null,
        ?ReorderRecommendation $against = null,
    ): ?Decision {
        if (! in_array($companyId, $context->companyIds, true)) {
            return null;
        }

        if (! in_array($status, ReorderDecision::STATUSES, true)) {
            return null;
        }

        $row = ReorderDecision::query()->create([
            'company_id' => $companyId,
            'product_id' => $productId,
            'status' => $status,
            'note' => $note,
            'reference' => $reference,
            // A cleared decision is a withdrawal, not a decision about a figure, so it records none:
            // keeping the quantity would leave a row that reads as though 240 units were cleared.
            'quantity' => $status === ReorderDecision::CLEARED
                ? null
                : $against?->suggestedQuantity?->__toString(),
            'reorder_point' => $status === ReorderDecision::CLEARED
                ? null
                : $against?->reorderPoint?->__toString(),
            'cost' => $status === ReorderDecision::CLEARED
                ? null
                : $against?->estimatedCost?->__toString(),
            'cost_currency' => $status === ReorderDecision::CLEARED ? null : $against?->costCurrency,
            'risk' => $status === ReorderDecision::CLEARED ? null : $against?->risk,
            'decided_by' => $by->id,
            'decided_at' => CarbonImmutable::now(),
        ]);

        return $this->one((int) $row->id, $context);
    }

    /**
     * Write down what was answered to a request, with the figures the request held.
     *
     * The company is not looked up again: whoever answered was held to it by the request itself. One
     * answer is one row, however often it is handed over.
     *
     * @param  array{quantity: string|null, reorder_point: string|null, cost: string|null, cost_currency: string|null, risk: string|null}  $figures  as {@see Decision::figuresOf()} gives them
     */
    public function keep(
        int $approvalId,
        int $companyId,
        int $productId,
        string $status,
        User $by,
        array $figures,
        ?string $note,
        ?string $reference,
    ): ReorderDecision {
        return ReorderDecision::query()->firstOrCreate(['approval_id' => $approvalId, 'status' => $status], [
            'company_id' => $companyId,
            'product_id' => $productId,
            'note' => $note,
            'reference' => $reference,
            ...$figures,
            'decided_by' => $by->id,
            'decided_at' => CarbonImmutable::now(),
        ]);
    }

    /**
     * The decision that stands for each product, per company.
     *
     * Ranked in SQL and then taken by rank in PHP, which is one belt more than it looks. The
     * window function numbers each pair's decisions newest first; the `rn = 1` filter keeps the
     * result set to one row a pair rather than a product's whole history; and the rows are read in
     * rank order with the first one for a pair kept. That last part is what makes the answer
     * correct rather than lucky: a result set is unordered unless something orders it, a join
     * re-orders freely, and a read that simply overwrote the key as rows arrived would be taking
     * "the latest decision" from whichever row the planner happened to emit last. It passed every
     * test it was given while doing so.
     *
     * @param  list<int>  $productIds  empty for every product decided about in scope
     * @return array<int, array<int, Decision>> company id, then product id
     */
    public function current(array $productIds, MetricContext $context): array
    {
        if (! $context->hasCompanies()) {
            return [];
        }

        $latest = DB::table('reorder_decisions as d')
            ->selectRaw('d.*, row_number() over (partition by d.company_id, d.product_id '
                .'order by d.decided_at desc, d.id desc) as rn')
            ->whereIn('d.company_id', $context->companyIds);

        if ($productIds !== []) {
            $latest->whereIn('d.product_id', $productIds);
        }

        $rows = DB::query()
            ->fromSub($latest, 'd')
            ->leftJoin('users as u', 'u.id', '=', 'd.decided_by')
            ->where('d.rn', 1)
            ->orderBy('d.rn')
            ->get(['d.*', 'u.name as decided_by_name']);

        $out = [];

        foreach ($rows as $row) {
            $decision = Decision::fromRow($row);
            // First by rank wins, so the answer does not depend on the order rows arrive in.
            $out[$decision->companyId][$decision->productId] ??= $decision;
        }

        return $out;
    }

    /**
     * Every decision taken about one product in one company, newest first.
     *
     * §34 asks for notes; a note is only worth writing if it can be read back, and the useful read
     * is the sequence — approved at two hundred, cleared, approved again at two hundred and forty.
     *
     * @return list<Decision>
     */
    public function history(int $companyId, int $productId, MetricContext $context, int $limit = 50): array
    {
        if (! in_array($companyId, $context->companyIds, true)) {
            return [];
        }

        $rows = DB::table('reorder_decisions as d')
            ->leftJoin('users as u', 'u.id', '=', 'd.decided_by')
            ->where('d.company_id', $companyId)
            ->where('d.product_id', $productId)
            ->orderByDesc('d.decided_at')
            ->orderByDesc('d.id')
            ->limit(max(1, min($limit, 200)))
            ->get(['d.*', 'u.name as decided_by_name']);

        return array_map(
            static fn (object $row): Decision => Decision::fromRow($row),
            $rows->all(),
        );
    }

    private function one(int $id, MetricContext $context): ?Decision
    {
        $row = DB::table('reorder_decisions as d')
            ->leftJoin('users as u', 'u.id', '=', 'd.decided_by')
            ->where('d.id', $id)
            ->whereIn('d.company_id', $context->companyIds)
            ->first(['d.*', 'u.name as decided_by_name']);

        return $row === null ? null : Decision::fromRow($row);
    }
}
