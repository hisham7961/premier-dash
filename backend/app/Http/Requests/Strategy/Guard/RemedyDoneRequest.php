<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Guard;

use Illuminate\Foundation\Http\FormRequest;

final class RemedyDoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'on' => ['required', 'string', 'date_format:Y-m-d'],
            'note' => ['required', 'string', 'min:3', 'max:2000'],
        ];
    }
}
