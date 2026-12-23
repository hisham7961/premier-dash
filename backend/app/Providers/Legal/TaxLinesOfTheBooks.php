<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Intelligence\FactSource;
use App\Domain\Legal\Tax\PostedTax;
use App\Domain\Legal\Tax\PostedTaxLines;
use App\Models\Invoice;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The tax Odoo posted, as the registered figures of each side add it up: posted lines of documents Odoo
 * still holds, with a credit note taking away what it credited.
 */
final readonly class TaxLinesOfTheBooks implements PostedTaxLines
{
    /** The tax, and what it was charged on. */
    private const SOLD = ['tax_collected', 'taxable_base_collected'];

    private const BOUGHT = ['tax_paid', 'taxable_base_paid'];

    /** Under the names they are registered by, for a working that is to say what it started from. */
    public const FIGURES = [...self::SOLD, ...self::BOUGHT];

    private const CODE = 'coalesce(f.company_currency_code, f.currency_code)';

    public function __construct(private RecordSets $books) {}

    /**
     * What a customer held back is a tax on this business's own profit, paid for it by somebody else. It
     * stands on the same document with the opposite sign and is no part of the tax charged on the sale.
     */
    public function charged(bool $onSales, array $companies, string $from, string $to, bool $naming = false, ?array $documents = null): Collection
    {
        return $this->lines($onSales, $companies, $from, $to, $documents)
            ->when($onSales, static fn (Builder $sold): Builder => $sold->whereNotExists(static fn (Builder $declared): Builder => $declared
                ->from('tax_category_assignments as declared')
                ->whereColumn('declared.tax_id', 'f.tax_id')
                ->where('declared.category', PostedTax::WITHHELD)))
            ->selectRaw(self::CODE.' as code, f.invoice_date as date, f.company_id, '.self::added($onSales ? self::SOLD : self::BOUGHT, $naming))
            ->groupByRaw(self::CODE.', f.invoice_date, f.company_id')
            ->orderBy('f.invoice_date')
            ->get();
    }

    /**
     * Under a reverse charge the supplier charges nothing and the buyer accounts for both sides, so Odoo
     * posts one line that may be recovered and one of the opposite sign that is owed. Added together they
     * are nought and both are lost, so the two are told apart by that sign: where the tax is declared a
     * reverse charge, and where one document carries it with both signs.
     */
    public function onPurchases(array $companies, string $from, string $to, bool $naming = false, ?array $documents = null): Collection
    {
        $oneTax = '(partition by f.invoice_id, coalesce(f.tax_odoo_id, -f.id))';

        $lines = $this->lines(false, $companies, $from, $to, $documents)
            ->leftJoin('tax_category_assignments as declared', 'declared.tax_id', '=', 'f.tax_id')
            ->selectRaw('f.id, f.company_id, f.invoice_date, f.move_type, f.sign, f.tax_amount_company, f.base_amount_company')
            ->selectRaw(self::CODE.' as code, declared.category, f.tax_amount_company < 0 as is_the_opposite_sign')
            ->selectRaw("bool_or(f.tax_amount_company < 0) over {$oneTax} and bool_or(f.tax_amount_company > 0) over {$oneTax} as has_both_signs");

        // Under the alias the registered figures are written against.
        return DB::query()->fromSub($lines, 'f')
            ->selectRaw(
                'case when f.category = ? then ? when f.category = ? or f.has_both_signs then case when f.is_the_opposite_sign then ? else ? end when f.category in (?, ?) then f.category when f.is_the_opposite_sign then ? else ? end as part',
                [
                    PostedTax::WITHHELD, PostedTax::WITHHELD, PostedTax::REVERSE_CHARGE, PostedTax::REVERSE_CHARGE_DUE, PostedTax::REVERSE_CHARGE,
                    PostedTax::RECOVERABLE, PostedTax::NOT_RECOVERABLE, PostedTax::UNDECLARED_TAKEN_OFF, PostedTax::UNDECLARED,
                ],
            )
            ->selectRaw('f.code, f.invoice_date as date, f.company_id, '.self::added(self::BOUGHT, $naming))
            ->groupBy('part', 'f.code', 'f.invoice_date', 'f.company_id')
            ->orderBy('f.invoice_date')
            ->get();
    }

    public function missing(bool $onSales, array $companies, string $from, string $to, ?array $documents = null): int
    {
        return DB::table('invoices as document')
            ->whereIn('document.company_id', $companies)
            ->when($documents !== null, static fn (Builder $those): Builder => $those->whereIntegerInRaw('document.id', $documents))
            ->whereNull('document.removed_at')
            ->where('document.state', 'posted')
            ->whereIn('document.move_type', self::types($onSales))
            ->whereBetween('document.invoice_date', [$from, $to])
            ->where('document.amount_tax', '!=', 0)
            ->whereNotExists(static fn (Builder $lines) => $lines
                ->from('invoice_taxes as line')
                ->whereColumn('line.invoice_id', 'document.id')
                ->whereNull('line.removed_at'))
            ->count();
    }

    /**
     * @param  list<int>  $companies
     * @param  list<int>|null  $documents
     */
    private function lines(bool $onSales, array $companies, string $from, string $to, ?array $documents): Builder
    {
        return $this->books->rows(FactSource::TAX_LINES, $companies, $from, $to)
            ->whereIn('f.move_type', self::types($onSales))
            ->when($documents !== null, static fn (Builder $those): Builder => $those->whereIntegerInRaw('f.invoice_id', $documents));
    }

    /** @return list<string> */
    private static function types(bool $ofSales): array
    {
        return $ofSales ? Invoice::CUSTOMER_TYPES : Invoice::SUPPLIER_TYPES;
    }

    /** @param  array{0: string, 1: string}  $figures */
    private static function added(array $figures, bool $naming): string
    {
        return RecordSets::sum($figures[0]).' as tax, '.RecordSets::sum($figures[1]).' as base, count(*) as lines'
            .($naming ? ', json_agg(f.id order by f.id) as ids' : '');
    }
}
