<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Staff;

use Illuminate\Foundation\Http\FormRequest;

/** What would change by a move (`to`) or by another place (its keys). */
final class ForeseeRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'to' => ['nullable', 'string', 'max:12'],
            'successor_deployment_id' => ['nullable', 'integer', 'min:1'],
            'department_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'manager_user_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'manager_deployment_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'reviewer_user_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'reviewer_deployment_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'responsible_user_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'from_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'until_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];
    }
}
