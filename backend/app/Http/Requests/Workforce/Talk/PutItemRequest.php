<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Talk;

use App\Models\WorkforceMeetingItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Something laid before a meeting. */
final class PutItemRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(WorkforceMeetingItem::KINDS)],
            'words' => ['required', 'string', 'max:'.config('premier.workforce.talk.words')],
            'answers' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'belongs_to' => ['sometimes', Rule::in(WorkforceMeetingItem::BELONGS_TO)],
            'to' => ['sometimes', 'nullable', 'string', MessageRules::WHO],
            'due_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ] + MessageRules::references('refs');
    }
}
