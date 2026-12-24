<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Look;

use Illuminate\Foundation\Http\FormRequest;

/** Two that were found are one and the same. */
final class SameAsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['party_id' => ['required', 'integer', 'min:1'], 'because' => ['required', 'string', 'min:3', 'max:500']];
    }
}
