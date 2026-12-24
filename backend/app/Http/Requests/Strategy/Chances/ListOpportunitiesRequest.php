<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Chances;

use App\Domain\Strategy\Chances\ChanceType;
use App\Models\StrategyOpportunity as One;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Which opportunities, and in what order. */
final class ListOpportunitiesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'stage' => ['sometimes', Rule::in([...One::STAGES, 'open', 'settled', 'all'])],
            'type' => ['sometimes', Rule::in(ChanceType::ALL)],
            'whose' => ['sometimes', Rule::in(['mine', 'nobody'])],
            'country' => ['sometimes', 'string', 'regex:/^[A-Z]{2}$/D'],
            'words' => ['sometimes', 'nullable', 'string', 'max:100'],
            'sort' => ['sometimes', Rule::in(['priority', 'found', 'due'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
