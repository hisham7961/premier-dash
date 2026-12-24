<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Board;

use Illuminate\Foundation\Http\FormRequest;

final class GiveWorkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'detail' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'for_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'target_on' => ['sometimes', 'nullable', 'string', 'date_format:Y-m-d'],
        ];
    }
}
