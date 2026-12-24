<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Board;

use App\Models\StrategyRecommendationMark;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class MarkRecommendationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'mark' => ['required', Rule::in(StrategyRecommendationMark::MARKS)],
            'because' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
