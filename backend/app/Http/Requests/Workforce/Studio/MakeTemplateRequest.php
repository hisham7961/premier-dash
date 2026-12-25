<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Studio;

use Illuminate\Foundation\Http\FormRequest;

/** A template of the office, from a role, another template, an employee or nothing. The desk checks every word of the terms. */
final class MakeTemplateRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'role' => ['nullable', 'string', 'max:64'],
            'template_id' => ['nullable', 'integer', 'min:1'],
            'deployment_id' => ['nullable', 'integer', 'min:1'],
            'department' => ['nullable', 'string', 'max:24'],
            'title_en' => ['sometimes', 'nullable', 'string', 'max:160'],
            'title_ar' => ['sometimes', 'nullable', 'string', 'max:160'],
            'about_en' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'about_ar' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'terms' => ['sometimes', 'array', 'max:30'],
        ];
    }
}
