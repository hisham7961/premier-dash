<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Detectors;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\Insights\AnswersNobody;
use App\Domain\Intelligence\Insights\HasLimits;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Reading;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Support\Figures;
use App\Models\PurchaseOrder;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * What the business is paying per unit, against what it paid last period.
 *
 * §39 names supplier price increases, and the hard part is not the arithmetic - it is being sure
 * the two numbers are prices of the same thing.
 *
 * **Per supplier and per product, never per supplier alone.** A supplier's average price across
 * everything it sells is a mix, not a price: buy more of its dear line this period and the average
 * rises without a single price changing. Grouped by supplier alone and measured, the fixture in
 * `SupplierPriceInsightTest` - a supplier whose two products did not move a fils, bought in opposite
 * proportions in the two periods - produces an *urgent* card reading "the price paid is up 86.4%
 * ... 380.100 KWD more than the old price would have cost". The pair is the unit of comparison.
 *
 * **A product bought in two units of measure is not compared at all.** The mirror records
 * `uom_odoo_id` on the purchase line but holds no conversion between units, so a product bought as
 * 100 singles at 1.000 and then as 10 boxes at 12.000 reads as a 1,100% rise when the real move is
 * 20%. `units_do_not_convert` has been a declared reason since V2 for exactly this. Rather than
 * state it as a caveat under a wrong figure, the pair is dropped: the detector would rather say
 * nothing about that product than say something untrue about it.
 *
 * **The price paid moved; the supplier did not necessarily raise it.** A lost volume discount, a
 * different pack size, freight folded into the unit price - the purchase line records none of
 * these, so the title says the price *paid* is up and the limitations say what is not known. §39
 * allows interpreting verified signals and forbids inventing causes, and the difference between
 * "paid more" and "was charged more" is exactly that line.
 *
 * **Ranked by what the rise costs, not by how big it looks.** A 40% rise on something bought twice
 * a year is a smaller problem than 11% on the main line, and an owner reading five cards wants the
 * five that cost the most. The figure is this period's own quantity at last period's price, which
 * is arithmetic on two measured numbers and is labelled as such.
 */
final class SupplierPriceIncrease implements AnswersNobody
{
    use HasLimits;

    private const USUAL = [
        // Below this, a unit price has not meaningfully moved.
        'percent' => '10',
        // At or above this, the rise is urgent rather than worth knowing.
        'urgent' => '25',
    ];

    private const SCALES = ['percent', 'urgent'];

    /** Supplier-and-product pairs read per period, biggest spend first. */
    private const CANDIDATES = 50;

    /** Cards an owner is shown at once. */
    private const MAX_FINDINGS = 5;

    public function __construct(
        private readonly QueryEngine $engine,
        private readonly Reading $reading,
    ) {}

    public function key(): string
    {
        return 'supplier_price_increase';
    }

    public function alsoNeeds(Insight $found): array
    {
        return [Permissions::PURCHASES_VIEW];
    }

    public function permission(): ?string
    {
        return Permissions::PURCHASES_VIEW_SUPPLIER_PRICING;
    }

    public function detect(MetricContext $context, ?User $user): array|Unavailable
    {
        // The gate above opens the unit price; the spend and the quantity beside it sit behind
        // `purchases.view`, and the engine answers a metric a reader may not see by throwing a
        // 403 rather than by withholding it. The shipped roles never grant the one without the
        // other, but a per-user grant can, and that reader should be told a check exists and was
        // not run - not have the detector fail inside the engine and report a blank.
        if (! $context->can(Permissions::PURCHASES_VIEW)) {
            return Unavailable::notPermitted(
                'the purchasing figures this comparison is built from',
                'أرقام المشتريات التي تُبنى عليها هذه المقارنة',
            );
        }

        $now = $this->pairs($context, $user);

        if ($now === []) {
            return [];
        }

        $before = $this->pairs($context->withRange($context->range->previous()), $user);

        if ($before === []) {
            // Something was bought this period and nothing comparable the period before, which is
            // not the same as nothing having changed. A first purchase has no price history, and
            // an owner told "no price rises" about a period with no baseline has been told wrong.
            return Unavailable::tooLittleHistory(
                2,
                1,
                'periods with purchases to compare',
                'فترتين فيهما مشتريات للمقارنة',
            );
        }

        $mixed = $this->productsWhoseUnitChanged($now, $before, $context);
        $rises = [];

        foreach ($now as $pairKey => $current) {
            $earlier = $before[$pairKey] ?? null;

            if ($earlier === null || isset($mixed[$current['product_key']])) {
                continue;
            }

            $change = $this->reading->change($current['price'], $earlier['price']);

            if ($change === null || $change->isNegative() || $change->isLessThan(BigDecimal::of($this->at('percent')))) {
                continue;
            }

            $rises[] = [
                'pair' => $current,
                'before' => $earlier['price'],
                'change' => $change,
                // This period's quantity at last period's price, against what it actually cost.
                'extra' => $current['price']->minus($earlier['price'])->multipliedBy($current['quantity']),
            ];
        }

        if ($rises === []) {
            return [];
        }

        usort(
            $rises,
            static fn (array $a, array $b): int => $b['extra']->compareTo($a['extra']),
        );

        return array_map(
            fn (array $rise): Insight => $this->insight($rise, $context),
            array_slice($rises, 0, self::MAX_FINDINGS),
        );
    }

    /**
     * One finding: one supplier, one product, two prices.
     *
     * @param  array{pair: array{supplier_key: int|string, supplier: string, product_key: int|string, product: string, price: BigDecimal, quantity: BigDecimal}, before: BigDecimal, change: BigDecimal, extra: BigDecimal}  $rise
     */
    private function insight(array $rise, MetricContext $context): Insight
    {
        $pair = $rise['pair'];
        $currency = $context->reportingCurrency;
        $percent = $rise['change']->toScale(1, RoundingMode::HalfUp);
        $steep = $rise['change']->isGreaterThanOrEqualTo(BigDecimal::of($this->at('urgent')));

        $priceNow = Figures::money($pair['price'], $currency);
        $priceBefore = Figures::money($rise['before'], $currency);
        $extra = Figures::money($rise['extra'], $currency);
        // A name and a figure in one Arabic sentence each need their own isolation: a product code
        // ending in a digit and a price beginning with one otherwise run together on the card.
        $productAr = Figures::name($pair['product']);
        $supplierAr = Figures::name($pair['supplier']);

        return new Insight(
            kind: $this->key(),
            severity: $steep ? Insight::URGENT : Insight::NOTABLE,
            title: [
                // "The price paid … is up", not "the supplier raised": see the class note. What is
                // measured is the figure on the purchase line, and nothing on that line says who
                // moved it or why.
                'en' => 'The price paid for '.$pair['product'].' is up '.$percent.'%',
                'ar' => 'السعر المدفوع عن '.$productAr.' مرتفع '
                    .Figures::inline(Figures::percent($percent)),
            ],
            body: [
                'en' => $pair['supplier'].': '.$priceNow.' a unit against '.$priceBefore
                    .' in the period before. At this period\'s quantity that is '.$extra
                    .' more than the old price would have cost.',
                'ar' => $supplierAr.': '.Figures::inline($priceNow).' للوحدة مقابل '
                    .Figures::inline($priceBefore).' في الفترة السابقة. وبكمية هذه الفترة فذلك '
                    .Figures::inline($extra).' فوق ما كان سيكلّفه السعر القديم.',
            ],
            figures: [
                'supplier' => $pair['supplier'],
                'product' => $pair['product'],
                'price' => $priceNow,
                'previous_price' => $priceBefore,
                'change_percent' => Figures::percent($percent),
                // The quantity the extra cost was computed at, so the figure can be checked by
                // hand rather than taken on trust.
                'quantity' => (string) $pair['quantity']->toScale(3, RoundingMode::HalfUp),
                'extra_cost' => $extra,
            ],
            where: [
                'route' => '/purchase-orders',
                'query' => [
                    'supplier' => (string) $pair['supplier_key'],
                    'product' => (string) $pair['product_key'],
                ],
            ],
            method: [
                'en' => 'Purchasing cost divided by quantity ordered on confirmed purchase orders, '
                    .'for one supplier and one product at a time, over '
                    .$context->range->startDate().' to '.$context->range->endDate().' against the '
                    .'preceding period of the same length. Reported above '.$this->at('percent')
                    .'%, urgent at '.$this->at('urgent').'%. The '.self::CANDIDATES.' pairs with the '
                    .'largest spend in each period are compared, so a rise on something rarely '
                    .'bought may not appear. A product bought in more than one unit of measure '
                    .'across the two periods is left out rather than compared: the mirror records '
                    .'the unit but holds no conversion between units. Never averaged across a '
                    .'supplier\'s products, which would read a change of mix as a change of price.',
                'ar' => 'تكلفة المشتريات مقسومة على الكمية المطلوبة في أوامر الشراء المؤكّدة، '
                    .'لمورّد واحد ومنتج واحد في كل مرة، من '
                    .Figures::inline($context->range->startDate()).' إلى '
                    .Figures::inline($context->range->endDate()).' مقابل الفترة السابقة بالطول '
                    .'نفسه. وتُعرض فوق '.Figures::inline($this->at('percent').'%').' وتكون عاجلة عند '
                    .Figures::inline($this->at('urgent').'%').'. وتُقارَن أكبر '
                    .Figures::inline((string) self::CANDIDATES).' ثنائية إنفاقاً في كل فترة، فقد '
                    .'لا يظهر ارتفاع في صنف نادر الشراء. والمنتج الذي اشتُري بأكثر من وحدة قياس '
                    .'عبر الفترتين يُستبعد بدل أن يُقارَن: فالمرآة تسجّل الوحدة ولا تملك تحويلاً '
                    .'بينها. ولا يُؤخذ المتوسط عبر منتجات المورّد، إذ يقرأ ذلك تغيّر المزيج '
                    .'تغيّراً في السعر.',
            ],
            direction: Insight::UP,
            companyIds: $context->companyIds,
            // The money the rise costs at this period's quantity, which is what the cards are
            // ordered by. Absolute by construction: only rises reach here.
            weight: (float) $rise['extra']->__toString(),
            // Supplier and product together, so each pair is its own finding and filing one says
            // nothing about the next.
            subject: $pair['supplier_key'].':'.$pair['product_key'],
            named: [
                ['kind' => 'supplier', 'id' => $pair['supplier_key'], 'name' => $pair['supplier']],
                ['kind' => 'product', 'id' => $pair['product_key'], 'name' => $pair['product']],
            ],
            action: [
                'en' => 'Open the purchase orders behind both periods and compare the lines before '
                    .'raising it with the supplier: a different pack size or a discount that '
                    .'lapsed looks identical to a price increase here.',
                'ar' => 'افتح أوامر الشراء خلف الفترتين وقارن البنود قبل أن تثير الأمر مع المورّد: '
                    .'فاختلاف حجم العبوة أو انقضاء خصم يبدو هنا مطابقاً لزيادة السعر.',
            ],
            report: ['id' => 'purchase_orders'],
            limitations: [
                [
                    'en' => 'The price agreed on a confirmed purchase order, not the price invoiced: '
                        .'a credit note or a settlement discount afterwards is not in it.',
                    'ar' => 'السعر المتفق عليه في أمر شراء مؤكّد لا السعر المفوتر: إشعار دائن أو خصم '
                        .'سداد لاحق ليس فيه.',
                ],
                [
                    'en' => 'The purchase line does not record why a price moved, so a lapsed '
                        .'discount, a different pack size or freight in the unit price all read as '
                        .'an increase.',
                    'ar' => 'وبند الشراء لا يسجّل سبب تحرّك السعر، فالخصم المنقضي أو اختلاف العبوة أو '
                        .'إدراج الشحن في سعر الوحدة كلها تُقرأ زيادة.',
                ],
                [
                    'en' => 'A product bought in more than one unit of measure across the two '
                        .'periods is left out: the units do not convert.',
                    'ar' => 'والمنتج المشترى بأكثر من وحدة قياس عبر الفترتين يُستبعد: فالوحدات لا '
                        .'تتحوّل بينها.',
                ],
                [
                    'en' => 'Only the '.self::CANDIDATES.' pairs with the largest spend in each '
                        .'period are compared.',
                    'ar' => 'وتُقارَن فقط أكبر '.self::CANDIDATES.' ثنائية إنفاقاً في كل فترة.',
                ],
            ],
        );
    }

    /**
     * Unit price, spend and quantity per supplier-and-product pair, biggest spend first.
     *
     * Three metrics from one query because they are one row: the price is the registry's own
     * ratio, and the quantity beside it is the denominator that ratio was computed from, so the
     * extra-cost figure cannot disagree with the price it is derived from.
     *
     * @return array<string, array{supplier_key: int|string, supplier: string, product_key: int|string, product: string, price: BigDecimal, quantity: BigDecimal}>
     */
    private function pairs(MetricContext $context, ?User $user): array
    {
        $result = $this->engine->run(
            AnalyticsQuery::asked([
                'metrics' => ['average_purchase_price', 'purchase_cost', 'purchase_qty_ordered'],
                'dimensions' => ['supplier', 'product'],
                'sort' => 'purchase_cost',
                'direction' => 'desc',
                'limit' => self::CANDIDATES,
                // Nothing reads the period's total here, and leaving the flag at its default
                // would aggregate the whole period again without the grouping.
                'totals' => false,
            ], $user, $context),
            $context,
        );

        $out = [];

        foreach ($result->rows as $row) {
            /** @var ResultRow $row */
            $supplierKey = $row->keys['supplier'] ?? null;
            $productKey = $row->keys['product'] ?? null;

            // A line with no product carries the free-text description instead, and every such
            // line in the period groups into one row. An average over that group is an average
            // over whatever was typed, which is not a price of anything.
            if ($supplierKey === null || $productKey === null) {
                continue;
            }

            $price = $this->amount($row, 'average_purchase_price');
            $quantity = $this->amount($row, 'purchase_qty_ordered');

            if ($price === null || $quantity === null || $price->isNegative() || $quantity->isZero()) {
                continue;
            }

            $out[$supplierKey.'|'.$productKey] = [
                'supplier_key' => $supplierKey,
                'supplier' => (string) ($row->labels['supplier'] ?? $supplierKey),
                'product_key' => $productKey,
                'product' => (string) ($row->labels['product'] ?? $productKey),
                'price' => $price,
                'quantity' => $quantity,
            ];
        }

        return $out;
    }

    /**
     * Products whose purchase lines used more than one unit of measure across the two periods.
     *
     * The one query here that is not the engine's, and it is deliberately not a figure: it counts
     * distinct units and returns nothing else, so it cannot disagree with a price. Its filters
     * mirror `FactSource::PURCHASE_LINES` clause for clause - a cancelled order and a removed line
     * are outside the comparison, so a unit of measure only they used must not drop a pair.
     *
     * Keyed on the product rather than on the pair: if a product's unit moved at all in the
     * window, every pair holding it is uncertain, and erring toward silence is the whole point.
     * `coalesce` so a line whose unit the mirror never recorded counts as its own value - a row
     * with a unit and a row without are not known to be the same unit.
     *
     * @param  array<string, array{product_key: int|string, ...}>  $now
     * @param  array<string, array{product_key: int|string, ...}>  $before
     * @return array<int|string, true>
     */
    private function productsWhoseUnitChanged(array $now, array $before, MetricContext $context): array
    {
        $products = array_values(array_unique([
            ...array_column($now, 'product_key'),
            ...array_column($before, 'product_key'),
        ]));

        if ($products === [] || $context->companyIds === []) {
            return [];
        }

        $previous = $context->range->previous();

        $rows = DB::table('purchase_order_items as f')
            ->join('purchase_orders as h', 'h.id', '=', 'f.purchase_order_id')
            ->whereNull('f.removed_at')
            ->whereNull('h.removed_at')
            ->whereIn('h.state', PurchaseOrder::ELIGIBLE_STATES)
            ->whereIn('f.company_id', $context->companyIds)
            ->whereIn('f.product_id', $products)
            ->where('f.order_date', '>=', $previous->utcStart())
            ->where('f.order_date', '<', $context->range->utcEndExclusive())
            ->groupBy('f.product_id')
            ->havingRaw('count(distinct coalesce(f.uom_odoo_id, -1)) > 1')
            ->pluck('f.product_id');

        return array_fill_keys($rows->all(), true);
    }

    /** One metric off a row as a decimal, or null where it has none to give. */
    private function amount(ResultRow $row, string $metric): ?BigDecimal
    {
        $value = $row->metrics[$metric] ?? null;

        return $value instanceof Metric ? $this->reading->amount($value) : null;
    }
}
