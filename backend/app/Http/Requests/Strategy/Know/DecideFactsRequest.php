<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Know;

use Illuminate\Foundation\Http\FormRequest;

/** Which of what was proposed is so, and which is not. Many at once, each decided for itself. */
final class DecideFactsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'decisions' => ['required', 'array', 'min:1', 'max:200'],
            'decisions.*' => ['required', 'array:id,is_so,is_public'],
            'decisions.*.id' => ['required', 'integer', 'distinct'],
            'decisions.*.is_so' => ['required', 'boolean'],
            'decisions.*.is_public' => ['sometimes', 'boolean'],
            'because' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
