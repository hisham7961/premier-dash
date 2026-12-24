<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Chances;

use Illuminate\Foundation\Http\FormRequest;

/** Which other one it is the same as. */
final class JoinOpportunityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'revision' => ['required', 'integer', 'min:1'],
            'into' => ['required', 'integer', 'min:1'],
            'because' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }
}
