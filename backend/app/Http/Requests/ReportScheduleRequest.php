<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Reporting\Definition\ReportDefinition;
use App\Models\ReportSchedule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Asking for a report to be produced on a cadence.
 *
 * The cadence is checked here; what the chosen report may be asked is checked by
 * `App\Domain\Reporting\SavedReport`, which owns that question for the whole application.
 */
class ReportScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'format' => ['required', Rule::in(ReportDefinition::TABLE_FORMATS)],
            'cadence' => ['required', Rule::in(ReportSchedule::CADENCES)],
            'hour' => ['required', 'integer', 'min:0', 'max:23'],
            // 0 is Sunday, matching Carbon's own dayOfWeek, which is what the delivery
            // compares against.
            'weekday' => ['required_if:cadence,weekly', 'nullable', 'integer', 'min:0', 'max:6'],
            // Capped at the 28th so that every month has the day: a schedule set for the
            // 31st would skip February entirely, which reads as a schedule that broke.
            'day_of_month' => [
                'required_if:cadence,'.implode(',', ReportSchedule::ON_A_DAY_OF_THE_MONTH), 'nullable', 'integer',
                'min:1', 'max:'.ReportSchedule::LAST_SAFE_DAY,
            ],
            'enabled' => ['sometimes', 'boolean'],
            'saved_report_id' => ['sometimes', 'nullable', 'integer'],

            'report' => ['required', 'string', 'max:64'],
            'dimensions' => ['sometimes', 'array', 'max:3'],
            'dimensions.*' => ['string', 'max:64'],
            'grain' => ['sometimes', 'nullable', 'string', 'max:32'],
            'tax' => ['sometimes', 'nullable', 'string', 'max:32'],
            'sort' => ['sometimes', 'nullable', 'string', 'max:64'],
            'direction' => ['sometimes', 'nullable', 'string', 'max:8'],
            'per_page' => ['sometimes', 'integer'],
            'range' => ['sometimes', 'nullable', 'string', 'max:32'],
            'start' => ['sometimes', 'nullable', 'string', 'max:10'],
            'end' => ['sometimes', 'nullable', 'string', 'max:10'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'weekday.required_if' => 'A weekly report needs a day of the week.',
            'day_of_month.required_if' => 'A report that repeats by the month, the quarter or the year needs a day of the month.',
            'day_of_month.max' => 'Choose a day from 1 to 28, so that every month has it.',
        ];
    }

    /**
     * Everything describing the report itself, for SavedReport to validate.
     *
     * @return array<string, mixed>
     */
    public function definitionInput(): array
    {
        return $this->only([
            'report', 'dimensions', 'grain', 'tax', 'sort', 'direction',
            'per_page', 'range', 'start', 'end',
        ]);
    }
}
