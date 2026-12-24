<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Intelligence\CustomerKind;
use App\Domain\Intelligence\FactSource;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Tax\SaleAttribute;
use App\Domain\Legal\Tax\SoldTo;
use App\Domain\Legal\Tax\TradeLines;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\LegalEntity;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What was sold and bought, line by line, as the registered figures of revenue add it up.
 *
 * Whatever is looked up beside a line is matched on Odoo's own number and on the account it is a number of,
 * because every database Odoo keeps is numbered from one and a set of companies does not name an account.
 */
final readonly class LinesOfTrade implements TradeLines
{
    private const BASE = 'invoiced_revenue';

    private const WITH_TAX = 'invoiced_revenue_incl_tax';

    /** Under the names they are registered by, for a working that is to say what it started from. */
    public const FIGURES = [self::BASE, self::WITH_TAX];

    /** How many lines there are, and of how many of them Odoo has not said here what kind of line they are. */
    private const COUNTED = 'count(*) as lines, count(*) filter (where f.display_type is null) as kind_not_said';

    public function __construct(private RecordSets $books) {}

    public function of(bool $sales, array $companies, string $from, string $to): Collection
    {
        return self::added($sales ? $this->sales($companies, $from, $to) : self::purchases($companies, $from, $to));
    }

    public function by(array $attributes, array $companies, string $from, string $to, ?SoldTo $only = null, bool $naming = false): Collection
    {
        $read = fn (array $books): Collection => $this->setApart($attributes, $books, $from, $to, $only, $naming);

        return $only !== null || $naming
            ? $read($companies)
            : BooksReadTogether::rows('sales by '.implode(',', $attributes), $companies, $from, $to, $read);
    }

    /**
     * @param  list<string>  $attributes
     * @param  list<int>  $companies
     */
    private function setApart(array $attributes, array $companies, string $from, string $to, ?SoldTo $only, bool $naming): Collection
    {
        $sales = $this->sales($companies, $from, $to)
            ->leftJoin('partners as customer', self::customer(...))
            ->leftJoin('fiscal_positions as fiscal', static fn (JoinClause $join) => $join
                ->on('fiscal.odoo_id', '=', 'h.fiscal_position_odoo_id')->on('fiscal.odoo_connection_id', '=', 'h.odoo_connection_id'))
            ->leftJoin('products as product', self::product(...))
            ->leftJoin('product_categories as category', self::category(...))
            ->leftJoin('companies as seller', 'seller.id', '=', 'f.company_id');

        if (in_array(SaleAttribute::CUSTOMER_IS_A_BUSINESS, $attributes, true)) {
            $sales->leftJoin('partners as business', self::business(...));
        }

        if ($only?->documents !== null) {
            $sales->whereIntegerInRaw('h.id', $only->documents);
        } elseif ($only?->without !== null) {
            $sales->whereIntegerNotInRaw('h.id', $only->without);
        } elseif ($only !== null) {
            $sales->whereRaw('upper(customer.country_code) = ?', [$only->country]);
        }

        if ($only?->part !== null) {
            $sales->whereIn(DB::raw(SoldTo::sql(self::partOf($only))), $only->names);
        }

        foreach ($attributes as $at => $attribute) {
            if ($attribute === SaleAttribute::SUPPLY_COUNTRY && $only?->documents !== null && $only->country !== '') {
                // Placed there already, so where the seller sits does not decide it a second time.
                $sales->selectRaw('?::varchar as a'.$at, [$only->country]);

                continue;
            }

            $sales->selectRaw(self::answerTo($attribute).' as a'.$at)->groupByRaw(self::answerTo($attribute));
        }

        return self::added($sales
            ->selectRaw(RecordSets::sum(self::WITH_TAX).' as with_tax, '.self::COUNTED)
            ->selectRaw('count(*) filter (where f.price_total = 0 and f.price_subtotal <> 0) as without_a_total')
            ->when($naming, static fn (Builder $lines): Builder => $lines->selectRaw('json_agg(f.id order by f.id) as ids')));
    }

    public function outside(SoldTo $places, array $companies, string $from, string $to): Collection
    {
        $named = 'coalesce(trim('.self::partOf($places)."), '')";

        return self::added($this->sales($companies, $from, $to)
            ->leftJoin('partners as customer', self::customer(...))
            ->when(
                $places->documents !== null,
                static fn (Builder $those): Builder => $those->whereIntegerInRaw('h.id', (array) $places->documents),
                static fn (Builder $there): Builder => $there->whereRaw('upper(customer.country_code) = ?', [$places->country]),
            )
            ->where(static fn (Builder $address) => $address
                ->whereRaw($named." = ''")->orWhereNotIn(DB::raw(SoldTo::sql($named)), $places->names))
            ->selectRaw($named.' as named')->groupByRaw($named)->orderBy('named'));
    }

    public function abroad(string $country, array $companies, string $from, string $to): Collection
    {
        $hasACountry = "coalesce(trim(customer.country_code), '') <> ''";

        return self::added($this->sales($companies, $from, $to)
            ->leftJoin('partners as customer', self::customer(...))
            ->whereRaw("(not ({$hasACountry}) or upper(customer.country_code) <> ?)", [$country])
            ->selectRaw($hasACountry.' as has_a_country')->groupByRaw($hasACountry));
    }

    public function online(LegalEntity $entity, array $companies, string $from, string $to): Collection
    {
        $kind = 'coalesce(said.supply_kind, class.kind)';

        return $this->sales($companies, $from, $to)
            ->leftJoin('partners as customer', self::customer(...))
            ->leftJoin('products as product', self::product(...))
            ->leftJoin('cross_border_facts as said', self::said($entity))
            ->leftJoin('supply_classifications as class', self::classified($entity))
            ->leftJoin('cross_border_determinations as answer', static fn (JoinClause $join) => $join
                ->on('answer.subject_id', '=', 'h.id')->where('answer.legal_entity_id', $entity->id)
                ->where('answer.subject_type', CrossBorderVocabulary::ABOUT_AN_INVOICE)
                ->where('answer.question', CrossBorderVocabulary::PLACE_OF_SUPPLY)
                ->whereNull('answer.superseded_by_id'))
            ->where(static fn (Builder $sold) => $sold
                ->whereRaw($kind.' = ?', [CrossBorderVocabulary::ELECTRONICALLY_SUPPLIED])
                ->orWhereRaw($kind." is null and coalesce(product.product_type, 'service') <> 'consu'"))
            ->groupByRaw("h.id, f.company_id, f.invoice_date, f.currency_code, {$kind}, said.customer_country, customer.country_code, answer.status, answer.jurisdiction_id, answer.id")
            ->orderBy('f.invoice_date')->orderBy('h.id')
            ->selectRaw("h.id as document, f.company_id, f.invoice_date as date, f.currency_code as code, {$kind} as kind,
                upper(coalesce(said.customer_country, customer.country_code, '')) as country, answer.status, answer.jurisdiction_id, answer.id as answer_id")
            ->selectRaw(RecordSets::sum(self::BASE).' as base, '.self::COUNTED)
            ->get();
    }

    /** @param  list<int>  $companies */
    private function sales(array $companies, string $from, string $to): Builder
    {
        return $this->books->rows(FactSource::INVOICE_LINES, $companies, $from, $to);
    }

    /**
     * What suppliers invoiced, on the terms the engine sets for a sale: it keeps no record set of its own for it.
     *
     * @param  list<int>  $companies
     */
    public static function purchases(array $companies, string $from, string $to): Builder
    {
        return InvoiceItem::commercialLineCondition(
            DB::table('invoice_items as f')->join('invoices as h', 'h.id', '=', 'f.invoice_id'), 'f.display_type',
        )
            ->whereIn('f.company_id', $companies)
            ->whereNull('f.removed_at')->whereNull('h.removed_at')
            ->where('h.state', 'posted')
            ->whereIn('h.move_type', Invoice::SUPPLIER_TYPES)
            ->whereBetween('f.invoice_date', [$from, $to]);
    }

    /** One row for each currency, day and set of books, whatever else the lines were already set apart by. */
    private static function added(Builder $lines): Collection
    {
        return $lines
            ->selectRaw('f.currency_code as code, f.invoice_date as date, f.company_id, '.RecordSets::sum(self::BASE).' as base')
            ->groupBy('f.currency_code', 'f.invoice_date', 'f.company_id')
            ->orderBy('f.invoice_date')->orderBy('f.currency_code')->orderBy('f.company_id')
            ->get();
    }

    /** What answers one thing a rule may ask of a sale, as SQL. */
    private static function answerTo(string $attribute): string
    {
        return match ($attribute) {
            SaleAttribute::PRODUCT_CATEGORY => 'category.complete_name',
            SaleAttribute::PRODUCT_KIND => 'product.product_type',
            SaleAttribute::PRODUCT_REFERENCE => 'product.default_code',
            SaleAttribute::CUSTOMER_COUNTRY => 'customer.country_code',
            SaleAttribute::SUPPLY_COUNTRY => 'seller.country_code',
            SaleAttribute::CUSTOMER_IS_A_BUSINESS => 'case ('.CustomerKind::sql('business').") when '".CustomerKind::BUSINESS."' then true when '".CustomerKind::INDIVIDUAL."' then false end",
            SaleAttribute::CUSTOMER_HAS_A_TAX_NUMBER => "case when coalesce(customer.vat, '') = '' then false else true end",
            SaleAttribute::FISCAL_POSITION => 'fiscal.name',
        };
    }

    private static function customer(JoinClause $join): void
    {
        $join->on('customer.odoo_id', '=', 'h.partner_odoo_id')->on('customer.odoo_connection_id', '=', 'h.odoo_connection_id');
    }

    /** Whoever the contact on a document stands for: the business itself, and not one of its people or addresses. */
    private static function business(JoinClause $join): void
    {
        $join->whereRaw('business.odoo_id = coalesce(h.commercial_partner_odoo_id, h.partner_odoo_id)')
            ->on('business.odoo_connection_id', '=', 'h.odoo_connection_id');
    }

    /** What lines are worth, as SQL over `f`: before tax, with a credit note taking away what it credits. */
    public static function value(): string
    {
        return RecordSets::sum(self::BASE);
    }

    public static function product(JoinClause $join): void
    {
        $join->on('product.odoo_id', '=', 'f.product_odoo_id')->on('product.odoo_connection_id', '=', 'f.odoo_connection_id');
    }

    /** The category a joined product is filed under. */
    public static function category(JoinClause $join): void
    {
        $join->on('category.odoo_id', '=', 'product.category_odoo_id')->on('category.odoo_connection_id', '=', 'product.odoo_connection_id');
    }

    /**
     * What somebody recorded for this entity of the document a line stands on, as `said`.
     *
     * @return Closure(JoinClause): mixed
     */
    public static function said(LegalEntity $entity): Closure
    {
        return static fn (JoinClause $join) => $join
            ->on('said.invoice_id', '=', 'h.id')->where('said.legal_entity_id', $entity->id)
            ->whereNull('said.superseded_by_id')->where('said.provenance', '<>', LegalFactKey::AI_PROPOSED);
    }

    /**
     * What somebody said a joined product is when it is supplied, as it stood on the day of the document, as `class`.
     *
     * @return Closure(JoinClause): mixed
     */
    public static function classified(LegalEntity $entity): Closure
    {
        return static fn (JoinClause $join) => $join
            ->on('class.product_id', '=', 'product.id')->where('class.legal_entity_id', $entity->id)
            ->whereNull('class.superseded_by_id')->where('class.provenance', '<>', LegalFactKey::AI_PROPOSED)
            ->on('class.effective_from', '<=', 'h.invoice_date')
            ->where(static fn ($until) => $until->whereNull('class.effective_to')->orWhereColumn('class.effective_to', '>=', 'h.invoice_date'));
    }

    private static function partOf(SoldTo $place): string
    {
        return match ($place->part) {
            SoldTo::STATE => 'customer.state_name',
            SoldTo::CITY => 'customer.city',
        };
    }
}
