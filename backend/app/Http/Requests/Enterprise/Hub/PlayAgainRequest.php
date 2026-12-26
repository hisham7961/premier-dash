<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Hub;

use Illuminate\Foundation\Http\FormRequest;

/** Which events are played again, to whom, and, when it is done and not only foreseen, why. */
final class PlayAgainRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'events' => ['required', 'array', 'min:1', 'max:'.(int) config('premier.hub.again_at_once')],
            'events.*' => ['integer', 'min:1'],
            'hearer' => ['nullable', 'string', 'regex:/^[a-z][a-z_]{0,39}$/'],
            'why' => [$this->routeIs('*.events.again') ? 'required' : 'nullable', 'string', 'min:3', 'max:300'],
        ];
    }
}
