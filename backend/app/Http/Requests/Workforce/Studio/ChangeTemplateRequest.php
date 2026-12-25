<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Studio;

use Illuminate\Foundation\Http\FormRequest;

/** Another title, other words or other terms of a template, by whoever saw it as it is. */
final class ChangeTemplateRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'lock_version' => ['required', 'integer', 'min:1'],
            'title_en' => ['sometimes', 'nullable', 'string', 'max:160'],
            'title_ar' => ['sometimes', 'nullable', 'string', 'max:160'],
            'about_en' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'about_ar' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'terms' => ['sometimes', 'array', 'max:30'],
        ];
    }
}
