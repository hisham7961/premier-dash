<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Rivals;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DecideRivalRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['confirm', 'exclude', 'reject', 'merge'])],
            'because' => ['nullable', 'required_unless:decision,confirm', 'string', 'min:3', 'max:1000'],
            'into' => ['prohibited_unless:decision,merge', 'required_if:decision,merge', 'integer', 'min:1'],
        ];
    }
}
