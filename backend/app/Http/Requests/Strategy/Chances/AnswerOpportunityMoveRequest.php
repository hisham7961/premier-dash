<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Chances;

use Illuminate\Foundation\Http\FormRequest;

/** The answer to what somebody read, by its digest. */
final class AnswerOpportunityMoveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'digest' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
