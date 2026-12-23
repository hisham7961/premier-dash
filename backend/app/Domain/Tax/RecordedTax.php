<?php

declare(strict_types=1);

namespace App\Domain\Tax;

use Illuminate\Support\Facades\DB;

/**
 * Whether anything about tax is on record for a company, whatever its settings say about tax now.
 *
 * It answers for the settings and for the shelves of the report centre, neither of which may let a
 * recorded tax go out of sight because somebody turned tax off. What the tax comes to is for the
 * register to say: here it is only counted.
 */
final class RecordedTax
{
    /** @var array<string, string> what is counted, and the table it is kept in */
    private const KEPT_IN = [
        'in_the_books' => 'invoice_taxes',
        'returns' => 'legal_filings',
        'payments' => 'legal_tax_payments',
        'claims' => 'legal_tax_refund_claims',
        'other_events' => 'legal_tax_liability_events',
    ];

    /** @param  list<int>  $companyIds */
    public static function existsFor(array $companyIds): bool
    {
        foreach (self::KEPT_IN as $table) {
            if (DB::table($table)->whereIn('company_id', $companyIds)->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * How much of each is on record for one company. What Odoo posted is only said to be there or not:
     * its lines are not something anybody counts.
     *
     * @return array{in_the_books: bool, returns: int, payments: int, claims: int, other_events: int}
     */
    public static function of(int $companyId): array
    {
        $found = ['in_the_books' => DB::table(self::KEPT_IN['in_the_books'])->where('company_id', $companyId)->exists()];

        foreach (array_diff_key(self::KEPT_IN, $found) as $what => $table) {
            $found[$what] = DB::table($table)->where('company_id', $companyId)->count();
        }

        return $found;
    }
}
