<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Wire;

use Illuminate\Foundation\Http\FormRequest;

/** What was pasted as the right to read. It goes to the desk and into no log, no message and no answer. */
final class SecretsRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'secrets' => ['required', 'array', 'min:1', 'max:8'],
            'secrets.*' => ['required', 'string', 'max:16384'],
            'ends_at' => ['nullable', 'date'],
            'lock_version' => ['required', 'integer', 'min:1'],
        ];
    }
}
