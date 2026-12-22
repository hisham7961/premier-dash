<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Intelligence\CashFlow\CashFlowEngine;
use App\Domain\Intelligence\CashFlow\Horizon;
use App\Domain\Intelligence\CashFlow\Scenario;
use App\Domain\Intelligence\CashFlow\Stratum;
use Illuminate\Validation\Rule;

/**
 * How far forward to run a cash flow statement, on what basis, in which case.
 *
 * No as-of date is accepted. A cash statement starts from the money that is there now, and a
 * back-dated one would be only half back-dated: the residual on an invoice can be computed as at
 * any date, but how much of a purchase order has since been billed cannot — `qty_invoiced` is a
 * current figure with no history behind it. A statement that read receivables as at March and
 * purchase commitments as at today would be internally inconsistent in a way no reader could see.
 * V3 §36's what-if is where a hypothetical belongs; this one answers about today.
 *
 * The date range rules are inherited so a client sending the dashboard's window is not refused for
 * it, and nothing here reads them. The window a cash forecast runs over is the horizon, forward,
 * and the collection delays behind the expected basis are measured over the whole settlement
 * history rather than over a chosen period — a habit measured over the last thirty days is not a
 * habit.
 */
final class CashFlowRequest extends AnalyticsRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'horizon' => ['sometimes', 'integer', 'min:'.Horizon::MIN_DAYS, 'max:'.Horizon::MAX_DAYS],
            'grain' => ['sometimes', Rule::in(Horizon::grains())],
            'basis' => ['sometimes', Rule::in(CashFlowEngine::BASES)],
            'scenario' => ['sometimes', Rule::in(Scenario::ALL)],

            // A saved legal scenario to lay beside the bills. Not the case above, which says how
            // late customers pay.
            'legal_scenario' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'horizon.max' => 'A cash flow statement runs at most '.Horizon::MAX_DAYS.' days forward.',
        ];
    }

    public function horizon(): Horizon
    {
        // Thirty days, the first of §35's three presets.
        $days = (int) $this->input('horizon', Horizon::PRESETS[0]);

        return Horizon::of(
            BusinessTime::today(),
            $days,
            (string) $this->input('grain', Horizon::suggestGrain($days)),
        );
    }

    public function basis(): string
    {
        // Expected by default: a due date that nobody's customers have ever met is a worse
        // starting point for a cash decision than a measured one, and the confirmed basis is a
        // click away for a reader who wants the dates the documents actually say.
        return (string) $this->input('basis', Stratum::EXPECTED);
    }

    public function scenario(): string
    {
        return (string) $this->input('scenario', Scenario::BASE);
    }

    public function legalScenario(): ?int
    {
        return $this->filled('legal_scenario') ? $this->integer('legal_scenario') : null;
    }
}
