<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Office;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class BringADecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'question' => ['nullable', 'required_without:fact', 'string', 'min:5', 'max:500'],
            'fact' => ['nullable', 'required_without:question', 'string', 'regex:/^[0-9a-f]{24}$/'],
            'kind' => ['required', Rule::in(['market_entry', 'pricing', 'investment', 'new_offer', 'market_shift', 'discontinue', 'supplier_change', 'other'])],
            'decide_by' => ['sometimes', 'nullable', 'string', 'date_format:Y-m-d'],
        ];
    }
}
