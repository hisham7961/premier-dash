<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Know;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What becomes of rows of a register: they are ours, they are not, they are put away or taken back. */
final class DecideRowsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'what' => ['required', 'string', Rule::in(['confirm', 'refuse', 'archive', 'restore'])],
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['required', 'integer', 'distinct'],
            'is_public' => ['sometimes', 'boolean'],
            'because' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
