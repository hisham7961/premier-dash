<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Know;

use Illuminate\Foundation\Http\FormRequest;

/** A brand of the company, or what is changed of one. */
final class BrandRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $is = $this->isMethod('PATCH') ? 'sometimes' : 'required';

        return [
            'name' => [$is, 'string', 'max:255'],
            'name_ar' => ['sometimes', 'nullable', 'string', 'max:255'],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'is_public' => ['sometimes', 'boolean'],
        ];
    }
}
