<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Life;

use Illuminate\Foundation\Http\FormRequest;

/** A new right. Without `secrets` it is the one that was given on the page of the provider. */
final class RightRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'secrets' => [$this->routeIs('*.rotate') ? 'required' : 'sometimes', 'array', 'min:1', 'max:8'],
            'secrets.*' => ['required', 'string', 'max:16384'],
            'ends_at' => ['nullable', 'date'],
            'lock_version' => ['required', 'integer', 'min:1'],
        ];
    }
}
