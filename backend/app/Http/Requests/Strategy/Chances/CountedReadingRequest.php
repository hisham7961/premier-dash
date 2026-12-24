<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Chances;

use Illuminate\Foundation\Http\FormRequest;

/** A figure somebody counted for a day that was agreed. */
final class CountedReadingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'measure' => ['required', 'string', 'regex:/^[a-z0-9_]{1,40}$/D'],
            'on' => ['required', 'string', 'date_format:Y-m-d'],
            'value' => ['required', 'string', 'regex:/^-?\d{1,15}(\.\d{1,3})?$/D'],
            'how' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }
}
