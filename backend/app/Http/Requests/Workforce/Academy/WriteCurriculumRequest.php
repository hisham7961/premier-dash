<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Academy;

use Illuminate\Foundation\Http\FormRequest;

/** What an office asks to be known beside what a role asks for. */
final class WriteCurriculumRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'title_en' => ['nullable', 'required_without:title_ar', 'string', 'max:200'],
            'title_ar' => ['nullable', 'required_without:title_en', 'string', 'max:200'],
            'knows' => ['present', 'array', 'max:20'],
            'knows.*' => ['required', 'array:en,ar'],
            'knows.*.en' => ['nullable', 'required_without:knows.*.ar', 'string', 'max:300'],
            'knows.*.ar' => ['nullable', 'string', 'max:300'],
            'materials' => ['present', 'array', 'max:20'],
            'materials.*' => ['integer', 'min:1'],
            'exercises' => ['present', 'array', 'max:30'],
            'exercises.*' => ['integer', 'min:1'],
            'comes_first' => ['present', 'array', 'max:10'],
            'comes_first.*' => ['integer', 'min:1'],
            'holds_days' => ['nullable', 'integer', 'min:7', 'max:365'],
            'department_id' => ['nullable', 'integer', 'min:1'],
            'role' => ['nullable', 'string', 'max:64'],
            'deployment_id' => ['nullable', 'integer', 'min:1'],
            'replaces' => ['nullable', 'integer', 'min:1'],
            'lock_version' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
