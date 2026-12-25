<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Talk;

use Illuminate\Foundation\Http\FormRequest;

/** A question of the conversation that is given to an employee as work. */
final class AskForWorkRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'min:2', 'max:4000'],
            'due_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'offered_in' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'key' => ['sometimes', 'nullable', 'string', 'max:64'],
        ];
    }
}
