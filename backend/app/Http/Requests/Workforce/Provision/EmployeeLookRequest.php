<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Provision;

use Illuminate\Foundation\Http\FormRequest;

/** How an employee looks in the office. */
final class EmployeeLookRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'lock_version' => ['required', 'integer', 'min:1'],
            'look' => ['required', 'array:cast,cloth,accent'],
            'look.cast' => ['required', 'string', 'max:24'],
            'look.cloth' => ['required', 'string', 'max:24'],
            'look.accent' => ['required', 'string', 'max:24'],
        ];
    }
}
