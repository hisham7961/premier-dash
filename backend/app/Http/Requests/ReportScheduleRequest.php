<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Enterprise\Views\Files\PlannedView;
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
            // For a page of the connectivity center: which, whose, and what it is asked, in the words of its address.
            'view' => ['required_if:report,'.PlannedView::REPORT, 'nullable', 'string', 'max:96'],
            'companies' => ['required_if:report,'.PlannedView::REPORT, 'nullable', 'array', 'min:1', 'max:50'],
            'companies.*' => ['integer', 'distinct', 'min:1'],
            'question' => ['sometimes', 'nullable', 'array', 'max:20'],
            'question.*' => ['nullable', 'max:120'],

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
            'weekday.required_if' => (string) __('requests.weekly_needs_a_weekday'),
            'day_of_month.required_if' => (string) __('requests.monthly_needs_a_day'),
            'day_of_month.max' => (string) __('requests.day_every_month_has'),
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
