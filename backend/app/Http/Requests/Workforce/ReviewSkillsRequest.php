<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce;

use Illuminate\Foundation\Http\FormRequest;

/** The skills somebody read and puts on, each in the version they read, and what they have to say about it. */
final class ReviewSkillsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'skills' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'skills.*' => ['required', 'array:key,version,seen'],
            'skills.*.key' => ['required', 'string', 'max:64', 'regex:/^[a-z_]+$/D', 'distinct'],
            'skills.*.version' => ['required', 'integer', 'min:1', 'max:100000'],
            // What the page showed of it, as it was given. One nobody decided about yet has none.
            'skills.*.seen' => ['nullable', 'string', 'size:16'],
            'note' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }

    /** @return array<string, int> */
    public function versions(): array
    {
        return array_map(intval(...), array_column($this->validated('skills'), 'version', 'key'));
    }

    /** @return array<string, string|null> */
    public function seen(): array
    {
        return array_column(array_map(static fn (array $one): array => $one + ['seen' => null], $this->validated('skills')), 'seen', 'key');
    }
}
