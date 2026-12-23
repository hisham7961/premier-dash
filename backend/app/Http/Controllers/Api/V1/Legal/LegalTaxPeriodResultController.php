<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Tax\LossSchedule;
use App\Domain\Legal\Tax\TaxPeriodResults;
use App\Domain\Legal\Tax\TaxType;
use App\Models\LegalEntity;
use App\Models\LegalTaxPeriodResult;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The taxable results a legal entity has recorded — V4 §10, R10.17.
 *
 * The engine is {@see TaxPeriodResults}, and what the three registers have in common on the wire,
 * the permissions included, is {@see LegalTaxLedgerController}'s. The losses these add up to are
 * {@see LossSchedule}'s, on a route of their own: this is what somebody recorded, and that is what
 * follows from it.
 */
class LegalTaxPeriodResultController extends LegalTaxLedgerController
{
    public function __construct(private readonly TaxPeriodResults $results) {}

    public function index(LegalEntity $entity): JsonResponse
    {
        return response()->json([
            'data' => $this->results->for($entity),
            'meta' => [
                'is_estimate' => true,
                'result_note' => __('legal.period_result_is_not_accounting_profit'),
                'tax_types' => $this->taxes(),
                'statuses' => LegalTaxPeriodResult::STATUSES,
            ],
        ]);
    }

    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        return $this->written($this->results->propose($entity, $this->proposal($request, $entity), $request->user()), 201);
    }

    public function requestApproval(Request $request, LegalTaxPeriodResult $result): JsonResponse
    {
        return $this->requested($this->results->requestApproval($result, $request->user()), 201);
    }

    public function approve(Request $request, LegalTaxPeriodResult $result): JsonResponse
    {
        return $this->written($this->results->approve($result, $request->user(), $this->approvalId($request)), 200);
    }

    public function reject(Request $request, LegalTaxPeriodResult $result): JsonResponse
    {
        return $this->written($this->results->reject($result, $request->user(), $this->note($request)), 200);
    }

    public function withdraw(Request $request, LegalTaxPeriodResult $result): JsonResponse
    {
        return $this->written($this->results->withdraw($result, $request->user(), $this->note($request)), 200);
    }

    public function supersede(Request $request, LegalTaxPeriodResult $result): JsonResponse
    {
        return $this->written($this->results->supersede($result, $this->revision($request, $result->legalEntity), $request->user()), 201);
    }

    public function requestRelease(Request $request, LegalTaxPeriodResult $result): JsonResponse
    {
        return $this->requested($this->results->requestRelease($result, $request->user(), $this->reason($request)), 201);
    }

    public function release(Request $request, LegalTaxPeriodResult $result): JsonResponse
    {
        return $this->written($this->results->release($result, $request->user(), $this->approvalId($request)), 200);
    }

    protected function refusal(): string
    {
        return (string) __('legal.period_result_was_refused');
    }

    protected function taxes(): array
    {
        return TaxType::BEARS_LOSSES;
    }

    protected function claimRules(LegalEntity $entity): array
    {
        return [
            'result' => $this->figureRules(signed: true),
            'currency_code' => $this->currencyRules($entity),
            'basis' => $this->basisRules(),
            'basis_ar' => $this->basisRules(),
        ];
    }
}
