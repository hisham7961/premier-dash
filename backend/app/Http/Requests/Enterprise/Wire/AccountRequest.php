<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Wire;

use Illuminate\Foundation\Http\FormRequest;

/** An account as it is described: which provider, its name and what its connector asks to be typed. Never a secret. */
final class AccountRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $isNew = $this->isMethod('post');

        return [
            'provider' => $isNew ? ['required', 'string', 'max:64'] : ['prohibited'],
            'name' => [$isNew ? 'required' : 'sometimes', 'string', 'max:160'],
            'settings' => ['sometimes', 'array', 'max:20'],
            // An empty box arrives as null. Whether one may be empty its connector says.
            'settings.*' => ['nullable', 'string', 'max:253'],
            'lock_version' => $isNew ? ['prohibited'] : ['required', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, ?string>|null null where they were not sent and stay */
    public function settings(): ?array
    {
        return $this->has('settings') ? (array) $this->validated('settings') : null;
    }
}
