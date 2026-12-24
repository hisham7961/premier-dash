<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Guard;

use Illuminate\Foundation\Http\FormRequest;

final class SnoozeIncidentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'until' => ['required', 'string', 'date_format:Y-m-d'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
