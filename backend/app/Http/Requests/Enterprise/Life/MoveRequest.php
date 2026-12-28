<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Life;

use Illuminate\Foundation\Http\FormRequest;

/** One move of an account. `lock_version` is the one that was read, so nobody moves what somebody else changed meanwhile. */
final class MoveRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'lock_version' => ['required', 'integer', 'min:1'],
            'why' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'goes_on_with' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'rights' => ['sometimes', 'array', 'max:200'],
            'rights.*' => ['string', 'max:300'],
        ];
    }
}
