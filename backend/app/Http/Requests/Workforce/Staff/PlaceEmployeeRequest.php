<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Staff;

use Illuminate\Foundation\Http\FormRequest;

/** Where an employee stands. What is not named stays; a null takes it away. */
final class PlaceEmployeeRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'lock_version' => ['required', 'integer', 'min:1'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:1000'],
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
