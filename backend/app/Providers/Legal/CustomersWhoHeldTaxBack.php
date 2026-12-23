<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Legal\Tax\PostedTax;
use App\Domain\Legal\Tax\SalesTaxedAbroad;
use App\Models\Invoice;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Customers' documents with a tax taken off, out of the mirror and by the owner's own sorting of taxes.
 */
final readonly class CustomersWhoHeldTaxBack implements SalesTaxedAbroad
{
    /** What the tax lines of a customer's document come to, with the sign they were posted with. */
    private const TAKEN_OFF = 'tax_collected';

    public function heldBack(array $companies, string $home, string $from, string $to, ?array $documents = null): Collection
    {
        return $this->fromElsewhere($companies, $home, $from, $to, $documents)
            ->joinSub(
                self::lines()->where('declared.category', PostedTax::WITHHELD)
                    ->selectRaw('f.invoice_id, -('.RecordSets::sum(self::TAKEN_OFF).') as held_back')->groupBy('f.invoice_id'),
                'withheld', 'withheld.invoice_id', '=', 'document.id',
            )
            ->where('withheld.held_back', '!=', 0)
            ->selectRaw('document.id, document.odoo_connection_id, document.odoo_id, document.name, document.invoice_date')
            ->selectRaw('document.company_currency_code as code, document.amount_untaxed_signed as income, withheld.held_back')
            ->selectRaw('coalesce(business.name, contact.name, document.partner_name) as customer')
            ->selectRaw(DocumentsOfSuppliers::COUNTRY.' as country')
            ->orderBy('country')->orderBy('document.invoice_date')->orderBy('document.id')
            ->get();
    }

    public function unsorted(array $companies, string $home, string $from, string $to): int
    {
        return $this->fromElsewhere($companies, $home, $from, $to, null)
            ->whereExists(static fn (Builder $lines): Builder => self::lines($lines)
                ->whereColumn('f.invoice_id', 'document.id')
                ->whereNull('declared.category')
                ->where('f.tax_amount_company', '<', 0))
            ->count();
    }

    /**
     * @param  list<int>  $companies
     * @param  list<int>|null  $only
     */
    private function fromElsewhere(array $companies, string $home, string $from, string $to, ?array $only): Builder
    {
        return DocumentsOfSuppliers::documents(Invoice::CUSTOMER_TYPES, $companies, $from, $to, $only)
            ->whereRaw(DocumentsOfSuppliers::COUNTRY.' <> ?', [$home]);
    }

    /** The tax lines Odoo still holds, each with what its owner says the tax is. */
    private static function lines(?Builder $into = null): Builder
    {
        return ($into ?? DB::query())
            ->from('invoice_taxes as f')
            ->leftJoin('tax_category_assignments as declared', 'declared.tax_id', '=', 'f.tax_id')
            ->whereNull('f.removed_at');
    }
}
