<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Legal\Tax\PostedTax;
use App\Domain\Legal\Tax\SupplierDocuments;
use App\Models\Invoice;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Suppliers' documents out of the mirror. The engine's own record set of documents holds customers' alone.
 */
final readonly class DocumentsOfSuppliers implements SupplierDocuments
{
    /** What a tax line on a supplier's document comes to, with the sign it was posted with. */
    public const HELD_BACK = 'tax_paid';

    /** The country of the business, or of the contact where the business records none. */
    public const COUNTRY = "upper(coalesce(nullif(trim(business.country_code), ''), nullif(trim(contact.country_code), ''), ''))";

    public function of(array $companies, string $from, string $to, ?string $leavingOut = null, ?array $documents = null): Collection
    {
        // Odoo signs a bill negative and a credit note positive in the currency of the books, so what was
        // payable is that column turned round. What was held back is a tax line of the opposite sign.
        return self::documents(Invoice::SUPPLIER_TYPES, $companies, $from, $to, $documents)
            ->selectRaw('document.id, document.name, document.move_type, document.invoice_date, document.payment_state, document.company_id, document.amount_tax')
            ->selectRaw('document.company_currency_code as code, -document.amount_untaxed_signed as amount')
            ->selectRaw('coalesce(business.id, contact.id) as supplier_id, coalesce(business.name, contact.name, document.partner_name) as supplier')
            ->selectRaw(self::COUNTRY.' as country')
            ->selectRaw('(select count(*) from invoice_taxes as f where f.invoice_id = document.id and f.removed_at is null) as tax_lines')
            ->selectRaw(
                '(select -('.RecordSets::sum(self::HELD_BACK).') from invoice_taxes as f join tax_category_assignments as declared on declared.tax_id = f.tax_id '
                .'where f.invoice_id = document.id and f.removed_at is null and declared.category = ?) as held_back',
                [PostedTax::WITHHELD],
            )
            ->when($leavingOut !== null, static fn (Builder $those): Builder => $those->whereRaw(self::COUNTRY.' <> ?', [$leavingOut]))
            ->orderBy('document.invoice_date')->orderBy('document.id')
            ->get();
    }

    public function howManyFrom(string $country, array $companies, string $from, string $to, ?array $documents = null): int
    {
        return self::documents(Invoice::SUPPLIER_TYPES, $companies, $from, $to, $documents)->whereRaw(self::COUNTRY.' = ?', [$country])->count();
    }

    /**
     * Posted documents of one side as `document`, each with its `contact` and the `business` that belongs to.
     *
     * @param  list<string>  $types
     * @param  list<int>  $companies
     * @param  list<int>|null  $only
     */
    public static function documents(array $types, array $companies, string $from, string $to, ?array $only): Builder
    {
        return DB::table('invoices as document')
            ->leftJoin('partners as contact', static fn (JoinClause $join) => $join
                ->on('contact.odoo_id', '=', 'document.partner_odoo_id')->on('contact.odoo_connection_id', '=', 'document.odoo_connection_id'))
            ->leftJoin('partners as business', static fn (JoinClause $join) => $join
                ->on('business.odoo_id', '=', DB::raw('coalesce(document.commercial_partner_odoo_id, contact.commercial_partner_odoo_id, document.partner_odoo_id)'))
                ->on('business.odoo_connection_id', '=', 'document.odoo_connection_id'))
            ->whereIn('document.company_id', $companies)
            ->whereNull('document.removed_at')
            ->whereIn('document.move_type', $types)
            ->where('document.state', 'posted')
            ->whereNotNull('document.invoice_date')
            ->whereBetween('document.invoice_date', [$from, $to])
            ->when($only !== null, static fn (Builder $those): Builder => $those->whereIntegerInRaw('document.id', $only));
    }
}
