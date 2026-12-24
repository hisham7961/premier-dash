<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Group;

use App\Domain\Intelligence\Feasibility\AmountBasis;
use App\Domain\Intelligence\Feasibility\InvalidProjectPlan;
use App\Domain\Intelligence\Feasibility\ProjectPlan;
use App\Models\StrategyCapitalOption;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** What a company would use capital for: with a plan by months, or with the amount somebody states and where it is from. */
final class CapitalOptionRequest extends FormRequest
{
    public const AMOUNT = 'regex:/^\d{1,15}(\.\d{1,6})?$/';

    public const CURRENCY = 'regex:/^[A-Z]{3}$/';

    private const LINES = 60;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'language' => ['required', Rule::in(['ar', 'en'])],
            'act' => ['required', Rule::in(StrategyCapitalOption::ACTS)],
            'subject' => ['required', Rule::in(StrategyCapitalOption::SUBJECTS)],
            'country' => ['nullable', 'string', 'regex:/^[A-Z]{2}$/'],
            'activity' => ['nullable', 'string', 'max:160'],
            'because' => ['required', 'string', 'max:4000'],
            'plan' => ['nullable', 'array', 'prohibits:amount,amount_low,amount_high'],
            'plan.lines' => ['required_with:plan', 'array', 'min:1', 'max:'.self::LINES],
            'starts_on' => ['nullable', 'date_format:Y-m'],
            'amount' => ['nullable', 'string', self::AMOUNT, 'required_with:amount_low,amount_high'],
            'amount_low' => ['nullable', 'string', self::AMOUNT],
            'amount_high' => ['nullable', 'string', self::AMOUNT],
            'currency' => ['nullable', 'required_with:amount', 'string', self::CURRENCY],
            'amount_basis' => ['nullable', 'required_with:amount', Rule::in(AmountBasis::ALL)],
            'amount_source' => ['nullable', 'required_with:amount', 'string', 'max:500'],
            'evidence_ids' => ['sometimes', 'array', 'max:20'],
            'evidence_ids.*' => ['integer', 'min:1', 'distinct'],
            'request_key' => ['sometimes', 'nullable', 'uuid'],
            'version' => [$this->isMethod('put') ? 'required' : 'prohibited', 'integer', 'min:1'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $checked): void {
            if ($checked->errors()->isNotEmpty()) {
                return;
            }

            foreach ([['amount_low', 'amount'], ['amount', 'amount_high']] as [$less, $more]) {
                if ($this->input($less) !== null && $this->input($more) !== null && bccomp($this->input($less), $this->input($more), 6) > 0) {
                    $checked->errors()->add($less, (string) __('strategy_group.problems.range_the_wrong_way'));
                }
            }

            try {
                $this->input('plan') === null || ProjectPlan::of($this->input('plan'));
            } catch (InvalidProjectPlan $refused) {
                // @redaction-exempt: our own sentence about one field of a plan. It quotes no record and no fault.
                $checked->errors()->add('plan.'.$refused->field, app()->getLocale() === 'ar' ? $refused->arabic : $refused->getMessage());
            }
        }];
    }

    /** @return array<string, mixed> */
    public function said(): array
    {
        // The plan as it was sent: its own reader judged every field of it.
        return [...array_diff_key($this->validated(), ['request_key' => 1, 'version' => 1]), 'plan' => $this->input('plan')];
    }
}
