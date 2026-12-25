<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Academy;

use Illuminate\Foundation\Http\FormRequest;

/** Which version is tried, and on which exercises of the office where it is not on all. */
final class AskTrialRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'version_id' => ['required', 'integer', 'min:1'],
            'exercises' => ['nullable', 'array', 'max:30'],
            'exercises.*' => ['integer', 'min:1'],
        ];
    }
}
