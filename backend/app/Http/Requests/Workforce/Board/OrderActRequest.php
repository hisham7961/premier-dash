<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Board;

use Illuminate\Foundation\Http\FormRequest;

/** One act on a piece of work. `seen` is the version whoever acts looked at, so that nobody writes over another. */
final class OrderActRequest extends FormRequest
{
    private const WHY = ['required', 'string', 'max:2000'];

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['seen' => ['required', 'integer', 'min:0']] + match (substr((string) strrchr((string) $this->route()?->getName(), '.'), 1)) {
            'answer' => ['answer' => ['required', 'string', 'max:4000']],
            'redirect' => ['why' => self::WHY, 'purpose' => ['sometimes', 'string', 'max:2000'], 'due_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'], ...GiveOrderRequest::aim()],
            'reassign' => ['to' => ['required', 'regex:/^[du][1-9][0-9]{0,14}$/D'], 'done' => ['required', 'string', 'max:4000'], 'open' => ['nullable', 'string', 'max:4000'], 'reviewer' => ['nullable', 'regex:/^[du][1-9][0-9]{0,14}$/D']],
            'pause', 'reopen' => ['why' => self::WHY],
            'cancel' => ['why' => self::WHY, 'with_parts' => ['sometimes', 'boolean']],
            'finish' => ['done' => self::WHY],
            'needs' => ['order' => ['required', 'integer', 'min:1'], 'kind' => ['sometimes', 'in:finished,result']],
            default => [],
        };
    }
}
