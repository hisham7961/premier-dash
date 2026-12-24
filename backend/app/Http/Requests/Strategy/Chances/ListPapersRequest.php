<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Chances;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Which papers. */
final class ListPapersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'state' => ['sometimes', Rule::in(['draft', 'waiting', 'approved', 'all'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
