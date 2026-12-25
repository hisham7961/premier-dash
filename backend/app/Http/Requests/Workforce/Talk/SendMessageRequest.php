<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Talk;

use App\Models\WorkforceMessage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A message to an employee, a person or the team of a piece of work. */
final class SendMessageRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(WorkforceMessage::KINDS)],
            'words' => ['required', 'string', 'max:'.config('premier.workforce.talk.words')],
            'about' => ['required', 'array:kind,id'],
            'about.kind' => ['required', Rule::in(array_keys(WorkforceMessage::ABOUT))],
            'about.id' => ['required', 'integer', 'min:1'],
            'to' => ['sometimes', 'nullable', 'string', MessageRules::WHO],
            'mentions' => ['sometimes', 'array', 'list', 'max:'.config('premier.workforce.talk.mentions')],
            'mentions.*' => ['integer', 'min:1', 'distinct'],
            'answers' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'due_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'expects' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'key' => ['sometimes', 'nullable', 'string', 'max:64'],
        ] + MessageRules::references('refs');
    }
}
