<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Tax\CreditsApplied;
use App\Domain\Legal\Tax\TaxCredits;
use App\Domain\Legal\Tax\TaxType;
use App\Models\LegalEntity;
use App\Models\LegalTaxCredit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The credits a legal entity claims against its taxes — V4 §10, R10.16.
 *
 * The engine is {@see TaxCredits}, and what the three registers have in common on the wire, the
 * permissions included, is {@see LegalTaxLedgerController}'s. What a credit does to a computed
 * liability is {@see CreditsApplied}'s and is served on the tax position itself, beside the figure
 * it reduces.
 */
class LegalTaxCreditController extends LegalTaxLedgerController
{
    public function __construct(private readonly TaxCredits $credits) {}

    public function index(LegalEntity $entity): JsonResponse
    {
        return response()->json([
            'data' => $this->credits->for($entity),
            'meta' => [
                'is_estimate' => true,
                'eligibility_note' => __('legal.credit_reduces_nothing_until_it_is_settled'),
                'tax_types' => $this->taxes(),
                'statuses' => LegalTaxCredit::STATUSES,
                'eligibilities' => LegalTaxCredit::ELIGIBILITIES,
            ],
        ]);
    }

    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        return $this->written($this->credits->propose($entity, $this->proposal($request, $entity), $request->user()), 201);
    }

    public function requestApproval(Request $request, LegalTaxCredit $credit): JsonResponse
    {
        return $this->requested($this->credits->requestApproval($credit, $request->user()), 201);
    }

    public function approve(Request $request, LegalTaxCredit $credit): JsonResponse
    {
        return $this->written($this->credits->approve($credit, $request->user(), $this->approvalId($request)), 200);
    }

    public function reject(Request $request, LegalTaxCredit $credit): JsonResponse
    {
        return $this->written($this->credits->reject($credit, $request->user(), $this->note($request)), 200);
    }

    public function withdraw(Request $request, LegalTaxCredit $credit): JsonResponse
    {
        return $this->written($this->credits->withdraw($credit, $request->user(), $this->note($request)), 200);
    }

    public function supersede(Request $request, LegalTaxCredit $credit): JsonResponse
    {
        return $this->written($this->credits->supersede($credit, $this->revision($request, $credit->legalEntity), $request->user()), 201);
    }

    public function requestRelease(Request $request, LegalTaxCredit $credit): JsonResponse
    {
        return $this->requested($this->credits->requestRelease($credit, $request->user(), $this->reason($request)), 201);
    }

    public function release(Request $request, LegalTaxCredit $credit): JsonResponse
    {
        return $this->written($this->credits->release($credit, $request->user(), $this->approvalId($request)), 200);
    }

    protected function refusal(): string
    {
        return (string) __('legal.credit_was_refused');
    }

    protected function taxes(): array
    {
        return TaxType::ALL;
    }

    protected function claimRules(LegalEntity $entity): array
    {
        return [
            'amount' => $this->figureRules(),
            'currency_code' => $this->currencyRules($entity),
            'eligibility' => ['required', 'string', 'in:'.implode(',', LegalTaxCredit::ELIGIBILITIES)],
            'eligibility_basis' => $this->basisRules(),
            'eligibility_basis_ar' => $this->basisRules(),
            'evidence_kind' => ['sometimes', 'nullable', 'string', 'max:64'],
            'evidence_reference' => ['sometimes', 'nullable', 'string', 'max:160'],
        ];
    }
}
