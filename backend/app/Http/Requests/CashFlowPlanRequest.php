<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Models\CashFlowAssumption;
use App\Models\Currency;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

/**
 * One planning assumption, entered by hand.
 *
 * The company is required and is never defaulted from the scope in view, for the same reason
 * `ReorderDecisionRequest` requires it: a figure filed against "whichever company happened to be
 * selected" is a mistake nobody sees until it is in a statement somebody acted on.
 *
 * The amount is a decimal string and not a float. It is money, it is stored at six places, and a
 * float would quietly round the only figure on the row that matters. It is also unsigned —
 * `direction` carries the sign — so a plan cannot be entered as a negative receipt that reads as
 * money arriving.
 *
 * The date must be today or later. A plan about a day that has been and gone is not a plan: there
 * is no bucket to put it in, and the statement would have to report it as something that did not
 * happen. Entering one is a mistake worth catching at the form rather than explaining in a warning.
 */
class CashFlowPlanRequest extends AnalyticsRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'company' => ['required', 'integer', 'min:1'],
            'direction' => ['required', Rule::in(CashFlowAssumption::DIRECTIONS)],
            'label' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'string', 'max:40', 'regex:/^\d{1,14}(\.\d{1,6})?$/', 'not_in:0,0.0,0.00'],
            // `amount_currency`, not `currency`: an analytics request already carries `currency`,
            // which is the currency the *statement* is read in. The currency a plan was written in
            // is a different thing, and one name for two would eventually be one bug.
            //
            // Checked against the currencies this installation has actually synchronised, not by
            // shape. A plan in a code nobody holds a rate for would be refused at read time by
            // withholding the whole planned layer, which is a confusing way to learn about a typo.
            'amount_currency' => ['required', ...Currency::codeRules()],
            'expected_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.BusinessTime::today()->toDateString()],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            // Named as the statement names it, by somebody who may know which taxes there are. The
            // company is the plan's own, so no other company's tax can be named here.
            'pays_for' => ['sometimes', 'nullable', 'string', 'max:96',
                'regex:/^'.$this->companyId().':\d+:[a-z_]+:\d{4}-\d{2}-\d{2}:\d{4}-\d{2}-\d{2}$/',
                'prohibited_if:direction,'.CashFlowAssumption::INFLOW,
                Rule::prohibitedIf(fn (): bool => ! $this->user()->hasPermission(Permissions::LEGAL_VIEW)),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'company.required' => (string) __('requests.plan_company'),
            'direction.in' => (string) __('requests.plan_direction'),
            'amount.regex' => (string) __('requests.plan_amount'),
            'amount.not_in' => (string) __('requests.plan_for_no_money'),
            'amount_currency.required' => (string) __('requests.plan_currency'),
            'amount_currency.size' => (string) __('requests.currency_code'),
            'expected_on.after_or_equal' => (string) __('requests.plan_day_to_come'),
            'pays_for.*' => (string) __('requests.plan_tax'),
        ];
    }

    public function companyId(): int
    {
        return (int) $this->input('company');
    }

    public function direction(): string
    {
        return (string) $this->input('direction');
    }

    public function label(): string
    {
        return trim((string) $this->input('label'));
    }

    public function amount(): string
    {
        return trim((string) $this->input('amount'));
    }

    public function amountCurrency(): string
    {
        return strtoupper(trim((string) $this->input('amount_currency')));
    }

    public function expectedOn(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->input('expected_on'))->startOfDay();
    }

    public function paysFor(): ?string
    {
        $tax = $this->input('pays_for');

        return is_string($tax) && $tax !== '' ? $tax : null;
    }

    public function note(): ?string
    {
        $note = $this->input('note');

        return is_string($note) && trim($note) !== '' ? trim($note) : null;
    }
}
