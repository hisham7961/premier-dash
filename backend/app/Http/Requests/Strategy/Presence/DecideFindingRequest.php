<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Presence;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DecideFindingRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['set_aside', 'open'])],
            'because' => ['nullable', 'required_if:decision,set_aside', 'string', 'min:3', 'max:1000'],
        ];
    }
}
