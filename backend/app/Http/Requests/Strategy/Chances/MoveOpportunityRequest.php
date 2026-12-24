<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Chances;

use App\Http\Requests\Strategy\CurrencyInUse;
use App\Models\StrategyOpportunity as One;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** To which stage, why, who answers for it, until when, and what it may cost. */
final class MoveOpportunityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'revision' => ['required', 'integer', 'min:1'],
            'to' => ['required', Rule::in(One::STAGES)],
            'because' => ['sometimes', 'nullable', 'string', 'min:3', 'max:2000'],
            'person_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'due_on' => ['sometimes', 'nullable', 'string', 'date_format:Y-m-d'],
            'budget' => ['sometimes', 'nullable', 'array:amount,currency'],
            'budget.amount' => ['required_with:budget', 'string', 'regex:/^\d{1,15}(\.\d{1,3})?$/D'],
            'budget.currency' => ['required_with:budget', 'string', new CurrencyInUse],
            'is_outside' => ['sometimes', 'boolean'],
            'deferred_until' => ['sometimes', 'nullable', 'string', 'date_format:Y-m-d'],
            'evidence' => ['sometimes', 'nullable', 'string', 'min:3', 'max:2000'],
        ];
    }
}
