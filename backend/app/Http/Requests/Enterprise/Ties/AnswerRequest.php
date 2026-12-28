<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Ties;

use Illuminate\Foundation\Http\FormRequest;

/** The answer of the second person, to exactly what they read. */
final class AnswerRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['seen_digest' => ['required', 'string', 'size:64'], 'note' => ['nullable', 'string', 'max:500']];
    }
}
