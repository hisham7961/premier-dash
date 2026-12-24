<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Statements;

use App\Domain\Access\AuthorityInView;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Business\LedgerDisclosure;
use App\Models\Company;
use App\Models\User;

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

    /** @var list<string> */
    private const TO_TAKE_COST_OF_SALES_AWAY = [Permissions::FINANCE_VIEW_COST_OF_SALES, Permissions::FINANCE_EXPORT_SENSITIVE_JOURNALS];

    public function __construct(
        private readonly AuthorityInView $authority,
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
    public function rows(string $kind, string $from, string $to, User $reader): array
    {
        $rows = [];
        $inDetail = $kind === self::PROFIT_AND_LOSS ? $this->costOfSalesOpenFor($reader) : [];

        foreach ($this->companies->companies() as $company) {
            $statement = $this->of($kind, $company, $from, $to);

            if ($kind === self::PROFIT_AND_LOSS && ! in_array((int) $company->id, $inDetail, true)) {
                $statement = ProfitAndLoss::withoutCostOfSalesInDetail($statement, $reader);
            }

            $rows = [...$rows, ...$statement->rows()];
        }

        return $rows;
    }

    /**
     * What a file of this statement holds beyond what the statement itself costs, asked again whenever
     * the file is opened.
     *
     * @return list<string>
     */
    public function reliesOn(string $kind, User $reader): array
    {
        return $kind === self::PROFIT_AND_LOSS && $this->mayTakeCostOfSalesAway($reader) ? self::TO_TAKE_COST_OF_SALES_AWAY : [];
    }

    /**
     * On a page each company by itself. In a file for all of them or for none, because the file is opened
     * again as a whole.
     *
     * @return list<int>
     */
    private function costOfSalesOpenFor(User $reader): array
    {
        return match (true) {
            ! $this->authority->isForAFile() => LedgerDisclosure::visibleByCompany($reader, $this->companies->ids())['cost_of_sales'] ?? [],
            $this->mayTakeCostOfSalesAway($reader) => $this->companies->ids(),
            default => [],
        };
    }

    private function mayTakeCostOfSalesAway(User $reader): bool
    {
        return $reader->firstMissing(self::TO_TAKE_COST_OF_SALES_AWAY) === null;
    }
}
