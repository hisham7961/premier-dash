<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Chances;

use Illuminate\Foundation\Http\FormRequest;

/** A task about it, for a person of the company. */
final class GiveOpportunityTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:250'],
            'detail' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'on' => ['sometimes', 'nullable', 'string', 'date_format:Y-m-d'],
            'for' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }
}
