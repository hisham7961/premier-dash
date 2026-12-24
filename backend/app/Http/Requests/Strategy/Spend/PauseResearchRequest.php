<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Spend;

use App\Models\ResearchPause;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Whether the reading or the whole research stands still. Empty lets it go on. */
final class PauseResearchRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'what' => ['present', 'nullable', Rule::in([ResearchPause::READING, ResearchPause::RESEARCH])],
            'because' => ['nullable', 'required_with:what', 'string', 'min:3', 'max:1000'],
        ];
    }
}
