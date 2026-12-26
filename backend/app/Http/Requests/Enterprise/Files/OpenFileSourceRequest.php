<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Files;

use Illuminate\Foundation\Http\FormRequest;

final class OpenFileSourceRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['kind' => ['required', 'string', 'max:16'], 'name' => ['required', 'string', 'max:160'], 'currency' => ['nullable', 'string', 'max:3'], 'zone' => ['required', 'string', 'max:64']];
    }

    public function currency(): ?string
    {
        $told = strtoupper(trim((string) $this->validated('currency')));

        return $told === '' ? null : $told;
    }
}
