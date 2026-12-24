<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Guard;

use Illuminate\Foundation\Http\FormRequest;

final class TakeIncidentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Nobody named is whoever asks.
            'holder_id' => ['sometimes', 'required', 'integer', 'min:1'],
        ];
    }
}
