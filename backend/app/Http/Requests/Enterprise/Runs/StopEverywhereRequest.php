<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Runs;

use Illuminate\Foundation\Http\FormRequest;

/** Reading of one provider, or of everything where none is named, for every company. */
final class StopEverywhereRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'provider' => ['nullable', 'string', 'regex:/^[a-z][a-z0-9_]{1,63}$/D'],
            'why' => $this->isMethod('DELETE') ? ['prohibited'] : ['required', 'string', 'min:3', 'max:500'],
            'until' => $this->isMethod('DELETE') ? ['prohibited'] : ['nullable', 'date', 'after:now'],
        ];
    }
}
