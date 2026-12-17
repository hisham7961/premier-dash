<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Currency;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Amending a budget — V3 §37.
 *
 * Only the amount, the currency, the alert share and the note can be changed. The measure, the
 * scope, the member and the period are what a budget *is*: changing any of them would rewrite the
 * heading on a comparison an owner has been reading all quarter, and silently move a figure that
 * someone has already explained to their accountant. Those need a new budget, and the old one
 * deleted if it was a mistake.
 *
 * That is the same rule `TargetController` applies to a sales target, and for the same reason.
 */
class BudgetUpdateRequest extends FormRequest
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
            'amount.gt' => 'A budget of nothing is not a budget. Delete it instead.',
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

    /**
     * Only the fields that actually arrived.
     *
     * `validated()` on a request of `sometimes` rules already does this; naming it says why the
     * controller must not use `all()` — a PATCH that sent only a note must not blank the amount.
     *
     * @return array<string, mixed>
     */
    public function changes(): array
    {
        return $this->validated();
    }
}
