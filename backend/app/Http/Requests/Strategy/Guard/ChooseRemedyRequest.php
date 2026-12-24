<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Guard;

use Illuminate\Foundation\Http\FormRequest;

final class ChooseRemedyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'holder_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'due_on' => ['sometimes', 'nullable', 'string', 'date_format:Y-m-d'],
            'because' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }
}
