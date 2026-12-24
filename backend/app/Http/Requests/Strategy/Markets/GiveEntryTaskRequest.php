<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Markets;

use App\Domain\Strategy\Markets\EntryDesk;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** One thing a paper still asks for, given to somebody. */
final class GiveEntryTaskRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'ask' => ['required', Rule::in(EntryDesk::ASKS)],
            'detail' => ['nullable', 'string', 'max:2000'],
            'target_on' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
