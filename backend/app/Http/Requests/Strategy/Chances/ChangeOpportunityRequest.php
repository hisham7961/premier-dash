<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Chances;

use Illuminate\Foundation\Http\FormRequest;

/** Who holds it, what is next and when it is looked at again. Only what is sent is changed. */
final class ChangeOpportunityRequest extends FormRequest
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
            'owner_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'next_step' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'next_step_on' => ['sometimes', 'nullable', 'string', 'date_format:Y-m-d'],
            'next_review_on' => ['sometimes', 'nullable', 'string', 'date_format:Y-m-d'],
        ];
    }
}
