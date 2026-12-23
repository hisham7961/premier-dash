<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Models\CashFlowAssumption;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Entering, listing and deciding on V3 §35's local planning assumptions.
 *
 * Every method takes the caller's {@see MetricContext} and refuses a company that is not in it.
 * That check is here rather than in the controller because it is the isolation boundary §58 asks
 * to be structural: a request body naming a company id is a request, not an authority, and the one
 * place that knows which companies a reader holds is the context the middleware resolved.
 *
 * ## What cannot be changed
 *
 * The amount, the currency, the direction, the date, the label and the tax it pays. A decision may set the status
 * and nothing else. An owner who wants a different figure withdraws the row and enters another,
 * which keeps an approval attached permanently to the figure the approver saw. The cost of that
 * choice is one more row in the list; the cost of the alternative is an approval that means
 * nothing, and this module is built on telling a reader exactly how much a figure is worth.
 */
final class PlanningAssumptionLog
{
    /**
     * Enter a plan. It starts at `proposed` and is in no statement until somebody decides on it.
     *
     * @param  string  $amount  unsigned; `$direction` carries the sign
     * @param  ?string  $paysFor  the tax it pays, as the statement names it, so that the two are counted once
     */
    public function record(
        MetricContext $context,
        int $companyId,
        string $direction,
        string $label,
        string $amount,
        string $currency,
        CarbonImmutable $expectedOn,
        User $by,
        ?string $note = null,
        ?string $paysFor = null,
    ): ?PlanningAssumption {
        if (! in_array($companyId, $context->companyIds, true)) {
            return null;
        }

        if (! in_array($direction, CashFlowAssumption::DIRECTIONS, true)) {
            return null;
        }

        $row = CashFlowAssumption::query()->create([
            'company_id' => $companyId,
            'direction' => $direction,
            'label' => $label,
            'amount' => $amount,
            'currency' => strtoupper($currency),
            'expected_on' => $expectedOn->toDateString(),
            'note' => $note,
            'pays_for' => $paysFor,
            'status' => CashFlowAssumption::PROPOSED,
            'created_by' => $by->id,
        ]);

        return $this->one((int) $row->id, $context);
    }

    /**
     * Approve, reject or withdraw one plan.
     *
     * Returns null where the row is not in scope, the status is not one a decision may set, or the
     * plan has already been decided on and is not approved: a rejected plan is not re-approved, it
     * is entered again. An approved one may still be withdrawn, which is the only transition a
     * decided row allows, because a plan that has happened or has changed must be able to leave the
     * statement without the figure it was approved at being edited.
     */
    public function decide(
        MetricContext $context,
        int $id,
        string $status,
        User $by,
    ): ?PlanningAssumption {
        if (! in_array($status, CashFlowAssumption::DECISIONS, true)) {
            return null;
        }

        $row = CashFlowAssumption::query()
            ->whereIn('company_id', $context->companyIds)
            ->whereKey($id)
            ->first();

        if ($row === null) {
            return null;
        }

        $current = (string) $row->status;

        $allowed = $current === CashFlowAssumption::PROPOSED
            || ($current === CashFlowAssumption::APPROVED && $status === CashFlowAssumption::WITHDRAWN);

        if (! $allowed) {
            return null;
        }

        $row->forceFill([
            'status' => $status,
            'decided_by' => $by->id,
            'decided_at' => CarbonImmutable::now(),
        ])->save();

        return $this->one($id, $context);
    }

    /**
     * Every plan in scope, newest expectation first.
     *
     * @param  list<string>  $statuses  empty for every status
     * @return list<PlanningAssumption>
     */
    public function all(MetricContext $context, array $statuses = []): array
    {
        if (! $context->hasCompanies()) {
            return [];
        }

        $rows = $this->query()
            ->whereIn('a.company_id', $context->companyIds)
            ->when($statuses !== [], fn ($query) => $query->whereIn('a.status', $statuses))
            ->orderBy('a.expected_on')
            ->orderBy('a.id')
            ->get();

        $mayNameTaxes = $context->can(Permissions::LEGAL_VIEW);

        return array_map(
            static fn (object $row): PlanningAssumption => PlanningAssumption::fromRow($row, $mayNameTaxes),
            $rows->all(),
        );
    }

    public function one(int $id, MetricContext $context): ?PlanningAssumption
    {
        if (! $context->hasCompanies()) {
            return null;
        }

        $row = $this->query()
            ->whereIn('a.company_id', $context->companyIds)
            ->where('a.id', $id)
            ->first();

        return $row === null ? null : PlanningAssumption::fromRow($row, $context->can(Permissions::LEGAL_VIEW));
    }

    /**
     * The two names joined on, because a plan with no author is not exposed in §35's sense.
     *
     * Left joins: a user removed from the platform does not take the plan they entered with them,
     * and a row whose author has gone is still a row somebody approved.
     */
    private function query(): Builder
    {
        return DB::table('cash_flow_assumptions as a')
            ->leftJoin('users as e', 'e.id', '=', 'a.created_by')
            ->leftJoin('users as d', 'd.id', '=', 'a.decided_by')
            ->select('a.*')
            ->selectRaw('e.name as entered_by_name, d.name as decided_by_name');
    }
}
