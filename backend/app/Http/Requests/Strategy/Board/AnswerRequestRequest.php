<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Board;

use Illuminate\Foundation\Http\FormRequest;

final class AnswerRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'seen_digest' => ['required', 'string', 'size:64'],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
