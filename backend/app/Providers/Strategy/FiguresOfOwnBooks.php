<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Books\AccountsClosed;
use App\Domain\Legal\Derived\EntriesRead;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Reporting\Statements\FinancialStatements;
use App\Domain\Strategy\Ports\OwnBooksFigures;
use App\Http\Support\OwnBooksDoor;
use App\Models\LegalEntity;
use App\Models\User;
use App\Providers\Legal\OwnStatements;

/**
 * The figures of books that are kept here, by the names the center asks for.
 *
 * An entry says that an amount is income or an expense, and nothing finer. What rests on more than that is
 * answered with why these books do not say it, and never with the nearest figure there is.
 */
final readonly class FiguresOfOwnBooks implements OwnBooksFigures
{
    public const TURNOVER = 'turnover';

    public const EXPENSES = 'expenses';

    public const PROFIT = 'profit';

    /** What the registry of metrics calls them, and what these books hold under it. */
    private const SAID = [
        'turnover' => self::TURNOVER, 'ledger_revenue' => self::TURNOVER,
        'expenses' => self::EXPENSES, 'total_expenses' => self::EXPENSES,
        'profit' => self::PROFIT, 'net_profit' => self::PROFIT,
    ];

    /** Figures that ask an entry for more than it says, by what it is that it does not say. */
    private const NOT_SAID = [
        OwnBooks::COSTS => ['gross_profit', 'cost_of_sales', 'margin_percent', 'operating_expenses', 'operating_profit', 'cash_operating_expenses', 'expense_to_revenue'],
        OwnBooks::JOURNALS => ['cash', 'cash_flow', 'collections', 'payment_count', 'average_payment', 'settled_amount', 'collection_rate'],
        OwnBooks::KINDS => ['receivables', 'payables', 'outstanding_balance', 'depreciation_expense'],
    ];

    public function __construct(private OwnStatements $statements) {}

    public function metric(LegalEntity $company, string $id, DateRange $days): Metric
    {
        [$from, $to] = [$days->startDate(), $days->endDate()];
        $asked = self::SAID[$id] ?? null;
        $reader = WhoAsks::now();
        $withheld = $asked === null || $reader === null ? null : $this->whyNot($asked, $reader, $company, $from, $to);

        if ($withheld !== null) {
            return $withheld;
        }

        // Entries from before a company was on Odoo stay on record. They speak for it no longer.
        $read = EntityBooks::verifiedCompanies($company) === [] ? OwnBooks::over($company, $from, $to) : null;

        return match (true) {
            $read === null => EntityBooks::whyNotOnOdoo($company),
            // Days before there was a company have no turnover, which is not one of nought.
            $asked === self::TURNOVER => $read->isBeforeTheCompany() ? $read->whyNoResult() ?? $read->turnover() : $read->turnover(),
            $asked === self::PROFIT => $read->profit(),
            $asked === self::EXPENSES => $this->expenses($company, $read, $from, $to),
            default => OwnBooks::doNotSay(self::unsaid($id)),
        };
    }

    /**
     * Without a company named, all that any company's books could ask for. Where the company is known, the
     * right to the closed accounts is asked for only if it has some.
     */
    public function needs(string $id, ?LegalEntity $company = null): array
    {
        return $company !== null && AccountsClosed::of((int) $company->id) === []
            ? [Permissions::BOOKS_VIEW_STATEMENTS]
            : [Permissions::BOOKS_VIEW_STATEMENTS, Permissions::BOOKS_VIEW_SENSITIVE];
    }

    /** What went out of these books as expenses, in whole months that hold something. */
    private function expenses(LegalEntity $company, EntriesRead $read, string $from, string $to): Metric
    {
        return $read->whyNoResult() ?? OwnStatements::figure(
            $this->statements->of(FinancialStatements::PROFIT_AND_LOSS, $company, $from, $to), 'expenses',
        )->withMeta($read->meta());
    }

    private function whyNot(string $asked, User $reader, LegalEntity $company, string $from, string $to): ?Metric
    {
        return $asked === self::TURNOVER
            ? OwnBooksDoor::whyNotTheIncome($reader, $company, $from, $to)
            : OwnBooksDoor::whyNotTheExpenses($reader, $company, $from, $to);
    }

    private static function unsaid(string $id): string
    {
        foreach (self::NOT_SAID as $what => $ids) {
            if (in_array($id, $ids, true)) {
                return $what;
            }
        }

        // Orders, invoices, products and customers: these books have none of them.
        return OwnBooks::TRADED;
    }
}
