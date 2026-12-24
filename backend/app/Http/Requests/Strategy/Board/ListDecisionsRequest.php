<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Board;

use App\Domain\Strategy\Contracts\Severity;
use App\Models\StrategyDecision;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListDecisionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'state' => ['sometimes', Rule::in(['live', 'all', ...StrategyDecision::STATES])],
            'kind' => ['sometimes', Rule::in(StrategyDecision::KINDS)],
            'severity' => ['sometimes', Rule::in(Severity::ALL)],
            'whose' => ['sometimes', Rule::in(['mine', 'nobody'])],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
