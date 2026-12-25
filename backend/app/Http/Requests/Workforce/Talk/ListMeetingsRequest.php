<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Talk;

use App\Models\WorkforceMeeting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Which meetings of an office are listed. */
final class ListMeetingsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'state' => ['sometimes', Rule::in(['coming', 'past', ...WorkforceMeeting::STATES])],
            'order' => ['sometimes', 'integer', 'min:1'],
            'words' => ['sometimes', 'nullable', 'string', 'max:120'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
