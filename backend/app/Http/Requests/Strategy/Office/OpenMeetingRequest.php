<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Office;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class OpenMeetingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'brief_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'language' => ['sometimes', Rule::in(['en', 'ar'])],
        ];
    }
}
