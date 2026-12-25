<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Talk;

use App\Models\WorkforceMeeting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A meeting somebody calls, now or at a moment to come. */
final class CallMeetingRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'subject' => ['required', 'string', 'max:200'],
            'aim' => ['required', 'string', 'max:2000'],
            'kind' => ['sometimes', Rule::in(WorkforceMeeting::KINDS)],
            'agenda' => ['sometimes', 'array', 'list', 'max:20'],
            'agenda.*' => ['required', 'string', 'max:300'],
            'about' => ['sometimes', 'nullable', 'array:kind,id'],
            'about.kind' => ['required_with:about', Rule::in(['order', 'project', 'department'])],
            'about.id' => ['required_with:about', 'integer', 'min:1'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'keeps_words' => ['sometimes', 'boolean'],
            'limits' => ['sometimes', 'array:seconds,pages,tokens'],
            'limits.*' => ['integer', 'min:1'],
            'key' => ['sometimes', 'nullable', 'string', 'max:64'],
        ] + self::whoIsAsked() + MessageRules::references('evidence');
    }

    /** @return array<string, list<mixed>> */
    public static function whoIsAsked(): array
    {
        $most = (string) config('premier.workforce.talk.people_in_a_meeting');

        return [
            'people' => ['sometimes', 'array', 'list', 'max:'.$most],
            'people.*' => ['integer', 'min:1', 'distinct'],
            'employees' => ['sometimes', 'array', 'list', 'max:'.$most],
            'employees.*' => ['array:id,asked_for'],
            'employees.*.id' => ['required', 'integer', 'min:1', 'distinct'],
            'employees.*.asked_for' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @param  array<int, array{id: int|string, asked_for?: string|null}>  $employees
     * @return array<int, string>
     */
    public static function employees(array $employees): array
    {
        return array_column(array_map(static fn (array $one): array => ['id' => (int) $one['id'], 'asked' => (string) ($one['asked_for'] ?? '')], $employees), 'asked', 'id');
    }
}
