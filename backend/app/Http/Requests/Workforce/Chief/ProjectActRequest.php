<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Chief;

use App\Domain\Workforce\Plans\ProjectDesk;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** One act on a project. `seen` is the state whoever acts looked at, and `number` the version of the plan they mean. */
final class ProjectActRequest extends FormRequest
{
    private const WHY = ['required', 'string', 'max:2000'];

    private const NUMBER = ['required', 'integer', 'min:1'];

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return ['seen' => ['required', 'integer', 'min:1']] + match (substr((string) strrchr((string) $this->route()?->getName(), '.'), 1)) {
            'change' => ['request' => ['nullable', 'string', 'min:3', 'max:2000'], 'because' => ['nullable', 'string', 'max:2000'], ...AskRequest::known()],
            'accept' => ['number' => self::NUMBER],
            'ask_for_yes' => ['number' => self::NUMBER, 'note' => ['nullable', 'string', 'max:2000']],
            'refuse' => ['number' => self::NUMBER, 'why' => self::WHY],
            'without' => ['step' => ['required', 'string', 'max:60'], 'why' => self::WHY],
            'cancel' => ['why' => self::WHY],
            'decide' => [
                'yes' => ['required', 'boolean'], 'note' => ['nullable', 'required_if:yes,false', 'string', 'max:2000'],
                'next' => ['sometimes', 'list', 'max:10'], 'next.*' => ['array:title,to,due_on'], 'next.*.title' => ['required', 'string', 'max:200'],
                'next.*.to' => ['nullable', 'regex:/^[du][1-9][0-9]{0,14}$/D'], 'next.*.due_on' => ['nullable', 'date_format:Y-m-d'],
            ],
            'outcome' => ['outcome' => ['required', Rule::in(ProjectDesk::OUTCOMES)], 'note' => ['nullable', 'string', 'max:2000']],
            default => [],
        };
    }
}
