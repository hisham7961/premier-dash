<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\CashFlowAssumption;
use Illuminate\Validation\Rule;

/**
 * A decision about one planning assumption: approve it, reject it, or withdraw it.
 *
 * There is no amend, and this request is the reason there does not need to be one. Approving is the
 * act of putting a figure into a cash statement, so the figure must be the one the approver saw;
 * changing an amount is therefore withdrawing one plan and entering another, which leaves both the
 * old approval and the new one attached permanently to what they were about.
 */
class CashFlowPlanDecisionRequest extends AnalyticsRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => ['required', Rule::in(CashFlowAssumption::DECISIONS)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'status.in' => 'A plan is approved, rejected or withdrawn.',
        ];
    }

    public function status(): string
    {
        return (string) $this->input('status');
    }
}
