<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Staff;

use Illuminate\Foundation\Http\FormRequest;

/** Departments of the catalogue by `keys`, or one by its own name; and what changes about one. */
final class DepartmentRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            // The number of the department as it was read.
            'lock_version' => [$this->isMethod('put') ? 'required' : 'exclude', 'integer', 'min:1'],
            'keys' => ['sometimes', 'array', 'min:1', 'max:10'],
            'keys.*' => ['string', 'max:48', 'distinct'],
            'name_en' => ['sometimes', 'nullable', 'string', 'max:120'],
            'name_ar' => ['sometimes', 'nullable', 'string', 'max:120'],
            'parent_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'position' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'lead_deployment_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'manager_user_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }
}
