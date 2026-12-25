<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Staff;

use Illuminate\Foundation\Http\FormRequest;

/** One move of an employee or of a version. Reasons are read by whoever works with it. */
final class MoveRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'lock_version' => ['required', 'integer', 'min:1'],
            'to' => ['required', 'string', 'max:12'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'successor_deployment_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
