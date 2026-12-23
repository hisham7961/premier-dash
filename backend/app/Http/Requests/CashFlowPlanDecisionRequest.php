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
 *
 * `seen_digest` is the fingerprint of the request as it was on the screen, for a client that shows
 * one. A decision sent with it is refused where the request says anything else.
 */
class CashFlowPlanDecisionRequest extends AnalyticsRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => ['required', Rule::in(CashFlowAssumption::DECISIONS)],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'seen_digest' => ['sometimes', 'nullable', 'string', 'size:64'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'status.in' => (string) __('requests.plan_decision'),
        ];
    }

    public function status(): string
    {
        return (string) $this->input('status');
    }

    public function note(): ?string
    {
        return $this->typed('note');
    }

    public function seenDigest(): ?string
    {
        return $this->typed('seen_digest');
    }

    private function typed(string $field): ?string
    {
        $said = $this->input($field);

        return is_string($said) && trim($said) !== '' ? trim($said) : null;
    }
}
