<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Know;

use Illuminate\Foundation\Http\FormRequest;

/** The next version of the profile, for the changes whose seal was shown. */
final class MakeVersionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'seal' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
