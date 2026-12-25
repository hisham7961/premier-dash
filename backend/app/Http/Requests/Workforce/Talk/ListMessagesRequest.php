<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Talk;

use App\Domain\Workforce\Talk\MessageList;
use App\Models\WorkforceMessage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Which messages of an office are listed. */
final class ListMessagesRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'box' => ['sometimes', Rule::in(MessageList::BOXES)],
            'kind' => ['sometimes', Rule::in(WorkforceMessage::KINDS)],
            'order' => ['sometimes', 'integer', 'min:1'],
            'project' => ['sometimes', 'integer', 'min:1'],
            'department' => ['sometimes', 'integer', 'min:1'],
            'meeting' => ['sometimes', 'integer', 'min:1'],
            'employee' => ['sometimes', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
