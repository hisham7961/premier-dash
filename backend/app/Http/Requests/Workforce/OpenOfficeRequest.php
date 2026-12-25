<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce;

use Illuminate\Foundation\Http\FormRequest;

/** An office for one company, or for several with a name in both languages. */
final class OpenOfficeRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'companies' => ['required', 'array', 'min:1', 'max:50'],
            'companies.*' => ['integer', 'min:1', 'distinct'],
            'name_en' => ['nullable', 'string', 'max:120'],
            'name_ar' => ['nullable', 'string', 'max:120'],
        ];
    }
}
