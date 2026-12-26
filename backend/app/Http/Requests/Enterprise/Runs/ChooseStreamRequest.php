<?php

declare(strict_types=1);

namespace App\Http\Requests\Enterprise\Runs;

use Illuminate\Foundation\Http\FormRequest;

/** What is read of a source, how often and from which day on. */
final class ChooseStreamRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'is_on' => ['required', 'boolean'],
            'every_minutes' => ['nullable', 'integer', 'min:1', 'max:527040'],
            'from_day' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
