<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Look;

use Illuminate\Foundation\Http\FormRequest;

/** What is wrong with a piece of evidence, and what is right where that is known. */
final class CorrectEvidenceRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['evidence_id' => ['required', 'integer', 'min:1'], 'right' => ['nullable', 'string', 'max:300'], 'because' => ['required', 'string', 'min:3', 'max:500']];
    }
}
