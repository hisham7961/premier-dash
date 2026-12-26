<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Links;

use Illuminate\Foundation\Http\FormRequest;

/** A reason, and the state of the thing its reader had before them. Each address adds what it is about. */
final class DecideRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $lock = ['required', 'integer', 'min:1'];

        return [
            'why' => ['required', 'string', 'max:500'],
            ...match ($this->route()?->getActionMethod()) {
                'another' => ['lock_version' => $lock, 'thing' => $lock],
                'several' => ['yes' => ['required', 'boolean'], 'matches' => ['required', 'array', 'min:1', 'max:100'], 'matches.*' => ['array:id,lock_version'], 'matches.*.id' => ['required', 'integer', 'min:1', 'distinct'], 'matches.*.lock_version' => $lock],
                'split' => ['lock_version' => $lock, 'parts' => ['required', 'array', 'min:1', 'max:100'], 'parts.*' => ['integer', 'min:1', 'distinct']],
                'join' => ['lock_version' => $lock, 'with' => $lock, 'with_lock_version' => $lock],
                default => ['lock_version' => $lock],
            },
        ];
    }
}
