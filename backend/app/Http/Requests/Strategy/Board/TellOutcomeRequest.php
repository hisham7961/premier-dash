<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Board;

use Illuminate\Foundation\Http\FormRequest;

final class TellOutcomeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'value' => ['sometimes', 'string', 'regex:/^-?\d{1,15}(\.\d{1,6})?$/'],
            'note' => ['required_with:value', 'nullable', 'string', 'max:2000'],
        ];
    }
}
