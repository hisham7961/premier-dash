<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Markets;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Keep a party in the book, or leave it with a reason. */
final class DecidePartnerRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['confirm', 'exclude', 'reject'])],
            'because' => ['nullable', 'required_unless:decision,confirm', 'string', 'min:3', 'max:1000'],
        ];
    }
}
