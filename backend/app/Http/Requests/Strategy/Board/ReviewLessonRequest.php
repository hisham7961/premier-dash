<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Board;

use App\Models\StrategyLesson;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ReviewLessonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'state' => ['required', Rule::in([StrategyLesson::APPROVED, StrategyLesson::RETIRED])],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
