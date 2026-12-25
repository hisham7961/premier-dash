<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Staff;

use App\Models\WorkforceDeployment;
use App\Models\WorkforceEmployee;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** How the employees of an office are narrowed, sorted and paged. */
final class ListEmployeesRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:120'],
            'department' => ['nullable', 'integer', 'min:1'],
            'role' => ['nullable', 'string', 'max:64'],
            'kind' => ['nullable', Rule::in(WorkforceEmployee::KINDS)],
            'state' => ['nullable', 'array', 'max:8'],
            'state.*' => [Rule::in(WorkforceDeployment::STATES)],
            'sort' => ['nullable', Rule::in(['name', 'title', 'department', 'state', 'level', 'since'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
