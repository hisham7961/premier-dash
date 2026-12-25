<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Studio;

use Illuminate\Foundation\Http\FormRequest;

/** What somebody new would begin with, asked before anybody is made. It takes the words of making one, without terms. */
final class BeginningRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'role' => ['nullable', 'string', 'max:64'],
            'template_id' => ['nullable', 'integer', 'min:1'],
            'copy_of_deployment_id' => ['nullable', 'integer', 'min:1'],
            'shared_employee_id' => ['nullable', 'integer', 'min:1'],
            'for_user_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
