<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Guard;

use App\Domain\Analytics\Support\Recurrence;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Guard\Watching;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SetGuardianRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'is_on' => ['sometimes', 'required', 'boolean'],
            'cadence' => ['sometimes', 'required', 'string', Rule::in([Recurrence::DAILY, Recurrence::WEEKLY, Recurrence::MONTHLY, Recurrence::QUARTERLY])],
            'hour' => ['sometimes', 'required', 'integer', 'between:0,23'],
            'weekday' => ['sometimes', 'required', 'integer', 'between:0,6'],
            'month_day' => ['sometimes', 'required', 'integer', 'between:1,28'],
            'hears_changes' => ['sometimes', 'required', 'boolean'],
            'rest_hours' => ['sometimes', 'required', 'integer', 'between:1,168'],
            'opens_tasks' => ['sometimes', 'required', 'boolean'],
            'tells_from' => ['sometimes', 'required', 'string', Rule::in(Severity::ALL)],
            'told_to' => ['sometimes', 'present', 'array', 'max:25'],
            'told_to.*' => ['integer', 'distinct', 'min:1'],
            'quiet_days' => ['sometimes', 'required', 'integer', 'between:0,90'],
            'priority' => ['sometimes', 'required', 'integer', 'between:1,3'],
            // Empty is no limit of its own.
            'minutes_a_day' => ['sometimes', 'nullable', 'integer', 'between:1,240'],
            'tasks_a_day' => ['sometimes', 'nullable', 'integer', 'between:0,50'],
            'because' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }

    /** @return array<string, mixed> what was sent of what one person may set, in the kinds it is kept in */
    public function settings(): array
    {
        $given = $this->safe()->only(Watching::SET_BY_ONE);

        foreach ($given as $name => $value) {
            $given[$name] = match (true) {
                in_array($name, ['is_on', 'hears_changes', 'opens_tasks'], true) => (bool) $value,
                $name === 'told_to' => array_values(array_map(intval(...), $value)),
                in_array($name, ['cadence', 'tells_from'], true) => (string) $value,
                $value === null => null,
                default => (int) $value,
            };
        }

        return $given;
    }
}
