<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Chances;

use App\Domain\Strategy\Chances\ChanceScore;
use App\Http\Requests\Strategy\CurrencyInUse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What somebody knows of one side of an opportunity, or why nobody knows it. */
final class SayOfOpportunityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $isKnown = $this->input('state') === 'known';
        $its = match ($isKnown ? $this->route('field') : null) {
            'demand', 'competition', 'effort' => ['level' => ['required', Rule::in(array_keys(ChanceScore::LEVELS))]],
            'capability' => ['level' => ['required', Rule::in(['none', 'partly', 'enough'])]],
            'value', 'cost', 'financing' => [
                'low' => ['required', 'string', 'regex:/^\d{1,15}(\.\d{1,3})?$/D'],
                'high' => ['sometimes', 'nullable', 'string', 'regex:/^\d{1,15}(\.\d{1,3})?$/D'],
                'currency' => ['required', 'string', new CurrencyInUse],
                'over_months' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:120'],
            ],
            'timing' => [
                'from' => ['required_without:until', 'nullable', 'string', 'date_format:Y-m-d'],
                'until' => ['required_without:from', 'nullable', 'string', 'date_format:Y-m-d', 'after_or_equal:from'],
            ],
            'risks' => [
                'items' => ['required', 'array', 'min:1', 'max:20'],
                'items.*' => ['array:what,level,answer'],
                'items.*.what' => ['required', 'string', 'min:3', 'max:500'],
                'items.*.level' => ['required', Rule::in(['low', 'medium', 'high'])],
                'items.*.answer' => ['sometimes', 'nullable', 'string', 'max:500'],
            ],
            'constraints', 'alternatives' => [
                'items' => ['required', 'array', 'min:1', 'max:20'],
                'items.*' => ['array:what,because'],
                'items.*.what' => ['required', 'string', 'min:3', 'max:500'],
                'items.*.because' => ['sometimes', 'nullable', 'string', 'max:500'],
            ],
            default => [],
        };

        return [
            'revision' => ['required', 'integer', 'min:1'],
            'state' => ['required', Rule::in(['known', 'unknown'])],
            'text' => [Rule::requiredIf(! $isKnown || $this->route('field') === 'fit'), 'nullable', 'string', 'min:3', 'max:2000'],
            'basis' => [Rule::requiredIf($isKnown), Rule::prohibitedIf(! $isKnown), Rule::in(['verified', 'quoted', 'observed', 'assumed'])],
            'evidence_ids' => ['sometimes', 'array', 'max:30'],
            'evidence_ids.*' => ['integer', 'min:1', 'distinct'],
            ...$its,
        ];
    }
}
