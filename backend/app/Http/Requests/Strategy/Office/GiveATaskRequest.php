<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Office;

use Illuminate\Foundation\Http\FormRequest;

final class GiveATaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:200'],
            'detail' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'target_on' => ['sometimes', 'nullable', 'string', 'date_format:Y-m-d'],
            'for' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }
}
