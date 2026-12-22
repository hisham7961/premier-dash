<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Tax\TaxProvisions;
use App\Domain\Legal\Tax\TaxType;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\LegalEntity;
use App\Models\LegalTaxProvision;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The tax provisions a legal entity carries — V4 §10, R10.18.
 *
 * The engine is {@see TaxProvisions}; this is the permissions, the validation and the shapes.
 *
 * ## Three different authorities, and why they are not one
 *
 * Reading costs `legal.view_financial_exposure`, which is what `TaxPosition` charges for
 * `tax_estimated`. A provision is the same kind of disclosure — an unsettled liability this
 * business has put a number against — so it costs the same thing, rather than a new grant nobody
 * has assigned to anybody.
 *
 * Proposing costs `legal.manage_obligations`. A proposal carries nothing: it states a figure and
 * waits, so the authority to write one is the ordinary authority to maintain this entity's
 * positions.
 *
 * Deciding costs `legal.approve_actions`, which is the permission
 * {@see ApprovalOperation}'s own
 * catalogue entry names for this operation. Both halves of the same rule, in both places, because
 * a route that let a proposer approve their own figure would make the approval decorative.
 *
 * ## Why an approval id is taken rather than minted here
 *
 * Approving is two calls: ask for the approval, then spend it. That is `ApprovalGate`'s contract
 * across this platform and not this route's invention — the gate is the only writer of `approvals`
 * and the only thing that leaves the audit row. A single endpoint that requested and consumed in
 * one breath would be an approval nobody could have refused.
 */
class LegalTaxProvisionController extends Controller
{
    public function __construct(private readonly TaxProvisions $provisions) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        return response()->json([
            'data' => $this->provisions->for($entity),
            'meta' => [
                'is_estimate' => true,
                'estimate_note' => __('legal.provision_is_an_estimate'),
                'tax_types' => TaxType::ALL,
                'statuses' => LegalTaxProvision::STATUSES,
            ],
        ]);
    }

    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        $input = $this->validated($request);

        [$provision, $problems] = $this->provisions->propose($entity, $input, $request->user());

        if ($provision === null) {
            return response()->json(['message' => __('legal.provision_was_refused'), 'problems' => $problems], 422);
        }

        return response()->json(['data' => $this->provisions->for($entity), 'created_id' => (int) $provision->id], 201);
    }

    public function requestApproval(Request $request, LegalTaxProvision $provision): JsonResponse
    {
        [$approval, $problems] = $this->provisions->requestApproval($provision, $request->user());

        if ($approval === null) {
            return response()->json(['message' => __('legal.provision_was_refused'), 'problems' => $problems], 422);
        }

        return response()->json(['data' => ['approval_id' => (int) $approval->id]], 201);
    }

    public function approve(Request $request, LegalTaxProvision $provision): JsonResponse
    {
        $data = $request->validate(['approval_id' => ['required', 'integer']]);

        [$approved, $problems] = $this->provisions->approve($provision, $request->user(), (int) $data['approval_id']);

        return $this->settled($approved, $problems);
    }

    public function reject(Request $request, LegalTaxProvision $provision): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:12', 'max:2000']]);

        [$rejected, $problems] = $this->provisions->reject($provision, $request->user(), (string) $data['note']);

        return $this->settled($rejected, $problems);
    }

    public function withdraw(Request $request, LegalTaxProvision $provision): JsonResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:12', 'max:2000']]);

        [$withdrawn, $problems] = $this->provisions->withdraw($provision, $request->user(), (string) $data['note']);

        return $this->settled($withdrawn, $problems);
    }

    public function supersede(Request $request, LegalTaxProvision $provision): JsonResponse
    {
        $input = $this->validated($request);

        [$replacement, $problems] = $this->provisions->supersede($provision, $input, $request->user());

        if ($replacement === null) {
            return response()->json(['message' => __('legal.provision_was_refused'), 'problems' => $problems], 422);
        }

        return response()->json(['created_id' => (int) $replacement->id], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        /*
         * The basis has a floor in both languages and no default.
         *
         * A provision is the one figure here that nothing can derive, so the sentence saying what
         * it rests on is not metadata — it is the only thing that makes the number readable. A
         * blank basis, or one generated from a template, would let an estimate enter the accounts
         * with nothing behind it, which is what §7 forbids. The engine checks the same floor, so a
         * caller bypassing this route cannot bypass the rule.
         */
        return $request->validate([
            'jurisdiction_id' => ['required', 'integer', 'exists:jurisdictions,id'],
            'tax_type' => ['required', 'string', 'in:'.implode(',', TaxType::ALL)],
            'period_from' => ['required', 'date_format:Y-m-d'],
            'period_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_from'],
            'amount' => ['required', 'numeric', 'min:0'],
            'currency_code' => ['required', ...Currency::codeRules()],
            'basis' => ['required', 'string', 'min:12', 'max:4000'],
            'basis_ar' => ['required', 'string', 'min:12', 'max:4000'],
        ]);
    }

    /**
     * @param  list<string>  $problems
     */
    private function settled(?LegalTaxProvision $provision, array $problems): JsonResponse
    {
        if ($provision === null) {
            return response()->json(['message' => __('legal.provision_was_refused'), 'problems' => $problems], 422);
        }

        return response()->json(['data' => ['id' => (int) $provision->id, 'status' => (string) $provision->status]]);
    }
}
