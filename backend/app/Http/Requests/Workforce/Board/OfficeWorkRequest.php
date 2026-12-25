<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Board;

use App\Domain\Workforce\Orders\WorkOfAnOffice;
use App\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What all the work of an office is narrowed to. */
final class OfficeWorkRequest extends FormRequest
{
    /** What the board is narrowed by as well. */
    public const NARROWS = ['from', 'given', 'who', 'department', 'role', 'entity', 'words'];

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'part' => ['sometimes', Rule::in(['all', 'open', ...array_keys(WorkOfAnOffice::PARTS)])],
            'state' => ['sometimes', Rule::in(['live', 'settled', 'all', ...Task::STATES])],
            'from' => ['sometimes', Rule::in(['law', 'strategy', 'workforce'])],
            'given' => ['sometimes', Rule::in(['yes', 'no'])],
            'who' => ['sometimes', 'regex:/^(me|nobody|[du][1-9][0-9]{0,14})$/D'],
            'department' => ['sometimes', 'integer', 'min:1'],
            'role' => ['sometimes', 'string', 'max:64'],
            'entity' => ['sometimes', 'integer', 'min:1'],
            'words' => ['sometimes', 'nullable', 'string', 'max:120'],
            'sort' => ['sometimes', Rule::in(['due', 'newest', 'ended'])],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
