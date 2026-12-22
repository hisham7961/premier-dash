<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Statements;

use App\Domain\Access\CompanyContext;
use App\Models\Company;

/**
 * The financial statements this platform can draw, one company at a time.
 *
 * The caller has already decided which companies this reader may see. Each gets a statement of its
 * own, and nothing adds one to another.
 */
final class FinancialStatements
{
    public const TRIAL_BALANCE = 'trial_balance';

    public const BALANCE_SHEET = 'balance_sheet';

    public const PROFIT_AND_LOSS = 'profit_and_loss';

    public const CASH_FLOW = 'cash_flow_statement';

    /** @var list<string> */
    public const ALL = [self::TRIAL_BALANCE, self::BALANCE_SHEET, self::PROFIT_AND_LOSS, self::CASH_FLOW];

    public function __construct(
        private readonly CompanyContext $companies,
        private readonly TrialBalance $trialBalance,
        private readonly BalanceSheet $balanceSheet,
        private readonly ProfitAndLoss $profitAndLoss,
        private readonly CashMovement $cashMovement,
    ) {}

    public function of(string $kind, Company $company, string $from, string $to): Statement
    {
        return match ($kind) {
            self::TRIAL_BALANCE => $this->trialBalance->for($company, $from, $to),
            self::BALANCE_SHEET => $this->balanceSheet->for($company, $from, $to),
            self::PROFIT_AND_LOSS => $this->profitAndLoss->for($company, $from, $to),
            self::CASH_FLOW => $this->cashMovement->for($company, $from, $to),
            default => throw new \InvalidArgumentException("Unknown statement '{$kind}'."),
        };
    }

    /**
     * One statement after another, for every company in scope, as rows of a report.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(string $kind, string $from, string $to): array
    {
        $rows = [];

        foreach ($this->companies->companies() as $company) {
            $rows = [...$rows, ...$this->of($kind, $company, $from, $to)->rows()];
        }

        return $rows;
    }
}
