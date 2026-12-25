<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Gov;

use Illuminate\Foundation\Http\FormRequest;

final class AnswerApprovalRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'digest' => ['required', 'string', 'size:64'],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
