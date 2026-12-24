<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Planning;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Keep a suggested point, or leave it out and say why. */
final class DecidePointRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['keep', 'leave_out'])],
            'because' => ['required_if:decision,leave_out', 'nullable', 'string', 'max:1000'],
        ];
    }
}
