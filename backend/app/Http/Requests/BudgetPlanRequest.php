<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Access\CompanyContext;
use App\Domain\Budgeting\BudgetMeasure;
use App\Domain\Budgeting\BudgetScope;
use App\Models\BudgetPlan;
use App\Models\Currency;
use Illuminate\Validation\Rule;

/**
 * A recurring budget — V3 §37's "recurring monthly budgets and annual plans".
 *
 * Extends the single-budget request rather than restating it, so the subject rules — the measure's
 * permission, the scope the measure supports, the member that exists, the single-activity rule —
 * are written once and apply to both. Only the period fields differ: a plan covers a fiscal year,
 * not a month, and says whether the amount given is the year's total or each month's.
 */
class BudgetPlanRequest extends BudgetStoreRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'company_id' => ['required', 'integer', Rule::in(app(CompanyContext::class)->ids())],
            'name' => ['required', 'string', 'max:190'],
            'measure' => ['required', 'string', Rule::in(BudgetMeasure::all())],
            'scope' => ['required', 'string', Rule::in(BudgetScope::ALL)],
            'member_key' => ['required', 'string', 'max:190'],
            'fiscal_year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'cadence' => ['required', 'string', Rule::in(BudgetPlan::CADENCES)],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'currency_code' => ['required', ...Currency::codeRules()],
            'alert_at_percent' => ['sometimes', 'integer', 'min:1', 'max:500'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'cadence.in' => 'A plan either repeats every month or sets a total for the year.',
            'amount.gt' => 'A plan of nothing is not a plan. Delete it instead.',
        ];
    }
}
