<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Statements;

use App\Models\Company;
use Brick\Math\BigDecimal;

/**
 * Every account of one company: what it carried in, what moved, and what it carries out.
 *
 * Balances are debit less credit. A set of books that does not balance is shown with the
 * difference on a line of its own, because a trial balance that quietly balances is the one report
 * nobody can use to find out that the books do not.
 */
final class TrialBalance
{
    public const COLUMNS = ['opening', 'debit', 'credit', 'closing'];

    public function __construct(private readonly LedgerBalances $ledger) {}

    public function for(Company $company, string $from, string $to): Statement
    {
        $books = StatementBooks::of($company, $from, $to, balances: true);

        if ($books->problem !== null) {
            return $books->withheld('trial_balance', $from, $to, self::COLUMNS);
        }

        $lines = [];
        $totals = array_fill_keys(self::COLUMNS, BigDecimal::zero());

        foreach ($this->ledger->accounts((int) $company->id, $from, $to) as $account) {
            if ($account->isEmpty()) {
                continue;
            }

            $amounts = [
                'opening' => $account->opening,
                'debit' => $account->debit,
                'credit' => $account->credit,
                'closing' => $account->closing,
            ];

            foreach ($amounts as $column => $amount) {
                $totals[$column] = $totals[$column]->plus($amount);
            }

            $lines[] = Accounts::line($account, $amounts);
        }

        $lines[] = new StatementLine('total', StatementLine::TOTAL, 'Total', 'الإجمالي', $totals);

        $difference = $totals['debit']->minus($totals['credit']);

        if (! $difference->isZero() || ! $totals['opening']->isZero() || ! $totals['closing']->isZero()) {
            $lines[] = new StatementLine(
                'difference',
                StatementLine::TOTAL,
                'Books out of balance by',
                'الدفاتر غير متوازنة بمقدار',
                [
                    'opening' => $totals['opening'],
                    'debit' => $difference->isPositive() ? $difference : null,
                    'credit' => $difference->isNegative() ? $difference->negated() : null,
                    'closing' => $totals['closing'],
                ],
                note: 'Debits and credits should be equal. The entries that do not balance are named by the ledger checks of the closing page.',
                noteAr: 'يجب أن يتساوى المدين والدائن. والقيود غير المتوازنة تسمّيها فحوص دفتر الأستاذ في صفحة الإقفال.',
            );
        }

        return $books->drawn('trial_balance', $from, $to, self::COLUMNS, $lines);
    }
}
