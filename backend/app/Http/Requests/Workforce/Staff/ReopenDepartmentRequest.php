<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Staff;

use Illuminate\Foundation\Http\FormRequest;

/** A department that was closed, opened again as it was read. */
final class ReopenDepartmentRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'lock_version' => ['required', 'integer', 'min:1'],
        ];
    }
}
