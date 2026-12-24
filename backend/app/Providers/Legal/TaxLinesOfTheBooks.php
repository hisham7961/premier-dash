<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\TaxBase;
use App\Domain\Legal\Tax\PostedTax;
use App\Domain\Legal\Tax\PostedTaxLines;
use App\Domain\Money\CurrencyPrecision;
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

    /**
     * How far a posted tax may be from a rate and still be that rate rounded, as a share of what it was
     * charged on: five hundredths of a percentage point. Each line of a document is rounded by itself, so a
     * long one drifts, and no two rates of one law lie that close.
     */
    private const ROUNDED = '0.0005';

    public function __construct(private RecordSets $books) {}

    /**
     * What a customer held back is a tax on this business's own profit, paid for it by somebody else. It
     * stands on the same document with the opposite sign and is no part of the tax charged on the sale.
     */
    public function charged(bool $onSales, array $companies, string $from, string $to, bool $naming = false, ?array $documents = null, array $without = []): Collection
    {
        $read = fn (array $books): Collection => $this->lines($onSales, $books, $from, $to, $documents)
            ->when($without !== [], static fn (Builder $others): Builder => $others->whereIntegerNotInRaw('f.invoice_id', $without))
            ->when($onSales, static fn (Builder $sold): Builder => $sold->whereNotExists(static fn (Builder $declared): Builder => $declared
                ->from('tax_category_assignments as declared')
                ->whereColumn('declared.tax_id', 'f.tax_id')
                ->where('declared.category', PostedTax::WITHHELD)))
            ->selectRaw(self::CODE.' as code, f.invoice_date as date, f.company_id, '.self::added($onSales ? self::SOLD : self::BOUGHT, $naming))
            ->groupByRaw(self::CODE.', f.invoice_date, f.company_id')
            ->orderBy('f.invoice_date')
            ->get();

        return $naming || $documents !== null || $without !== []
            ? $read($companies)
            : BooksReadTogether::rows('tax charged on '.($onSales ? 'sales' : 'purchases'), $companies, $from, $to, $read);
    }

    /**
     * Under a reverse charge the supplier charges nothing and the buyer accounts for both sides, so Odoo
     * posts one line that may be recovered and one of the opposite sign that is owed. Added together they
     * are nought and both are lost, so the two are told apart by that sign: where the tax is declared a
     * reverse charge, and where one document carries it with both signs.
     */
    public function onPurchases(array $companies, string $from, string $to, bool $naming = false, ?array $documents = null): Collection
    {
        $read = fn (array $books): Collection => $this->apart($books, $from, $to, $documents)
            ->selectRaw('f.part, f.code, f.invoice_date as date, f.company_id, '.self::added(self::BOUGHT, $naming))
            ->groupBy('f.part', 'f.code', 'f.invoice_date', 'f.company_id')
            ->orderBy('f.invoice_date')
            ->get();

        return $naming || $documents !== null
            ? $read($companies)
            : BooksReadTogether::rows('tax on purchases by part', $companies, $from, $to, $read);
    }

    /**
     * A tax that is split between two accounts is posted as two lines that name the same base, so a base
     * that is the same on every line of one tax is counted once. Either reading of it may fit a rate.
     */
    public function chargedAtNoneOf(array $companies, string $from, string $to, array $rates): Collection
    {
        [$tax, $base] = array_map(RecordSets::sum(...), self::BOUGHT);
        $charged = $this->apart($companies, $from, $to, null)
            ->whereIn('f.part', [PostedTax::RECOVERABLE, PostedTax::NOT_RECOVERABLE, PostedTax::REVERSE_CHARGE, PostedTax::UNDECLARED])
            ->selectRaw("f.invoice_id, f.code, f.invoice_date as date, f.company_id, {$tax} as tax, {$base} as added")
            ->selectRaw("case when count(distinct abs(f.base_amount_company)) = 1 then {$base} / count(*) else {$base} end as base")
            ->groupByRaw('f.invoice_id, coalesce(f.tax_odoo_id, -f.id), f.code, f.invoice_date, f.company_id')
            ->havingRaw("{$tax} <> 0");

        [$unit, $units] = self::smallestUnit($companies);
        $fits = static fn (string $on): string => "abs(abs(one.tax) - abs({$on}) * asked.rate / 100) <= greatest({$unit}, abs({$on}) * ".self::ROUNDED.')';

        return DB::query()->fromSub($charged, 'one')
            ->select(['one.invoice_id', 'one.code', 'one.date', 'one.company_id', 'one.tax', 'one.base'])
            ->whereRaw('not exists (select 1 from unnest(?::numeric[]) as asked(rate) where '.$fits('one.base').' or '.$fits('one.added').')', [
                '{'.implode(',', $rates).'}', ...$units, ...$units,
            ])
            ->orderBy('one.date')->orderBy('one.invoice_id')
            ->get();
    }

    /**
     * The tax lines of suppliers' documents, each with what it is, under the alias the registered figures
     * are written against.
     *
     * @param  list<int>  $companies
     * @param  list<int>|null  $documents
     */
    private function apart(array $companies, string $from, string $to, ?array $documents): Builder
    {
        $oneTax = '(partition by f.invoice_id, coalesce(f.tax_odoo_id, -f.id))';

        $lines = $this->lines(false, $companies, $from, $to, $documents)
            ->leftJoin('tax_category_assignments as declared', 'declared.tax_id', '=', 'f.tax_id')
            ->selectRaw('f.id, f.invoice_id, f.tax_odoo_id, f.company_id, f.invoice_date, f.move_type, f.sign, f.tax_amount_company')
            // The registered sum takes the base of a tax from one of its parts. Both sides are asked for
            // here, so each has it once already and no line says any more which part it was.
            ->selectRaw(TaxBase::onceOnItsSide().' as base_amount_company, null::bigint as tax_part_odoo_id')
            ->selectRaw(self::CODE.' as code, declared.category, f.tax_amount_company < 0 as is_the_opposite_sign')
            ->selectRaw("bool_or(f.tax_amount_company < 0) over {$oneTax} and bool_or(f.tax_amount_company > 0) over {$oneTax} as has_both_signs");

        return DB::query()->fromSub(DB::query()->fromSub($lines, 'f')->select('f.*')->selectRaw(
            'case when f.category = ? then ? when f.category = ? or f.has_both_signs then case when f.is_the_opposite_sign then ? else ? end when f.category in (?, ?) then f.category when f.is_the_opposite_sign then ? else ? end as part',
            [
                PostedTax::WITHHELD, PostedTax::WITHHELD, PostedTax::REVERSE_CHARGE, PostedTax::REVERSE_CHARGE_DUE, PostedTax::REVERSE_CHARGE,
                PostedTax::RECOVERABLE, PostedTax::NOT_RECOVERABLE, PostedTax::UNDECLARED_TAKEN_OFF, PostedTax::UNDECLARED,
            ],
        ), 'f');
    }

    /**
     * The smallest amount each currency of these books is kept in, as SQL over `one.code`.
     *
     * @param  list<int>  $companies
     * @return array{0: string, 1: list<string>}
     */
    private static function smallestUnit(array $companies): array
    {
        $sql = 'case one.code';
        $bound = [];

        foreach (DB::table('companies')->whereIn('id', $companies)->whereNotNull('currency_code')->distinct()->pluck('currency_code') as $code) {
            $decimals = CurrencyPrecision::for((string) $code);
            $sql .= ' when ? then ?::numeric';
            $bound = [...$bound, strtoupper((string) $code), $decimals === 0 ? '1' : '0.'.str_repeat('0', $decimals - 1).'1'];
        }

        return $bound === [] ? ['0.01', []] : [$sql.' else 0.01 end', $bound];
    }

    public function missing(bool $onSales, array $companies, string $from, string $to, ?array $documents = null, array $without = []): int
    {
        $read = static fn (array $books): Collection => DB::table('invoices as document')
            ->whereIn('document.company_id', $books)
            ->when($documents !== null, static fn (Builder $those): Builder => $those->whereIntegerInRaw('document.id', $documents))
            ->when($without !== [], static fn (Builder $others): Builder => $others->whereIntegerNotInRaw('document.id', $without))
            ->whereNull('document.removed_at')
            ->where('document.state', 'posted')
            ->whereIn('document.move_type', self::types($onSales))
            ->whereBetween('document.invoice_date', [$from, $to])
            ->where('document.amount_tax', '!=', 0)
            ->whereNotExists(static fn (Builder $lines) => $lines
                ->from('invoice_taxes as line')
                ->whereColumn('line.invoice_id', 'document.id')
                ->whereNull('line.removed_at'))
            ->groupBy('document.company_id')
            ->selectRaw('document.company_id, count(*) as documents')
            ->get();

        return (int) ($documents !== null || $without !== []
            ? $read($companies)
            : BooksReadTogether::rows('no tax lines on '.($onSales ? 'sales' : 'purchases'), $companies, $from, $to, $read))->sum('documents');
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
