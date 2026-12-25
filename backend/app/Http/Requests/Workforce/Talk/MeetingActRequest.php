<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Talk;

use Illuminate\Foundation\Http\FormRequest;

/** One act on a meeting: which fields it takes is said by its address. */
final class MeetingActRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'seen' => ['sometimes', 'integer', 'min:0'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'why' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'agrees_to_keep' => ['sometimes', 'boolean'],
            'digest' => ['sometimes', 'string', 'size:64'],
        ] + CallMeetingRequest::whoIsAsked() + [
            'yes' => ['sometimes', 'boolean'],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
