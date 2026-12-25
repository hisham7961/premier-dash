<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Ops;

use Illuminate\Foundation\Http\FormRequest;

/** Which state of a schedule the person looked at, and for a pause why. */
final class SeenScheduleRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'seen' => ['required', 'integer', 'min:0'],
            'why' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
