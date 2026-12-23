<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Money\Money;
use App\Models\AccountingEntryLine;
use App\Models\LegalTaxBookEntry;
use App\Models\Scopes\CompanyScope;
use Carbon\CarbonImmutable;

/**
 * What became of the entries that taxes were tied to.
 *
 * Naming an entry takes its tax out of what is counted from the return, because the payables carry it.
 * They do so for as long as it is posted. Cancelled, it would take the tax with it and nobody would
 * have paid anything, so it is looked at every time and never remembered.
 *
 * What is open is what the payables of the cash statement read, on the same day and by the same rule.
 */
final readonly class TaxEntriesToday
{
    /**
     * @param  iterable<LegalTaxBookEntry>  $ties  of one company
     * @return array<int, TaxEntryToday> by tie
     */
    public function of(int $companyId, iterable $ties, string $day): array
    {
        $ties = [...$ties];

        if ($ties === []) {
            return [];
        }

        $asOf = "'".CarbonImmutable::parse($day)->toDateString()."'::date";
        $residual = AccountingEntryLine::residualAsOfSql($asOf, AccountingEntryLine::RECONCILED_ALIAS);
        $lines = AccountingEntryLine::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->where('accounting_entry_lines.company_id', $companyId)
            ->posted()->payable()->whereNotNull('company_currency_code')
            ->whereIn('move_odoo_id', array_map(static fn (LegalTaxBookEntry $tie): int => (int) $tie->move_odoo_id, $ties))
            ->whereIn('odoo_connection_id', array_map(static fn (LegalTaxBookEntry $tie): int => (int) $tie->odoo_connection_id, $ties));

        AccountingEntryLine::joinReconciledUpTo($lines, $asOf, AccountingEntryLine::RECONCILED_ALIAS, [$companyId]);

        $found = [];

        foreach ($lines
            ->groupBy('odoo_connection_id', 'move_odoo_id', 'company_currency_code')
            ->toBase()
            ->selectRaw("odoo_connection_id as connection, move_odoo_id as entry, company_currency_code as currency, min(date) as dated,
                -sum(accounting_entry_lines.balance) as whole, -sum({$residual}) as open")
            ->get() as $line) {
            $whole = Money::of((string) $line->whole, (string) $line->currency);

            $found[(int) $line->connection.':'.(int) $line->entry] = match (true) {
                // A payable that is a debit is a claim of ours and stands for no tax that is owed.
                ! $whole->isPositive() => TaxEntryToday::gone(),
                substr((string) $line->dated, 0, 10) > $day => TaxEntryToday::later(),
                default => TaxEntryToday::found($whole, Money::of((string) $line->open, (string) $line->currency)),
            };
        }

        $today = [];

        foreach ($ties as $tie) {
            $today[(int) $tie->id] = $found[(int) $tie->odoo_connection_id.':'.(int) $tie->move_odoo_id] ?? TaxEntryToday::gone();
        }

        return $today;
    }
}
