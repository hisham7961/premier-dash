<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Guard;

use Illuminate\Foundation\Http\FormRequest;

final class SayWhyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'note' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }
}
