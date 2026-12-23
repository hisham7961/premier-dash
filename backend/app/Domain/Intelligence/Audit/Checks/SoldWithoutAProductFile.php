<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit\Checks;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\CompanyBooks;
use App\Domain\Intelligence\Audit\CompanyCheck;
use App\Domain\Intelligence\Audit\Fact;
use App\Domain\Intelligence\Audit\Link;
use App\Domain\Intelligence\Audit\ProductOnFile;
use App\Domain\Intelligence\Audit\ProductPapers;
use App\Domain\Intelligence\Audit\RestsOnLegalRecords;
use App\Domain\Intelligence\Audit\Suspects;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Quality\Finding;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Goods invoiced to a country for which the company keeps no file of them, or none that held on the day.
 *
 * Two recorded things are laid side by side: the country on the customer's card and the days on which a
 * file of the product let it be marketed there. Only products the company keeps some file of are looked at,
 * because for the rest nobody has begun to record where they may be sold. Whether a country asks for a
 * registration at all is a matter of its rules and is not answered here.
 */
final class SoldWithoutAProductFile extends CompanyCheck implements RestsOnLegalRecords
{
    public function __construct(private readonly ProductPapers $papers) {}

    public function key(): string
    {
        return 'sold_without_a_product_file';
    }

    public function title(): array
    {
        return self::said('Products sold where no file of them is in force', 'منتجات بيعت حيث لا ملف سارياً لها');
    }

    public function method(): array
    {
        return self::said(
            'The posted customer invoices of the period are placed by the country on the customer\'s card, for each product the company keeps a file of. A country is listed where the company has no file of that product, or where none of its files let it be marketed there on the day of the invoice. What was credited is taken off again, and services are left out. Registrations count for the days written on them. Whether one was suspended or withdrawn, and whether a country was found to ask for none, is read as it stands now. Whether a registration was due is not decided here.',
            'توضع فواتير العملاء المُرحَّلة في الفترة بحسب الدولة المسجَّلة في بطاقة العميل، لكل منتج تحتفظ الشركة بملف له. وتُدرَج الدولة حيث لا ملف للمنتج فيها لدى الشركة، أو حيث لم يكن أي من ملفاته يجيز تسويقه فيها يوم الفاتورة. ويُطرح ما أُعيد بإشعار دائن، ولا تُحتسب الخدمات. وتسري التسجيلات في الأيام المكتوبة عليها. أما تعليقها أو سحبها، وكون الدولة لا تطلب تسجيلاً، فيُقرأ كما هو الآن. ولا يُقرَّر هنا هل كان التسجيل واجباً.',
        );
    }

    public function severity(): string
    {
        return Insight::NOTABLE;
    }

    public function confidence(): string
    {
        return Finding::WARNING;
    }

    public function remediation(): array
    {
        return self::said(
            'Open the product and look at its file for that country. If a registration exists, record it with its days. If the country asks for none, record who established that and where it is written. If the customer is somewhere else, correct the country on their card in Odoo. Otherwise ask whoever looks after registrations before more is sold there.',
            'افتح المنتج وانظر في ملفه لتلك الدولة. فإن كان له تسجيل فسجّله بأيامه. وإن كانت الدولة لا تطلب تسجيلاً فسجّل من تحقق من ذلك وأين كُتب. وإن كان العميل في مكان آخر فصحّح الدولة في بطاقته في أودو. وإلا فاسأل المسؤول عن التسجيلات قبل بيع المزيد هناك.',
        );
    }

    public function permission(): ?string
    {
        return Permissions::FINANCE_VIEW;
    }

    protected function examineBooks(CompanyBooks $books): CheckResult
    {
        if (! $books->hasRead('invoices', 'invoice_items', 'products', 'partners')) {
            return self::unread(
                'Invoices, their lines, products and customers are all needed here, and one of them has never been synchronised.',
                'يحتاج هذا الفحص إلى الفواتير وسطورها والمنتجات والعملاء معاً، ولم يُزامَن أحدها قط.',
            );
        }

        $onFile = $this->papers->of($books->companyId);

        if ($onFile === null) {
            return CheckResult::notChecked(self::said(
                'Products & markets is not turned on for this company, so its sales are not held against any files.',
                'قسم «المنتجات والأسواق» غير مفعَّل لهذه الشركة، فلا تُقارَن مبيعاتها بأي ملفات.',
            ), CheckResult::SOURCE_NOT_HELD);
        }

        $products = [];

        foreach ($onFile as $product) {
            $products[$product->odooId] = $product;
        }

        if ($products === []) {
            return CheckResult::notChecked(self::said(
                'The company keeps no file of any product, so there is nothing to hold its sales against.',
                'لا تحتفظ الشركة بملف لأي منتج، فلا شيء تُقارَن به مبيعاتها.',
            ), CheckResult::NOT_CLASSIFIED);
        }

        $goods = self::goods($books);
        $examined = (clone $goods)->whereIn('l.product_odoo_id', array_keys($products))->distinct()->count('i.id');

        if ($examined === 0) {
            return self::nothing(
                'No product with a file was invoiced in this period.',
                'لم يُفوتَر في هذه الفترة منتج له ملف.',
            );
        }

        $lines = self::againstTheFiles((clone $goods)->whereIn('l.product_odoo_id', array_keys($products)), $products);
        $documents = static fn (Builder $which): int => $which->distinct()->count('s.document');
        $uncovered = (clone $lines)->whereNotNull('s.country')->whereNull('s.whole');
        $describe = self::describe($products);

        return (new Suspects($books))
            ->add('no_file_for_the_country', 'product', self::said(
                'The company keeps no file of this product for this country.',
                'لا تحتفظ الشركة بملف لهذا المنتج في هذه الدولة.',
            ), self::byProductAndCountry($books, (clone $uncovered)->whereNull('s.kept')), $describe, monthsAreListed: true)
            ->add('no_file_in_force_on_the_day', 'product', self::said(
                'On the days of these invoices no file of this product let it be marketed in this country.',
                'في أيام هذه الفواتير لم يكن أي من ملفات المنتج يجيز تسويقه في هذه الدولة.',
            ), self::byProductAndCountry($books, (clone $uncovered)->whereNotNull('s.kept')), $describe, monthsAreListed: true)
            ->result($examined, ['products_with_a_file' => count($products)], [
                self::unjudged(
                    $documents((clone $lines)->whereNull('s.country')),
                    'Invoices and credit notes whose customer has no country recorded.',
                    'فواتير وإشعارات دائنة لم تُسجَّل دولة عميلها.',
                ),
                self::unjudged(
                    $documents((clone $lines)->where('s.whole', false)),
                    'Invoices and credit notes to a country where the file in force is for a part of it, and the books do not say in which part the customer is.',
                    'فواتير وإشعارات دائنة إلى دولة لا يسري فيها إلا ملف لجزء منها، ولا تذكر الدفاتر في أي جزء يقع العميل.',
                ),
                self::unjudged(
                    (clone $goods)->whereNotIn('l.product_odoo_id', array_keys($products))->distinct()->count('l.product_odoo_id'),
                    'Products invoiced in this period of which the company keeps no file for any country.',
                    'منتجات فُوترت في هذه الفترة ولا تحتفظ الشركة بملف لها في أي دولة.',
                ),
            ]);
    }

    /**
     * The lines of goods on what was invoiced and credited, each with the customer's country.
     *
     * The same lines, and the same country, as the quantity sold by country is counted from.
     */
    private static function goods(CompanyBooks $books): Builder
    {
        $lines = $books->during($books->table('invoices', 'i'), 'i.invoice_date')
            ->where('i.state', 'posted')
            ->whereIn('i.move_type', Invoice::CUSTOMER_TYPES)
            ->join('invoice_items as l', static fn (JoinClause $join): JoinClause => $join
                ->on('l.invoice_id', '=', 'i.id')
                ->whereNull('l.removed_at'))
            ->leftJoin('partners as c', static fn (JoinClause $join): JoinClause => $join
                ->whereRaw('c.odoo_id = coalesce(i.commercial_partner_odoo_id, i.partner_odoo_id)')
                ->on('c.odoo_connection_id', '=', 'i.odoo_connection_id'))
            ->leftJoin('products as p', static fn (JoinClause $join): JoinClause => $join
                ->on('p.odoo_id', '=', 'l.product_odoo_id')
                ->on('p.odoo_connection_id', '=', 'l.odoo_connection_id'))
            ->whereNotNull('l.product_odoo_id')
            ->whereRaw("coalesce(p.product_type, '') <> 'service'")
            ->whereRaw(InvoiceItem::physicalQuantityPredicate('l'));

        return InvoiceItem::commercialLineCondition($lines, 'l.display_type');
    }

    /**
     * Each line with what was on file for its country: `kept` where there is a file at all, and `whole` where
     * one held on the day, for the country or for a part of it.
     *
     * @param  array<int, ProductOnFile>  $products
     */
    private static function againstTheFiles(Builder $goods, array $products): Builder
    {
        $kept = [];
        $held = [];

        foreach ($products as $product) {
            foreach ($product->countries as $country => $stretches) {
                $kept[] = $there = ['product' => $product->odooId, 'country' => (string) $country];

                foreach ($stretches as $stretch) {
                    $held[] = [...$there, ...$stretch];
                }
            }
        }

        $country = "upper(nullif(c.country_code, ''))";
        $listed = static fn (array $rows, string $columns): Builder => DB::query()->fromRaw(
            "jsonb_to_recordset(?::jsonb) as listed({$columns})", [json_encode($rows, JSON_THROW_ON_ERROR)],
        );

        $rows = $goods
            ->leftJoinSub($listed($kept, 'product bigint, country text'), 'k', static fn (JoinClause $join): JoinClause => $join
                ->on('k.product', '=', 'l.product_odoo_id')
                ->whereRaw("k.country = {$country}"))
            ->leftJoinSub($listed($held, 'product bigint, country text, since date, until date, whole boolean'), 'h', static fn (JoinClause $join): JoinClause => $join
                ->on('h.product', '=', 'l.product_odoo_id')
                ->whereRaw("h.country = {$country}")
                ->whereRaw("i.invoice_date between coalesce(h.since, '-infinity') and coalesce(h.until, 'infinity')"))
            ->selectRaw("i.id as document, i.move_type, i.invoice_date as day, l.product_odoo_id as product, l.uom_odoo_id as unit, l.quantity * l.sign as quantity, {$country} as country")
            ->selectRaw('k.product as kept, h.whole');

        return DB::query()->fromSub($rows, 's');
    }

    /** One row for each product and country, where more was sold than came back in some unit of measure. */
    private static function byProductAndCountry(CompanyBooks $books, Builder $lines): Builder
    {
        $counted = $lines->selectRaw('s.*, sum(s.quantity) over (partition by s.product, s.country, s.unit) as remains');
        $sold = "x.move_type <> 'out_refund'";

        return DB::query()->fromSub($counted, 'x')
            ->join('products as p', static fn (JoinClause $join): JoinClause => $join
                ->on('p.odoo_id', '=', 'x.product')
                ->where('p.odoo_connection_id', $books->connectionId))
            ->groupBy('p.id', 'p.odoo_id', 'p.name', 'x.country')
            ->havingRaw('max(x.remains) > 0')
            ->selectRaw('p.id as record_id, p.odoo_id, p.name as reference, null::numeric as amount, null::text as currency')
            ->selectRaw("x.country, count(distinct x.document) filter (where x.move_type = 'out_refund') as credit_notes")
            ->selectRaw("count(distinct x.document) filter (where {$sold}) as invoices, min(x.day) filter (where {$sold}) as first_on, max(x.day) filter (where {$sold}) as on_date")
            ->selectRaw("string_agg(distinct to_char(x.day, 'YYYY-MM'), ',') filter (where {$sold}) as months");
    }

    /** @param  array<int, ProductOnFile>  $products */
    private static function describe(array $products): \Closure
    {
        $called = static fn (string $code, string $locale): string => \Locale::getDisplayRegion('-'.$code, $locale) ?: $code;

        return static fn (object $row): array => [
            'values' => Fact::held([
                Fact::words('Country of the customers', 'دولة العملاء', $called($row->country, 'en'), $called($row->country, 'ar')),
                Fact::count('Invoices', 'الفواتير', $row->invoices),
                Fact::count('Credit notes', 'الإشعارات الدائنة', $row->credit_notes > 0 ? $row->credit_notes : null),
                Fact::date('First invoiced on', 'أول فوترة في', $row->first_on),
                Fact::date('Last invoiced on', 'آخر فوترة في', $row->on_date),
                Fact::date('A file was in force until', 'كان ملف سارياً حتى', $products[(int) $row->odoo_id]->heldUntil($row->country, substr((string) $row->on_date, 0, 10))),
            ]),
            // The same one while it lasts, whichever of the two it is: a file opened since and still
            // without a registration changes what is said of it and not what it is about.
            'identity' => implode('|', ['product', $row->odoo_id, $row->country]),
            'link' => Link::product($row->record_id),
        ];
    }
}
