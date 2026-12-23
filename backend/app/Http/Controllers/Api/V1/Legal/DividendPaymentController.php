<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\Governance\DividendPayments;
use App\Http\Support\DividendInWords;
use App\Models\LegalDividendPayment;
use App\Models\LegalEntity;
use App\Models\LegalGovernanceAct;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What was paid of a dividend, written down by a person once it was paid.
 *
 * Neither of these pays anybody. What each owner is due, and what is still to come, is read with the
 * decision itself.
 */
final class DividendPaymentController extends EntityRecordController
{
    protected const CATALOGUE = 'legal_governance';

    public function __construct(AuditLogger $audit, private readonly DividendPayments $payments)
    {
        parent::__construct($audit);
    }

    public function store(Request $request, LegalEntity $entity, LegalGovernanceAct $act): JsonResponse
    {
        [$payment, $problems] = $this->payments->record($act, $entity, $request->all(), $this->actor($request));

        return $payment === null ? $this->refused($problems) : $this->answer($request, $payment, 'legal.governance.dividend_paid', 201);
    }

    public function withdraw(Request $request, LegalEntity $entity, LegalGovernanceAct $act, LegalDividendPayment $payment): JsonResponse
    {
        [$taken, $problems] = $this->payments->withdraw($payment, $request->string('reason')->value(), $this->actor($request));

        return $taken === null ? $this->refused($problems) : $this->answer($request, $taken, 'legal.governance.dividend_payment_withdrawn');
    }

    /** Whose it was, how much and what was written about it stay on the payment, and out of the trail. */
    private function answer(Request $request, LegalDividendPayment $payment, string $action, int $status = 200): JsonResponse
    {
        $this->audit->log($action, $payment, [], [
            'legal_entity_id' => (int) $payment->legal_entity_id,
            'legal_governance_act_id' => (int) $payment->legal_governance_act_id,
            'paid_on' => $payment->paid_on->toDateString(),
        ], $this->actor($request));

        return response()->json([
            'data' => DividendInWords::for($request->user())->payment($payment->load(['holding', 'evidenceDocument', 'recordedBy'])),
        ], $status);
    }
}
