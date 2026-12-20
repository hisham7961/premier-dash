<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Access\CompanyContext;
use App\Domain\Budgeting\BudgetMeasure;
use App\Domain\Budgeting\BudgetPlanner;
use App\Domain\Budgeting\BudgetScope;
use App\Domain\Budgeting\BudgetSubject;
use App\Models\Budget;
use App\Models\Currency;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * One budget for one period — V3 §37.
 *
 * The four fields that say what a budget is about are checked together through `BudgetSubject`
 * rather than one at a time, because individually they are all fine and together they may be
 * nonsense: operating expenses budgeted by brand, or an activity budget on a company recorded as
 * doing three kinds of business. The subject's refusals are sentences and not codes, because they
 * reach a form a person has just filled in.
 *
 * The measure's own permission is enforced here as well as on read. §37 asks for "sensitive-financial
 * permissions", and a budget on payroll discloses what a business intends to pay its staff as
 * surely as the ledger discloses what it did pay — `targets.manage` was never meant to open that.
 */
class BudgetStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'company_id' => ['required', 'integer', Rule::in(app(CompanyContext::class)->ids())],
            'measure' => ['required', 'string', Rule::in(BudgetMeasure::all())],
            'scope' => ['required', 'string', Rule::in(BudgetScope::ALL)],
            'member_key' => ['required', 'string', 'max:190'],
            'period_type' => ['required', 'string', Rule::in(Budget::PERIOD_TYPES)],
            'period_start' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'currency_code' => ['required', ...Currency::codeRules()],
            // 100 means "tell me when it is spent". Below that is an early warning; above it is a
            // deliberate tolerance — a payroll budget that always lands at 103% is a plan that is
            // slightly wrong, not a monthly alarm.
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
            'company_id.in' => 'That company is not one you can see.',
            'measure.in' => 'A budget can only be set on a figure that is money and adds up over a period.',
            'amount.gt' => 'A budget of nothing is not a budget. Delete it instead.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('currency_code')) {
            $this->merge([
                'currency_code' => mb_strtoupper($this->string('currency_code')->trim()->value()),
            ]);
        }
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $measure = (string) $this->input('measure');

            if (! BudgetMeasure::isReadableBy($this->user(), $measure)) {
                $validator->errors()->add(
                    'measure',
                    sprintf(
                        'Your role does not open %s, so you cannot set a budget on it.',
                        BudgetMeasure::definition($measure)->label,
                    ),
                );

                return;
            }

            $subject = $this->subject();

            foreach ($subject->problems() as $problem) {
                $validator->errors()->add('scope', $problem);
            }

            $extra = $subject->extraPermission();

            if ($extra !== null && ! $this->user()->hasPermission($extra)) {
                $validator->errors()->add(
                    'member_key',
                    'Your role does not open that category of spending, so you cannot set a budget on it.',
                );
            }
        });
    }

    public function subject(): BudgetSubject
    {
        return BudgetSubject::of(
            (int) $this->input('company_id'),
            (string) $this->input('measure'),
            (string) $this->input('scope'),
            (string) $this->input('member_key'),
        );
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public function periodBounds(): array
    {
        return BudgetPlanner::boundsFor(
            (string) $this->input('period_start'),
            (string) $this->input('period_type'),
        );
    }
}
