<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Know;

use Illuminate\Foundation\Http\FormRequest;

/** A decision and, where somebody gives it, the reason. */
final class BecauseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'because' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
