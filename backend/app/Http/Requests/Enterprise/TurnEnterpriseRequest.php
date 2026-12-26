<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise;

use Illuminate\Foundation\Http\FormRequest;

/** On or off, for the installation or one company, and why. Who may ask is on the route. */
final class TurnEnterpriseRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['on' => ['required', 'boolean'], 'reason' => ['nullable', 'string', 'max:1000']];
    }
}
