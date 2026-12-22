<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Models\LegalAccountingEntry;
use Brick\Math\BigDecimal;

/**
 * What the entries of a company's own books come to.
 *
 * One answer for each currency, because nobody recorded a rate between them. None of it is added to
 * what Odoo holds: one company's books are kept in one place, and two readings of one sale would be
 * two sales.
 */
final class OwnBooks
{
    /**
     * Income and expenses of the files taken in, between two days.
     *
     * @return list<array{currency: string, income: BigDecimal, expenses: BigDecimal, lines: int, from: string, to: string}>
     */
    public static function between(int $entityId, string $from, string $to): array
    {
        return LegalAccountingEntry::query()->accepted()
            ->where('legal_entity_id', $entityId)
            ->whereBetween('entry_date', [$from, $to])
            ->groupBy('currency')->orderBy('currency')
            ->toBase()
            ->selectRaw("currency, count(*) as lines, min(entry_date) as first_day, max(entry_date) as last_day,
                COALESCE(SUM(credit - debit) FILTER (WHERE account_type = 'income'), 0)::text as income,
                COALESCE(SUM(debit - credit) FILTER (WHERE account_type = 'expense'), 0)::text as expenses")
            ->get()
            ->map(static fn (object $row): array => [
                'currency' => (string) $row->currency,
                'income' => BigDecimal::of((string) $row->income),
                'expenses' => BigDecimal::of((string) $row->expenses),
                'lines' => (int) $row->lines,
                'from' => (string) $row->first_day,
                'to' => (string) $row->last_day,
            ])->all();
    }

    /**
     * What one file comes to on each side, whether or not it was taken in.
     *
     * A ledger that does not balance is shown as one that does not: it may be part of a longer one,
     * and whoever has the file knows.
     *
     * @return list<array{currency: string, debit: string, credit: string, balances: bool}>
     */
    public static function inFile(int $importId): array
    {
        return LegalAccountingEntry::query()
            ->where('legal_accounting_import_id', $importId)
            ->groupBy('currency')->orderBy('currency')
            ->toBase()
            ->selectRaw('currency, SUM(debit)::text as debit, SUM(credit)::text as credit, SUM(debit) = SUM(credit) as balances')
            ->get()
            ->map(static fn (object $row): array => [
                'currency' => (string) $row->currency, 'debit' => (string) $row->debit,
                'credit' => (string) $row->credit, 'balances' => (bool) $row->balances,
            ])->all();
    }
}
