<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Officer;

use Illuminate\Foundation\Http\FormRequest;

/** Why the officer is paused or stopped, and for a pause the last day of it. */
final class PauseOfficerRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'because' => ['nullable', 'string', 'max:1000'],
            'until' => $this->routeIs('*.stop') ? ['prohibited'] : ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
