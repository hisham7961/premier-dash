<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Marketing;

use Illuminate\Foundation\Http\FormRequest;

/** The next step of an experiment, on what was seen of it. */
final class StepRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['lock_version' => ['required', 'integer', 'min:1'], ...($this->routeIs('*.end') ? ['last_day' => ['required', 'date_format:Y-m-d']] : [])];
    }
}
