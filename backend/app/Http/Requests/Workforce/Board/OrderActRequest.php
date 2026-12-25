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
            'decline' => ['why' => self::WHY],
            'ask_back' => ['question' => self::WHY],
            'attach' => ['said' => self::WHY, ...self::shown()],
            'done_outside' => ['said' => self::WHY, ...self::shown(), 'happened_on' => ['required', 'date_format:Y-m-d']],
            default => [],
        };
    }

    /** @return array<string, list<mixed>> what shows it: a paper of the company, or where it is found outside */
    private static function shown(): array
    {
        return ['document_id' => ['sometimes', 'nullable', 'integer', 'min:1'], 'reference' => ['sometimes', 'nullable', 'string', 'max:200'], 'happened_on' => ['sometimes', 'nullable', 'date_format:Y-m-d']];
    }
}
