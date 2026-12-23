<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Tax\TaxProvisions;
use App\Domain\Legal\Tax\TaxType;
use App\Models\LegalEntity;
use App\Models\LegalTaxProvision;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The tax provisions a legal entity carries — V4 §10, R10.18.
 *
 * The engine is {@see TaxProvisions}, and what the three registers have in common on the wire,
 * the permissions included, is {@see LegalTaxLedgerController}'s.
 */
class LegalTaxProvisionController extends LegalTaxLedgerController
{
    public function __construct(private readonly TaxProvisions $provisions) {}

    public function index(LegalEntity $entity): JsonResponse
    {
        return response()->json([
            'data' => $this->provisions->for($entity),
            'meta' => [
                'is_estimate' => true,
                'estimate_note' => __('legal.provision_is_an_estimate'),
                'tax_types' => $this->taxes(),
                'statuses' => LegalTaxProvision::STATUSES,
            ],
        ]);
    }

    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        return $this->written($this->provisions->propose($entity, $this->proposal($request, $entity), $request->user()), 201);
    }

    public function requestApproval(Request $request, LegalTaxProvision $provision): JsonResponse
    {
        return $this->requested($this->provisions->requestApproval($provision, $request->user()), 201);
    }

    public function approve(Request $request, LegalTaxProvision $provision): JsonResponse
    {
        return $this->written($this->provisions->approve($provision, $request->user(), $this->approvalId($request)), 200);
    }

    public function reject(Request $request, LegalTaxProvision $provision): JsonResponse
    {
        return $this->written($this->provisions->reject($provision, $request->user(), $this->note($request)), 200);
    }

    public function withdraw(Request $request, LegalTaxProvision $provision): JsonResponse
    {
        return $this->written($this->provisions->withdraw($provision, $request->user(), $this->note($request)), 200);
    }

    public function supersede(Request $request, LegalTaxProvision $provision): JsonResponse
    {
        return $this->written($this->provisions->supersede($provision, $this->revision($request, $provision->legalEntity), $request->user()), 201);
    }

    public function requestRelease(Request $request, LegalTaxProvision $provision): JsonResponse
    {
        return $this->requested($this->provisions->requestRelease($provision, $request->user(), $this->reason($request)), 201);
    }

    public function release(Request $request, LegalTaxProvision $provision): JsonResponse
    {
        return $this->written($this->provisions->release($provision, $request->user(), $this->approvalId($request)), 200);
    }

    protected function refusal(): string
    {
        return (string) __('legal.provision_was_refused');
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
            'basis' => $this->basisRules(),
            'basis_ar' => $this->basisRules(),
        ];
    }
}
