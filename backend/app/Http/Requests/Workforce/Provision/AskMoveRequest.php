<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Provision;

use Illuminate\Foundation\Http\FormRequest;

/** A move somebody has in mind: a state, another department (`place`) or another company (`transfer`). */
final class AskMoveRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'to' => ['required', 'string', 'in:draft,testing,in_review,approved,active,limited,suspended,retired,place,transfer'],
            'department_id' => ['required_if:to,place', 'nullable', 'integer', 'min:1'],
            'office_id' => ['required_if:to,transfer', 'nullable', 'integer', 'min:1'],
            'successor_deployment_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
