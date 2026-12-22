<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Budgeting\BudgetMeasure;
use App\Domain\Budgeting\BudgetScope;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Models\Budget;
use Illuminate\Validation\Rule;

/**
 * Which budgets to read, and over what period — V3 §37.
 *
 * The date range inherited from `AnalyticsRequest` says which budget periods to list: every budget
 * whose period overlaps it. Overlap and not containment, because an owner looking at "this month"
 * expects to see the annual plan that covers it as well as the month's own row.
 *
 * The measure filter is validated against the registry but not against the reader's permissions —
 * a measure they cannot read is simply not in the answer, and the progress engine withholds it by
 * name rather than the list pretending it does not exist. Validating it here would turn a
 * permission question into a "no such measure" message, which is a different and misleading claim.
 */
class BudgetRequest extends AnalyticsRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'measure' => ['sometimes', 'string', Rule::in(BudgetMeasure::all())],
            'scope' => ['sometimes', 'string', Rule::in(BudgetScope::ALL)],
            'member_key' => ['sometimes', 'string', 'max:190'],
            'period_type' => ['sometimes', 'string', Rule::in(Budget::PERIOD_TYPES)],
            'plan_id' => ['sometimes', 'integer', 'min:1'],
            'fiscal_year' => ['sometimes', 'integer', 'min:2000', 'max:2100'],
            // Only the export route reads this. Validated here rather than in a request of its
            // own, because the two endpoints ask the identical question and differ only in
            // whether the answer is drawn or written to a file.
            'format' => ['sometimes', 'string', Rule::in(ReportDefinition::TABLE_FORMATS)],
        ];
    }
}
