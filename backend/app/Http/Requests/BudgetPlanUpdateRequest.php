<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\BudgetPlan;
use App\Models\Currency;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Amending a recurring budget — V3 §37.
 *
 * The name, the amount, the cadence, the alert share and the note can change; the subject and the
 * year cannot, for the reason `BudgetUpdateRequest` gives. Changing the amount or the cadence
 * rewrites the months the plan itself wrote and leaves the ones an owner has since set by hand,
 * which `BudgetPlanner::generate()` decides and reports rather than deciding silently.
 */
class BudgetPlanUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:190'],
            'cadence' => ['sometimes', 'string', Rule::in(BudgetPlan::CADENCES)],
            'amount' => ['sometimes', 'numeric', 'gt:0', 'max:999999999999'],
            'currency_code' => ['sometimes', ...Currency::codeRules()],
            'alert_at_percent' => ['sometimes', 'integer', 'min:1', 'max:500'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.gt' => 'A plan of nothing is not a plan. Delete it instead.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('currency_code')) {
            $this->merge([
                'currency_code' => mb_strtoupper($this->string('currency_code')->trim()->value()),
            ]);
        }
    }

    /** @return array<string, mixed> */
    public function changes(): array
    {
        return $this->validated();
    }
}
