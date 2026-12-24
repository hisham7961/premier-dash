<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy;

use Illuminate\Foundation\Http\FormRequest;

/** On or off, and why. Who may ask is on the route. */
final class TurnStrategyRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['on' => ['required', 'boolean'], 'reason' => ['nullable', 'string', 'max:1000']];
    }
}
