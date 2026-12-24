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

    /** What the profit and loss names for whoever may see it, by the part of the ledger it is of. */
    private const NAMED_FOR_SOME = ['cost_of_sales' => Permissions::FINANCE_VIEW_COST_OF_SALES, 'owners' => Permissions::FINANCE_VIEW_SENSITIVE_ACCOUNTS];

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
        $open = $kind === self::PROFIT_AND_LOSS ? $this->namedFor($reader) : [];

        foreach ($this->companies->companies() as $company) {
            $statement = $this->of($kind, $company, $from, $to);

            if ($kind === self::PROFIT_AND_LOSS && ! in_array((int) $company->id, $open['owners'], true)) {
                $statement = ProfitAndLoss::withoutSensitiveAccounts($statement, LedgerDisclosure::accountsOfOwners((int) $company->odoo_connection_id), $reader);
            }

            if ($kind === self::PROFIT_AND_LOSS && ! in_array((int) $company->id, $open['cost_of_sales'], true)) {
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
        $taken = $kind === self::PROFIT_AND_LOSS
            ? array_values(array_filter(self::NAMED_FOR_SOME, static fn (string $permission): bool => self::mayTakeAway($reader, $permission))) : [];

        return $taken === [] ? [] : [...$taken, Permissions::FINANCE_EXPORT_SENSITIVE_JOURNALS];
    }

    /**
     * On a page each company by itself. In a file for all of them or for none, because the file is opened
     * again as a whole.
     *
     * @return array{cost_of_sales: list<int>, owners: list<int>} the companies each part is named for
     */
    private function namedFor(User $reader): array
    {
        $companies = $this->companies->ids();
        $onAPage = $this->authority->isForAFile() ? null : LedgerDisclosure::visibleByCompany($reader, $companies);
        $named = [];

        foreach (self::NAMED_FOR_SOME as $part => $permission) {
            $named[$part] = match (true) {
                $onAPage !== null => $onAPage[$part] ?? [],
                self::mayTakeAway($reader, $permission) => $companies,
                default => [],
            };
        }

        return $named;
    }

    private static function mayTakeAway(User $reader, string $permission): bool
    {
        return $reader->firstMissing([$permission, Permissions::FINANCE_EXPORT_SENSITIVE_JOURNALS]) === null;
    }
}
