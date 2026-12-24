<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Presence;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class WriteDraftRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'text' => ['required', 'string', 'min:2', 'max:5000'],
            'language' => ['required', Rule::in(['ar', 'en'])],
        ];
    }
}
