<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Planning;

use Illuminate\Foundation\Http\FormRequest;

/** What a person counted for a key result. */
final class NoteCountRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'key_result' => ['required', 'string', 'max:40'],
            'value' => ['required', 'string', 'regex:/^-?\d{1,14}(\.\d{1,6})?$/'],
            'on' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
