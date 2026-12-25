<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Studio;

use Illuminate\Foundation\Http\FormRequest;

/** Whom the office names to approve the employees of a field. */
final class NameApproverRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'field' => ['required', 'string', 'max:8'],
            'user_id' => ['required', 'integer', 'min:1'],
            'because' => ['required', 'string', 'max:1000'],
        ];
    }
}
