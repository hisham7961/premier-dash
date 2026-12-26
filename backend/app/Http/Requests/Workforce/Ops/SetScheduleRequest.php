<?php

declare(strict_types=1);

namespace App\Http\Requests\Workforce\Ops;

use App\Domain\Workforce\Rhythm\ScheduleBook;
use App\Domain\Workforce\Staff\Terms;
use App\Domain\Workforce\Work\Methods;
use App\Models\WorkforceOrder;
use App\Models\WorkforceSchedule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** What comes again, for whom and when. Changing one, only what is said is another. */
final class SetScheduleRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $isNew = $this->isMethod('POST');
        $needed = $isNew ? 'required' : 'sometimes';

        return [
            ...($isNew ? [
                'does' => ['nullable', Rule::in([WorkforceSchedule::WORK, WorkforceSchedule::PROJECT, WorkforceSchedule::DAY_END])],
                'deployment' => ['exclude_if:does,'.WorkforceSchedule::DAY_END, 'required', 'integer', 'min:1'],
            ] : ['seen' => ['required', 'integer', 'min:0']]),
            'name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'purpose' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'every' => [$needed, Rule::in(Terms::RHYTHMS)],
            'at' => [$needed, 'date_format:H:i'],
            'on_day' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:28'],
            'from_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'skill' => ['sometimes', 'nullable', 'string', 'max:64', 'prohibits:method'],
            'method' => ['sometimes', 'nullable', Rule::in(array_keys(Methods::all()))],
            // To the Chief of Staff it is the request itself.
            'question' => [...($isNew ? ['required_if:does,'.WorkforceSchedule::PROJECT] : ['sometimes']), 'nullable', 'string', 'max:2000'],
            'priority' => ['sometimes', Rule::in(WorkforceOrder::PRIORITIES)],
        ];
    }

    /** @return array<string, mixed> in the words of {@see ScheduleBook::SAYS} */
    public function says(): array
    {
        $says = [];

        foreach (['purpose' => 'purpose', 'every' => 'every', 'at' => 'at', 'on_day' => 'on_day', 'from_on' => 'from_on', 'skill' => 'skill_key', 'method' => 'method_key', 'priority' => 'priority'] as $said => $kept) {
            $this->has($said) && $says[$kept] = $this->validated($said);
        }

        if (trim((string) $this->validated('name')) !== '') {
            $says['names'] = ['en' => trim((string) $this->validated('name')), 'ar' => trim((string) $this->validated('name'))];
        }

        if ($this->has('question')) {
            $says['input'] = trim((string) $this->validated('question')) === '' ? [] : ['question' => trim((string) $this->validated('question'))];
        }

        // Another rhythm has other days: the one of the week is none of the month.
        if (isset($says['every']) && in_array($says['every'], ['day', 'workday'], true)) {
            $says['on_day'] = null;
        }

        return $says;
    }
}
