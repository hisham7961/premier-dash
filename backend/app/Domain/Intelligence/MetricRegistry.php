<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\GoodsWithoutCost;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\CommercialBasis;
use App\Domain\Analytics\Support\ExpenseBasis;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\OrderLineBasis;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Analytics\Support\UnitBasis;
use App\Domain\Business\Subscriptions\SubscriptionSources;
use App\Domain\Business\Subscriptions\SubscriptionState;
use App\Domain\Intelligence\Metrics\MetricsOfAnArea;
use App\Domain\Intelligence\Told\ToldHere;
use App\Models\AccountingEntryLine;
use App\Models\InvoiceItem;
use App\Models\SalesOrderItem;
use App\Models\User;

/**
 * Every figure the platform can produce, defined once.
 *
 * Adding a metric here makes it available to the Statistics Center, the Data Explorer, the
 * Reports Center, every export and every AI tool at the same moment, computed the same way. That
 * is the entire point: the owner must never be able to ask one question in two places and get two
 * answers.
 *
 * Three rules are enforced by construction rather than by care:
 *
 * - Nothing here treats an unknown as a zero. A line with no recorded cost does not contribute a
 *   cost of nothing; it reduces the coverage of the margin and downgrades it to estimated, or
 *   makes it unavailable when no line carries a cost at all.
 * - Nothing here applies a tax rate to a net amount. Tax is read from the recorded transaction.
 * - Nothing adds a ratio. Margin, average price and average order value are recomputed from
 *   their own numerator and denominator at every level of grouping, including the totals row.
 */
final class MetricRegistry
{
    /** @var array<string, MetricDefinition>|null */
    private static ?array $cache = null;

    private static ?string $version = null;

    /** @return array<string, MetricDefinition> */
    public static function all(): array
    {
        return self::$cache ??= self::build();
    }

    /**
     * A fingerprint of what the registry says a figure is.
     *
     * Cached figures are addressed by a key, and the brief requires that key to account for the
     * metric definitions behind them: a deploy that changes what `gross_profit` means must not
     * leave a minute's worth of the old meaning being served as the new one. The definitions
     * only change with the code, so this is constant within a release and differs between them.
     *
     * It covers what decides a figure — the source, the expression, the companions and joins
     * that expression needs, the aggregation rule, the ratio or difference it is derived from,
     * which side of tax it sits on, and who may read it. It deliberately leaves out the labels
     * and descriptions, which change what a figure is called and not what it is.
     *
     * It covers the **dimension** expressions too, and that part is not decoration. A cached row
     * is addressed by the group key the engine produced, so a change to what a dimension groups on
     * changes what the cached rows mean. When the `category` dimension moved from `dim_cat.odoo_id`
     * to the Premier primary key — because an Odoo id names a category only within one account —
     * every cached category row became a row keyed on something else. Hashing the metric
     * definitions alone would have gone on serving the old ones.
     *
     * One limit, stated rather than hidden: a definition may carry a `stateResolver` closure,
     * and a closure's body cannot be hashed. A change to one of those does not move this
     * fingerprint, and its cached figures live out their TTL — at most the sync interval.
     */
    public static function version(): string
    {
        return self::$version ??= substr(hash('sha256', json_encode(array_map(
            static fn (MetricDefinition $m): array => [
                $m->id,
                $m->source,
                $m->valueType,
                $m->aggregation,
                $m->needs(),
                $m->expression,
                $m->companions,
                $m->joins,
                $m->ratio,
                $m->difference,
                $m->nullableMeasure,
                $m->taxBasis,
                $m->respondsToTaxSwitch,
                $m->stateResolver !== null,
            ],
            self::all(),
        ) + ['dimensions' => array_map(
            static fn (DimensionDefinition $d): array => [
                $d->id,
                $d->expressions,
                $d->multiSelect,
                $d->unavailable !== null,
            ],
            DimensionRegistry::all(),
        )], JSON_THROW_ON_ERROR)), 0, 12);
    }

    public static function has(string $id): bool
    {
        return isset(self::all()[$id]);
    }

    public static function get(string $id): MetricDefinition
    {
        return self::all()[$id] ?? throw new \InvalidArgumentException("Unknown metric '{$id}'.");
    }

    /** @return list<string> */
    public static function ids(): array
    {
        return array_keys(self::all());
    }

    /** @return array<string, MetricDefinition> */
    public static function forSource(string $source): array
    {
        return array_filter(self::all(), static fn (MetricDefinition $m): bool => $m->source === $source);
    }

    /**
     * The metrics a given reader may actually see, so the interface never offers a switch that
     * returns "not permitted".
     *
     * @return array<string, MetricDefinition>
     */
    public static function permitted(User $user): array
    {
        // A derived figure needs its components, so the components' permissions govern it too —
        // the same rule `readableBy()` applies, and for the same reason. Without this, a reader
        // holding stock valuation but not profit would be offered inventory turnover and told 403
        // when they asked for it, which is exactly what this method exists to prevent.
        return array_filter(
            self::offered(),
            static fn (MetricDefinition $m): bool => self::readableBy($user, [$m->id]) !== [],
        );
    }

    /**
     * Those somebody can answer where one looks now: without a connected source to ask, the figures of the books.
     *
     * @return array<string, MetricDefinition>
     */
    public static function offered(): array
    {
        return ToldHere::anything() ? self::all() : self::ofTheBooks();
    }

    /**
     * The figures read from the books in Odoo, whatever else is connected.
     *
     * @return array<string, MetricDefinition>
     */
    public static function ofTheBooks(): array
    {
        return array_filter(self::all(), static fn (MetricDefinition $one): bool => ! FactSource::isTold($one->source));
    }

    /**
     * Which of these metrics a reader may actually see, in the order they were asked for.
     *
     * A ratio is recomputed from its components, so a reader who may not see the components
     * may not see the ratio either — gross margin is gross profit over revenue, and
     * presenting the margin to somebody barred from the profit would hand them the profit
     * in a different shape.
     *
     * A declared report uses this to leave out what a reader may not see, the same way a
     * record report leaves out a sensitive column: the reader did not choose these figures,
     * the catalogue did, so refusing the whole report would punish them for a choice that
     * was never theirs.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    public static function readableBy(User $user, array $ids): array
    {
        return array_values(array_filter($ids, static function (string $id) use ($user): bool {
            if (! self::has($id)) {
                return false;
            }

            foreach ([$id, ...self::componentsOf($id)] as $needed) {
                if (! array_all(self::get($needed)->needs(), $user->mayReadFiguresOf(...))) {
                    return false;
                }
            }

            return true;
        }));
    }

    /**
     * What it takes to see these figures and whatever they are built from. A name that is no figure
     * takes nothing: these may be a model's own words.
     *
     * @param  array<mixed>  $ids
     * @return list<string>
     */
    public static function permissionsBehind(array $ids): array
    {
        $needed = [];

        foreach ($ids as $id) {
            foreach (is_string($id) && self::has($id) ? [$id, ...self::componentsOf($id)] : [] as $metric) {
                $needed = [...$needed, ...array_merge(...array_map(static fn (string $one): array => Permissions::figuresNeed($one), self::get($metric)->needs()))];
            }
        }

        return array_values(array_unique($needed));
    }

    /** Whether a figure counts goods off invoice lines, itself or through a figure it is built from. */
    public static function countsInvoicedGoods(string $id): bool
    {
        foreach (self::has($id) ? [$id, ...self::componentsOf($id)] : [] as $metric) {
            if (isset(self::get($metric)->companions[CommercialBasis::CLASSIFIED])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Every metric a derived figure is built from, including the components of its components.
     *
     * @return list<string>
     */
    private static function componentsOf(string $id): array
    {
        $direct = self::get($id)->componentIds();

        if ($direct === []) {
            return [];
        }

        $nested = [];

        foreach ($direct as $component) {
            $nested = [...$nested, ...self::componentsOf($component)];
        }

        return array_values(array_unique([...$direct, ...$nested]));
    }

    /**
     * The tax-switch family of a metric.
     *
     * A metric that responds to the switch has a net form, a gross form and a tax form, all three
     * read from columns Odoo populated. Switching the presentation swaps which of them is computed;
     * it never multiplies a net amount by a rate, and the column that comes back carries its own
     * honest label, so a figure shown including tax is never labelled simply "revenue".
     *
     * @return array{net: string, gross: ?string, tax: ?string}
     */
    public static function taxFamily(string $id): array
    {
        $families = [
            'revenue' => ['net' => 'revenue', 'gross' => 'revenue_incl_tax', 'tax' => 'sales_tax'],
            'invoiced_total' => ['net' => 'invoiced_total', 'gross' => 'invoiced_total_incl_tax', 'tax' => 'invoice_tax'],
            /*
             * `purchase_cost` declared `respondsToTaxSwitch: true` and had no family, so
             * `underTax()` returned the net metric under EVERY presentation: a reader who asked
             * for purchasing cost including tax was served the net figure, and all three "stays
             * net" disclosures are keyed on the same true flag, so each of them said the switch
             * had been applied. The gross sibling existed the whole time.
             *
             * No tax member. There is no purchase-tax metric on `purchase_lines` — the tax
             * figures are read from `invoice_taxes`, which is a different fact source and a
             * different question (tax on a bill, not tax on an order commitment). `underTax()`
             * falls back to the net member for TAX_ONLY rather than casting this null to an
             * empty metric id.
             */
            'purchase_cost' => ['net' => 'purchase_cost', 'gross' => 'purchase_cost_incl_tax', 'tax' => null],
        ];

        return $families[$id] ?? ['net' => $id, 'gross' => null, 'tax' => null];
    }

    /**
     * Which metrics a request for `$id` becomes under a given tax presentation.
     *
     * @return list<string>
     */
    public static function underTax(string $id, string $presentation): array
    {
        $family = self::taxFamily($id);

        if ($family['gross'] === null) {
            return [$id];
        }

        return match ($presentation) {
            TaxPresentation::INCLUDING => [$family['gross']],
            // A family with no tax member answers TAX_ONLY with its net figure rather than with
            // `(string) null`, which is the empty metric id and resolves to nothing at all.
            TaxPresentation::TAX_ONLY => [$family['tax'] ?? $family['net']],
            TaxPresentation::BREAKDOWN => array_values(array_filter([$family['net'], $family['gross'], $family['tax']])),
            default => [$family['net']],
        };
    }

    /**
     * Cost coverage, shared by every margin-derived figure.
     *
     * Odoo records the cost of a sold line on the line itself, so a historical margin can be
     * computed from the cost that was actually in force at the time of sale rather than from
     * today's standard price. Lines that carry no cost are excluded from the arithmetic and
     * counted, because including them at zero cost would report the whole of their revenue as
     * profit.
     */
    private static function costState(): \Closure
    {
        return static function (Metric $metric, array $companions): Metric {
            $with = (int) ($companions['lines_with_cost'] ?? 0);
            $without = (int) ($companions['lines_without_cost'] ?? 0);

            if ($with === 0) {
                return Metric::unavailable(
                    Unavailable::NO_COST_BASIS,
                    $without === 0 ? null : "None of the {$without} lines in scope carries a recorded cost.",
                    ['lines_without_cost' => $without],
                    $without === 0 ? null : 'لا تكلفة مسجّلة على أي من البنود الداخلة في النطاق، وعددها '.$without.'.',
                );
            }

            if ($without === 0 || ! $metric->isAvailable()) {
                return $metric->withMeta(['lines_with_cost' => $with, 'lines_without_cost' => 0]);
            }

            $total = $with + $without;
            $percent = (int) round($with / $total * 100);

            return Metric::estimated(
                $metric->value,
                "Computed over the {$with} of {$total} lines ({$percent}%) that carry a cost recorded at the time of sale. The remaining {$without} are excluded rather than treated as costless.",
                [...$metric->meta, 'lines_with_cost' => $with, 'lines_without_cost' => $without, 'cost_coverage_percent' => $percent],
                "محسوب على {$with} من {$total} بنداً ({$percent}%) تحمل تكلفة مسجّلة وقت البيع. البنود الـ{$without} الباقية مستبعَدة ولم تُعامل على أنها بلا تكلفة.",
            );
        };
    }

    /**
     * What a quantity metric has to read to know whether it may add its quantities up.
     *
     * Odoo keeps the unit on the line, not only on the product, and converts quantities only
     * inside one unit category: pieces into dozens, grams into kilograms, and nothing at all
     * across the two. This mirror now carries both halves of that — `units_of_measure` holds
     * Odoo's own ratio per unit, and every quantity-bearing line carries `uom_id`. The decision
     * itself lives in {@see UnitBasis}, which the home dashboard's own `units_sold` KPI also
     * calls, so the two surfaces cannot answer the same question differently.
     *
     * @param  string  $quantity  the metric's own quantity expression, so the converted figure is
     *                            the same arithmetic as the raw one and not an approximation of it
     * @param  string  $rows  the metric's own row predicate, so a metric that reads only credit
     *                        notes does not count an unrelated line's missing unit against itself
     * @return array<string, string>
     */
    private static function unitCompanions(string $quantity, string $rows = 'true'): array
    {
        return UnitBasis::columns($quantity, $rows);
    }

    /**
     * The joins those companions need.
     *
     * @return list<array{alias: string, sql: string}>
     */
    private static function unitJoins(string $via = 'line'): array
    {
        $unit = $via === 'product'
            ? ['alias' => 'dim_uom', 'sql' => 'left join units_of_measure as dim_uom on dim_uom.id = dim_product.uom_id']
            : ['alias' => 'dim_uom', 'sql' => 'left join units_of_measure as dim_uom on dim_uom.id = f.uom_id'];

        return [self::productJoin(), $unit];
    }

    /** @return array{alias: string, sql: string} */
    private static function productJoin(): array
    {
        return ['alias' => 'dim_product', 'sql' => 'left join products as dim_product on dim_product.id = f.product_id'];
    }

    /**
     * Unit-of-measure honesty for quantity figures: see {@see UnitBasis}, which decides it.
     */
    private static function unitState(): \Closure
    {
        return static fn (Metric $metric, array $companions): Metric => UnitBasis::decide($metric, $companions);
    }

    /**
     * Units, and whether Odoo said how much was moved at all.
     *
     * A movement without a quantity adds nothing to a sum, so the sum alone would read as goods that
     * never came back.
     */
    private static function movedState(): \Closure
    {
        return static function (Metric $metric, array $companions): Metric {
            $moves = (int) ($companions['uom_rows'] ?? 0);
            $unknown = (int) ($companions['moves_without_a_quantity'] ?? 0);

            if ($unknown === 0) {
                return UnitBasis::decide($metric, $companions);
            }

            if ($unknown >= $moves) {
                return Metric::missing(
                    Unavailable::DATA_NOT_AVAILABLE,
                    'Odoo has not said how much was moved in any of the movements behind this figure.',
                    'لم يقل أودو كم بلغت الكمية المنقولة في أي من الحركات التي خلف هذا الرقم.',
                    ['moves_without_a_quantity' => $unknown],
                );
            }

            return UnitBasis::decide($metric, $companions)->doubted(
                'Odoo has not said how much was moved in '.$unknown.' of the '.$moves.' movements behind this figure, so it may be too low.',
                'لم يقل أودو كم بلغت الكمية المنقولة في '.$unknown.' من الحركات الـ'.$moves.' التي خلف هذا الرقم، فقد يكون أقل من الحقيقة.',
                ['moves_without_a_quantity' => $unknown],
            );
        };
    }

    /** @return array<string, string> which companies are behind a figure, and which of them posted what their sales cost */
    private static function companiesCosted(): array
    {
        return [
            'companies' => "STRING_AGG(DISTINCT f.company_id::text, ',')",
            'costed_companies' => "STRING_AGG(DISTINCT f.company_id::text, ',') FILTER (WHERE ".AccountingEntryLine::kindSql('f')." IN ('".implode("', '", AccountingEntryLine::COGS_TYPES)."'))",
        ];
    }

    /**
     * @param  array<string, mixed>  $companions
     * @return list<int>
     */
    private static function uncosted(array $companions): array
    {
        $of = static fn (string $which): array => array_map(intval(...), array_filter(explode(',', (string) ($companions[$which] ?? ''))));

        return array_values(array_diff($of('companies'), $of('costed_companies')));
    }

    /** Whether every expense behind the figure is of a known kind: see {@see ExpenseBasis}. */
    private static function expenseState(): \Closure
    {
        return static fn (Metric $metric, array $companions): Metric => ExpenseBasis::decide($metric, $companions);
    }

    /**
     * Units **and** whether these rows are goods at all — the two decisions a quantity counted off
     * invoice lines has to survive.
     *
     * `commercialLines()` asks Odoo's own question and counts the rows Odoo never answered, which
     * is every row of a mirror written before this field was requested — cost postings included,
     * each carrying the sale's product and its quantity. One sale of ten then reads as thirty, the
     * money stays right because the cost pair is equal and opposite, and nothing says the figure is
     * not known. {@see CommercialBasis} decides it, and speaks last for the reason given there.
     */
    private static function quantityState(): \Closure
    {
        return static fn (Metric $metric, array $companions): Metric => CommercialBasis::decide(
            UnitBasis::decide($metric, $companions),
            $companions,
        );
    }

    /**
     * The companions a quantity off invoice lines needs: the unit aggregates and the classification
     * counts, over the same rows.
     *
     * @return array<string, string>
     */
    private static function invoiceQuantityCompanions(string $quantity, string $rows): array
    {
        return [
            ...self::unitCompanions($quantity, rows: $rows),
            ...CommercialBasis::columns('f', $rows),
        ];
    }

    /** An aggregate over the lines of an order that are goods: a down payment is not. */
    private static function orderedGoods(string $aggregate): string
    {
        return $aggregate.' FILTER (WHERE '.SalesOrderItem::physicalQuantityPredicate().')';
    }

    /**
     * The companions a quantity off order lines needs, over the lines it counts itself.
     *
     * @return array<string, string>
     */
    private static function orderQuantityCompanions(string $quantity): array
    {
        return [
            ...self::unitCompanions($quantity, rows: SalesOrderItem::physicalQuantityPredicate()),
            ...OrderLineBasis::columns(),
        ];
    }

    /** Units, and whether a line that was counted may be a down payment. */
    private static function orderQuantityState(): \Closure
    {
        return static fn (Metric $metric, array $companions): Metric => OrderLineBasis::decide(UnitBasis::decide($metric, $companions), $companions);
    }

    /**
     * Valuation honesty for the stock-value figure.
     *
     * `inventory_balances.value` is written only when Odoo exposes valuation to the integration
     * user; otherwise it is null on every row. PostgreSQL answers `SUM` over an all-null column
     * with null, not zero, and §59 does not permit a figure the platform does not hold being
     * shown as nothing — the home dashboard already reports this same data as unavailable with
     * reason `valuation_not_available`, and the two must not disagree.
     *
     * Where only some rows carry a value the sum is still shown, because the owner asked for it,
     * but it is badged as an estimate that names how much of the stock it covers. The rows it
     * could not read are excluded, never valued at nothing.
     */
    private static function valuationState(): \Closure
    {
        return static function (Metric $metric, array $companions): Metric {
            $valued = (int) ($companions['valued_rows'] ?? 0);
            $unvalued = (int) ($companions['unvalued_rows'] ?? 0);

            if ($valued === 0) {
                // Nothing on hand at all is a genuine zero; the engine has already said so.
                if ($unvalued === 0) {
                    return $metric;
                }

                return Metric::unavailable(
                    Unavailable::VALUATION_NOT_AVAILABLE,
                    "None of the {$unvalued} stock record".($unvalued === 1 ? '' : 's').' in scope carries a value.',
                    ['valued_rows' => 0, 'unvalued_rows' => $unvalued],
                    'لا قيمة مسجّلة على أي من سجلات المخزون الداخلة في النطاق، وعددها '.$unvalued.'.',
                );
            }

            if ($unvalued === 0 || ! $metric->isAvailable()) {
                return $metric->withMeta(['valued_rows' => $valued, 'unvalued_rows' => $unvalued]);
            }

            $total = $valued + $unvalued;
            $percent = (int) round($valued / $total * 100);

            return Metric::estimated(
                $metric->value,
                "Covers the {$valued} of {$total} stock records ({$percent}%) Odoo records a value against. The remaining {$unvalued} are excluded rather than valued at nothing.",
                [...$metric->meta, 'valued_rows' => $valued, 'unvalued_rows' => $unvalued, 'valuation_coverage_percent' => $percent],
                "يغطي {$valued} من {$total} سجل مخزون ({$percent}%) يسجّل أودو قيمة لها. السجلات الـ{$unvalued} الباقية مستبعَدة ولم تُقيَّم بصفر.",
            );
        };
    }

    /** @return array<string, MetricDefinition> */
    private static function build(): array
    {
        /*
         * The two state sets §17's figures turn on, as SQL, from the class that holds them.
         *
         * Quoted here rather than interpolated from request input — like every other expression in
         * this file — but written out of `SubscriptionState::BILLING` and `::LIVE` so there is one
         * answer to "which states bill" in the codebase, and it is the one with the reasoning
         * attached to it.
         */
        $states = static fn (array $values): string => 'f.subscription_state IN ('
            .implode(', ', array_map(static fn (string $v): string => "'".$v."'", $values))
            .')';

        $billing = $states(SubscriptionState::BILLING);
        $live = $states(SubscriptionState::LIVE);

        /*
         * Whether the database records a monthly amount against the subscriptions it has.
         *
         * `recurring_monthly` is nullable in the mirror for two different reasons, and only one of
         * them is a gap: Odoo writes no amount on a subscription it has nothing to compute one
         * from, and a deployment without the field never gave us one at all. Either way the
         * honest answer over rows that exist and carry no amount is "not measured", not nought —
         * the same rule `inventory_value` follows, for the same reason.
         */
        $recurringCompanions = [
            'measured_subscriptions' => "COUNT(f.recurring_monthly) FILTER (WHERE {$billing})",
            'unmeasured_subscriptions' => "COUNT(*) FILTER (WHERE {$billing} AND f.recurring_monthly IS NULL)",
        ];

        $recurringState = static function (Metric $metric, array $companions, ?MetricContext $context = null): Metric {
            $measured = (int) ($companions['measured_subscriptions'] ?? 0);
            $unmeasured = (int) ($companions['unmeasured_subscriptions'] ?? 0);

            if ($measured === 0) {
                if ($unmeasured === 0) {
                    /*
                     * Nothing counted, and two quite different reasons for it.
                     *
                     * An Odoo that records subscriptions and has none running right now is a
                     * genuine nought: the owner's book is empty and the figure says so. An Odoo
                     * with no subscription model at all — a trading company, which is most of
                     * them — has nothing to count, and a nought there is a fabrication of exactly
                     * the kind §58 forbids. The fact rows are identical in both cases, because
                     * there are none, so the question can only be settled from the connection.
                     *
                     * `SubscriptionAvailability` already holds the answer, recorded on the
                     * connection by the probe, and `Unavailable::NO_SUBSCRIPTION_SOURCE` is
                     * already the reason code with both sentences written for it. What was
                     * missing was anybody asking. Until now the metric engine never did, so this
                     * file published an available 0.00 while `Unavailable.php` promised in prose
                     * that it would not.
                     *
                     * With no context — a caller that predates the third parameter — the old
                     * behaviour stands, because a nought is the better guess when the scope is
                     * unknown and a figure withheld without cause helps nobody.
                     */
                    if ($context !== null && ! SubscriptionSources::anyDiscovered($context->companyIds)) {
                        return Metric::unavailable(
                            Unavailable::NO_SUBSCRIPTION_SOURCE,
                            SubscriptionSources::absenceDetail($context->companyIds),
                            ['measured_subscriptions' => 0, 'unmeasured_subscriptions' => 0],
                            SubscriptionSources::absenceDetailAr($context->companyIds),
                        );
                    }

                    return $metric;
                }

                return Metric::unavailable(
                    Unavailable::RECURRING_AMOUNT_NOT_RECORDED,
                    'None of the '.$unmeasured.' running subscription'.($unmeasured === 1 ? '' : 's')
                        .' in scope carries a monthly amount in Odoo.',
                    ['measured_subscriptions' => 0, 'unmeasured_subscriptions' => $unmeasured],
                    'لا يسجّل أودو مبلغاً شهرياً لأي من الاشتراكات الجارية الداخلة في النطاق، وعددها '.$unmeasured.'.',
                );
            }

            if ($unmeasured === 0 || ! $metric->isAvailable()) {
                return $metric->withMeta(['measured_subscriptions' => $measured, 'unmeasured_subscriptions' => $unmeasured]);
            }

            $total = $measured + $unmeasured;
            $percent = (int) round($measured / $total * 100);

            return Metric::estimated(
                $metric->value,
                "Covers the {$measured} of {$total} running subscriptions ({$percent}%) Odoo records a monthly amount against. The remaining {$unmeasured} are excluded rather than counted as nothing.",
                [...$metric->meta, 'measured_subscriptions' => $measured, 'unmeasured_subscriptions' => $unmeasured, 'recurring_coverage_percent' => $percent],
                "يغطي {$measured} من {$total} اشتراك جارٍ ({$percent}%) يسجّل أودو مبلغاً شهرياً لها. والاشتراكات الـ{$unmeasured} الباقية مستبعَدة ولم تُحتسب صفراً.",
            );
        };

        /*
         * What "completed" and "on time" mean, written once.
         *
         * Both sides of the trade are judged by the same rule, and the rule being one expression
         * rather than four is the point: a receipt counted on-time by a test that a delivery would
         * fail is a reporting bug nobody would find by reading either figure on its own.
         *
         * The comparison is between calendar days in the business timezone, not between instants,
         * for the reason `DeliveryController::present()` gives where it says the same thing: Odoo
         * writes a time of day on `scheduled_date` that is usually a default, so a transfer
         * promised for the 3rd and shipped at 16:00 on the 3rd has met its promise. Subtracting
         * timestamps would call it late by an afternoon.
         *
         * The timezone is read here, as the registry is built. It is deployment configuration and
         * does not change inside a process; a reader changing `premier.business_timezone` should
         * know that these expressions carry the value it had at boot.
         */
        $promisedOn = BusinessTime::localDate('f.scheduled_date');
        $completedOn = BusinessTime::localDate('f.date_done');

        $completed = "f.state = 'done' AND f.date_done IS NOT NULL";
        $onTime = "{$completed} AND {$completedOn} <= {$promisedOn}";

        // Lateness only, never earliness. An early transfer contributes nought days rather than a
        // negative number, because a week gained on one delivery does not undo a week lost on
        // another, and an average that lets it would report a fleet of late shipments as punctual.
        $daysLate = "GREATEST({$completedOn} - {$promisedOn}, 0)";

        /*
         * Stock that is already past its expiry date, §16's one expiration figure that needs no
         * policy to state. How much is *about to* expire depends on how far ahead you choose to
         * look, which is a presentation and belongs to the `expiry_window` dimension; how much has
         * expired does not.
         *
         * The lot join is the metric's own, because `inventory_balances` carries the lot and the
         * expiry date is on it. `todaySql()` leaves `now()` in the SQL so the comparison is made
         * on the day the question is asked.
         */
        $expired = 'dim_lot.expiration_date IS NOT NULL AND dim_lot.expiration_date < '.BusinessTime::todaySql();

        $definitions = [
            new MetricDefinition(
                id: 'revenue',
                label: 'Revenue (orders)',
                labelAr: 'الإيراد (حسب أوامر البيع)',
                description: 'The value of confirmed order lines, net of tax, converted to the reporting currency at each order\'s own date. An operational measure, not accounting revenue: the quantity is the one ordered, and an order confirmed this month may be shipped and invoiced in the next. “Invoiced total” is the invoiced figure, and the two must never be added.',
                descriptionAr: 'قيمة بنود الطلبات المؤكدة بدون الضريبة، محوَّلة إلى عملة التقارير بسعر الصرف في تاريخ كل طلب. وهو مقياس تشغيلي لا إيراد محاسبي: الكمية هي المطلوبة، وقد يُشحَن طلب مؤكّد هذا الشهر ويُفوتر في الشهر التالي. والرقم المفوتر هو «إجمالي الفواتير»، ولا يجوز جمع الاثنين أبداً.',
                source: FactSource::SALES_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::SALES_VIEW,
                group: 'sales',
                expression: 'SUM(f.price_subtotal)',
                respondsToTaxSwitch: true,
                taxBasis: 'net',
                drilldown: 'orders',
            ),
            new MetricDefinition(
                id: 'revenue_incl_tax',
                label: 'Revenue including tax (orders)',
                labelAr: 'الإيراد شاملاً الضريبة (حسب أوامر البيع)',
                description: 'The value of confirmed order lines as the customer was billed, including the tax Odoo recorded on each line.',
                descriptionAr: 'قيمة بنود الطلبات المؤكدة كما فُوتر عليها العميل، شاملةً الضريبة التي سجَّلها أودو على كل بند.',
                source: FactSource::SALES_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::SALES_VIEW,
                group: 'sales',
                expression: 'SUM(f.price_total)',
                taxBasis: 'gross',
                drilldown: 'orders',
            ),
            new MetricDefinition(
                id: 'sales_tax',
                label: 'Recorded sales tax (orders)',
                labelAr: 'ضريبة المبيعات المسجَّلة (حسب أوامر البيع)',
                description: 'The tax amount Odoo recorded on confirmed order lines. Read from the transaction; never derived by applying a rate.',
                descriptionAr: 'مبلغ الضريبة الذي سجَّله أودو على بنود الطلبات المؤكدة. يُقرأ من المعاملة ولا يُشتق أبداً بتطبيق نسبة.',
                source: FactSource::SALES_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::SALES_VIEW,
                group: 'tax',
                expression: 'SUM(f.price_tax)',
                taxBasis: 'tax',
                drilldown: 'orders',
            ),
            new MetricDefinition(
                id: 'qty_ordered',
                label: 'Ordered quantity',
                labelAr: 'الكمية المطلوبة',
                description: 'Quantity ordered on confirmed order lines, without down payments. Lines in different units are converted with the ratio Odoo gives, and the figure is withheld where the units do not convert into one another.',
                descriptionAr: 'الكمية المطلوبة في بنود الطلبات المؤكدة، دون الدفعات المقدَّمة. والبنود المسجَّلة بوحدات مختلفة تُحوَّل بالنسبة التي يعطيها أودو، ويُحجب الرقم حيث لا تتحوّل الوحدات بعضها إلى بعض.',
                source: FactSource::SALES_LINES,
                valueType: ValueType::QUANTITY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::SALES_VIEW,
                group: 'quantity',
                expression: self::orderedGoods('SUM(f.product_uom_qty)'),
                companions: self::orderQuantityCompanions('f.product_uom_qty'),
                joins: self::unitJoins(),
                stateResolver: self::orderQuantityState(),
                drilldown: 'orders',
                unit: 'uom',
            ),
            new MetricDefinition(
                id: 'qty_delivered',
                label: 'Delivered quantity',
                labelAr: 'الكمية المسلَّمة',
                description: 'Quantity actually delivered against confirmed order lines, as Odoo records it, without down payments.',
                descriptionAr: 'الكمية المسلَّمة فعلياً مقابل بنود الطلبات المؤكدة، كما يسجلها أودو، دون الدفعات المقدَّمة.',
                source: FactSource::SALES_LINES,
                valueType: ValueType::QUANTITY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::SALES_VIEW,
                group: 'quantity',
                expression: self::orderedGoods('SUM(f.qty_delivered)'),
                companions: self::orderQuantityCompanions('f.qty_delivered'),
                joins: self::unitJoins(),
                stateResolver: self::orderQuantityState(),
                drilldown: 'orders',
                unit: 'uom',
            ),
            new MetricDefinition(
                id: 'qty_invoiced',
                label: 'Invoiced quantity',
                labelAr: 'الكمية المفوترة',
                description: 'Quantity invoiced against confirmed order lines, as Odoo records it on the order, without down payments.',
                descriptionAr: 'الكمية المفوترة مقابل بنود الطلبات المؤكدة، كما يسجلها أودو على الطلب، دون الدفعات المقدَّمة.',
                source: FactSource::SALES_LINES,
                valueType: ValueType::QUANTITY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::SALES_VIEW,
                group: 'quantity',
                expression: self::orderedGoods('SUM(f.qty_invoiced)'),
                companions: self::orderQuantityCompanions('f.qty_invoiced'),
                joins: self::unitJoins(),
                stateResolver: self::orderQuantityState(),
                drilldown: 'orders',
                unit: 'uom',
            ),
            new MetricDefinition(
                id: 'qty_undelivered',
                label: 'Undelivered quantity',
                labelAr: 'الكمية غير المسلَّمة',
                description: 'Ordered quantity still to be delivered: ordered less delivered, floored at zero per line so an over-delivery on one line does not mask a shortfall on another. Down payments are left out.',
                descriptionAr: 'الكمية المطلوبة التي لم تُسلَّم بعد: المطلوب ناقص المسلَّم، بحد أدنى صفر لكل بند حتى لا يخفي فائض التسليم في بند نقصاً في بند آخر. ولا تُحسب الدفعات المقدَّمة.',
                source: FactSource::SALES_LINES,
                valueType: ValueType::QUANTITY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::SALES_VIEW,
                group: 'quantity',
                expression: self::orderedGoods('SUM(GREATEST(f.product_uom_qty - f.qty_delivered, 0))'),
                companions: self::orderQuantityCompanions('GREATEST(f.product_uom_qty - f.qty_delivered, 0)'),
                joins: self::unitJoins(),
                stateResolver: self::orderQuantityState(),
                drilldown: 'orders',
                unit: 'uom',
            ),
            new MetricDefinition(
                id: 'line_count',
                label: 'Order lines',
                labelAr: 'بنود الطلبات',
                description: 'The number of sellable order lines, excluding Odoo\'s section and note rows and the lines Odoo calls a down payment.',
                descriptionAr: 'عدد بنود الطلبات القابلة للبيع، باستثناء صفوف الأقسام والملاحظات في أودو والبنود التي يسمّيها أودو دفعةً مقدَّمة.',
                source: FactSource::SALES_LINES,
                valueType: ValueType::COUNT,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::SALES_VIEW,
                group: 'sales',
                expression: self::orderedGoods('COUNT(*)'),
                companions: OrderLineBasis::columns(),
                joins: [self::productJoin()],
                stateResolver: OrderLineBasis::decide(...),
                drilldown: 'orders',
            ),
            new MetricDefinition(
                id: 'order_count',
                label: 'Orders',
                labelAr: 'عدد الطلبات',
                description: 'The number of distinct confirmed orders. Counted distinctly rather than summed, because one order appears on as many lines as it has products.',
                descriptionAr: 'عدد الطلبات المؤكدة المتمايزة. يُحسب بالتمايز لا بالجمع، لأن الطلب الواحد يظهر في عدد من البنود بقدر ما يحوي من منتجات.',
                source: FactSource::SALES_LINES,
                valueType: ValueType::COUNT,
                aggregation: Aggregation::NON_ADDITIVE,
                permission: Permissions::SALES_VIEW,
                group: 'sales',
                expression: 'COUNT(DISTINCT f.sales_order_id)',
                drilldown: 'orders',
            ),
            new MetricDefinition(
                id: 'customer_count',
                label: 'Distinct customers',
                labelAr: 'عدد العملاء',
                description: 'How many different customers bought, keyed on the Odoo commercial partner so a delivery contact is not counted as a separate buyer, and on the Odoo account so two accounts\' partners of the same id are two customers.',
                descriptionAr: 'عدد العملاء المختلفين الذين اشتروا، بالاعتماد على الشريك التجاري في أودو حتى لا يُحتسب عنوان التسليم عميلاً منفصلاً.',
                source: FactSource::SALES_LINES,
                valueType: ValueType::COUNT,
                aggregation: Aggregation::NON_ADDITIVE,
                permission: Permissions::SALES_VIEW_CUSTOMERS,
                group: 'customers',
                /*
                 * The PAIR, not the Odoo id. An Odoo id identifies a partner only inside one
                 * database and Odoo numbers every database's partners from 1, so this counted two
                 * unrelated businesses as one customer wherever the scope spanned two accounts —
                 * value 1 over two customers, with `revenue_per_customer` consequently doubled
                 * and published with state ok.
                 *
                 * A row tuple rather than a concatenation: `COUNT(DISTINCT (a, b))` is
                 * PostgreSQL's own way of counting distinct pairs.
                 *
                 * The FILTER is not decoration either. A row tuple is non-null when ANY of its
                 * fields is, so `(3, NULL)` counts as a value — which would make every order
                 * whose partner Odoo never wrote into one customer per account rather than into
                 * none. `COUNT(DISTINCT coalesce(…))` dropped those rows by itself, and that part
                 * was right: a fact with no identifiable counterparty is nought customers
                 * identified, not one. The filter keeps that while the pair fixes the merge.
                 */
                expression: 'COUNT(DISTINCT (h.odoo_connection_id, coalesce(h.commercial_partner_odoo_id, h.partner_odoo_id)))'
                    .' FILTER (WHERE coalesce(h.commercial_partner_odoo_id, h.partner_odoo_id) IS NOT NULL)',
                drilldown: 'customers',
            ),
            new MetricDefinition(
                id: 'product_count',
                label: 'Distinct products',
                labelAr: 'عدد المنتجات',
                description: 'How many different products were sold in scope.',
                descriptionAr: 'عدد المنتجات المختلفة التي بيعت ضمن النطاق.',
                source: FactSource::SALES_LINES,
                valueType: ValueType::COUNT,
                aggregation: Aggregation::NON_ADDITIVE,
                permission: Permissions::PRODUCTS_VIEW,
                group: 'products',
                expression: 'COUNT(DISTINCT f.product_id)',
                drilldown: 'products',
            ),
            new MetricDefinition(
                id: 'discount_amount',
                label: 'Discounts',
                labelAr: 'الخصومات',
                description: 'The value given away as line discounts: list value less the net recorded on the line.',
                descriptionAr: 'القيمة الممنوحة كخصومات على البنود: قيمة السعر المعلن ناقص الصافي المسجَّل على البند.',
                source: FactSource::SALES_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::SALES_VIEW,
                taxBasis: 'net',
                group: 'sales',
                expression: 'SUM(f.price_unit * f.product_uom_qty - f.price_subtotal)',
                higherIsBetter: false,
                drilldown: 'orders',
            ),
            new MetricDefinition(
                id: 'gross_sales',
                label: 'Gross sales before discount (orders)',
                labelAr: 'المبيعات قبل الخصم (حسب أوامر البيع)',
                description: 'Line quantity at the unit price recorded on the line, before any discount was applied.',
                descriptionAr: 'كمية البند بسعر الوحدة المسجَّل عليه، قبل تطبيق أي خصم.',
                source: FactSource::SALES_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::SALES_VIEW,
                taxBasis: 'net',
                group: 'sales',
                expression: 'SUM(f.price_unit * f.product_uom_qty)',
                drilldown: 'orders',
            ),
            new MetricDefinition(
                id: 'gross_profit',
                label: 'Gross profit (orders)',
                labelAr: 'إجمالي الربح (حسب أوامر البيع)',
                description: 'Net revenue less the cost carried on the sales line itself, which Odoo writes when the line is created. Measured on the quantity ordered on a confirmed order, not the quantity delivered or invoiced, so an order confirmed in one month and shipped in the next lands here in the month it was confirmed. Lines with no cost are excluded and counted, never treated as costless. Whether that cost is still the one recorded at the time of sale is a property of the Odoo instance, not of this application: Odoo lets a user edit the field and recomputes it when the line changes, and nothing here can tell a line that was never touched from one that was. The gross profit by the books is another figure, read from the posted entries.',
                descriptionAr: 'صافي الإيراد ناقص التكلفة المحمولة على بند البيع نفسه، ويكتبها أودو عند إنشاء البند. ويُقاس على الكمية المطلوبة في أمر بيع مؤكّد، لا على الكمية المُسلّمة أو المُفوترة، فأمر يُؤكَّد في شهر ويُشحَن في التالي يُحسَب هنا في شهر تأكيده. تُستبعَد البنود التي بلا تكلفة وتُحصى، ولا تُعامَل أبداً كأنها بلا تكلفة. أما كون تلك التكلفة ما تزال هي المسجَّلة وقت البيع فذلك شأن نسخة أودو لا شأن هذه المنصة: أودو يتيح تعديل الحقل ويعيد حسابه عند تغيُّر البند، ولا شيء هنا يميّز بنداً لم يُمَس من بندٍ مُسَّ. وإجمالي الربح حسب الدفاتر رقم آخر، يُقرأ من القيود المرحّلة.',
                source: FactSource::SALES_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW_PROFIT,
                taxBasis: 'net',
                group: 'profit',
                expression: 'SUM(f.price_subtotal - f.purchase_price * f.product_uom_qty) FILTER (WHERE f.purchase_price IS NOT NULL)',
                companions: ['lines_with_cost' => 'COUNT(*) FILTER (WHERE f.purchase_price IS NOT NULL)', 'lines_without_cost' => 'COUNT(*) FILTER (WHERE f.purchase_price IS NULL)'],
                stateResolver: self::costState(),
                drilldown: 'orders',
            ),
            new MetricDefinition(
                id: 'cost_of_sales',
                label: 'Cost of sales (orders)',
                labelAr: 'تكلفة المبيعات (حسب أوامر البيع)',
                description: 'The cost carried on the sold lines, over the lines that carry one. The same caveat as gross profit applies to how historical that cost is.',
                descriptionAr: 'التكلفة المحمولة على البنود المباعة، على البنود التي تحمل تكلفة. وينطبق على مدى تاريخية هذه التكلفة التحفُّظ نفسه المذكور في إجمالي الربح.',
                source: FactSource::SALES_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW_PROFIT,
                taxBasis: 'net',
                group: 'profit',
                expression: 'SUM(f.purchase_price * f.product_uom_qty) FILTER (WHERE f.purchase_price IS NOT NULL)',
                companions: ['lines_with_cost' => 'COUNT(*) FILTER (WHERE f.purchase_price IS NOT NULL)', 'lines_without_cost' => 'COUNT(*) FILTER (WHERE f.purchase_price IS NULL)'],
                stateResolver: self::costState(),
                higherIsBetter: false,
                drilldown: 'orders',
            ),
            new MetricDefinition(
                id: 'revenue_with_cost',
                label: 'Revenue of costed lines (orders)',
                labelAr: 'إيراد البنود ذات التكلفة (حسب أوامر البيع)',
                description: 'Net revenue restricted to the lines that carry a cost recorded at the time of sale. This is the denominator of gross margin: dividing profit earned on costed lines by revenue that includes uncosted ones would understate the margin by the share of revenue whose cost is simply unknown.',
                descriptionAr: 'صافي الإيراد مقصوراً على البنود التي تحمل تكلفة مسجَّلة وقت البيع. وهو مقام هامش الربح: فقسمة ربح البنود ذات التكلفة على إيراد يشمل بنوداً بلا تكلفة يخفض الهامش بمقدار حصة الإيراد التي لا تُعرف تكلفتها.',
                source: FactSource::SALES_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW_PROFIT,
                taxBasis: 'net',
                group: 'profit',
                expression: 'SUM(f.price_subtotal) FILTER (WHERE f.purchase_price IS NOT NULL)',
                drilldown: 'orders',
            ),
            new MetricDefinition(
                id: 'margin_percent',
                label: 'Gross margin (orders)',
                labelAr: 'هامش الربح (حسب أوامر البيع)',
                description: 'Gross profit as a percentage of the revenue of the lines it was earned on, recomputed from both totals at every level of grouping rather than averaged.',
                descriptionAr: 'إجمالي الربح كنسبة من إيراد البنود التي تحقق عليها، يُعاد حسابه من المجموعين عند كل مستوى تجميع بدل أخذ المتوسط.',
                source: FactSource::SALES_LINES,
                valueType: ValueType::PERCENT,
                aggregation: Aggregation::RATIO,
                permission: Permissions::FINANCE_VIEW_PROFIT,
                taxBasis: 'net',
                group: 'profit',
                ratio: ['numerator' => 'gross_profit', 'denominator' => 'revenue_with_cost', 'scale' => 100],
                drilldown: 'orders',
            ),
            new MetricDefinition(
                id: 'average_selling_price',
                label: 'Average selling price',
                labelAr: 'متوسط سعر البيع',
                description: 'Net revenue divided by ordered quantity. Meaningful only where the quantities share a unit of measure.',
                descriptionAr: 'صافي الإيراد مقسوماً على الكمية المطلوبة. لا معنى له إلا عندما تشترك الكميات في وحدة قياس واحدة.',
                source: FactSource::SALES_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::RATIO,
                permission: Permissions::SALES_VIEW,
                taxBasis: 'net',
                group: 'sales',
                ratio: ['numerator' => 'revenue', 'denominator' => 'qty_ordered'],
                drilldown: 'orders',
            ),
            new MetricDefinition(
                id: 'average_order_value',
                label: 'Average order value',
                labelAr: 'متوسط قيمة الطلب',
                description: 'Net revenue divided by the number of distinct orders.',
                descriptionAr: 'صافي الإيراد مقسوماً على عدد الطلبات المتمايزة.',
                source: FactSource::SALES_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::RATIO,
                permission: Permissions::SALES_VIEW,
                taxBasis: 'net',
                group: 'sales',
                ratio: ['numerator' => 'revenue', 'denominator' => 'order_count'],
                drilldown: 'orders',
            ),
            new MetricDefinition(
                id: 'average_order_quantity',
                label: 'Average quantity per order',
                labelAr: 'متوسط الكمية لكل طلب',
                description: 'Ordered quantity divided by the number of distinct orders.',
                descriptionAr: 'الكمية المطلوبة مقسومة على عدد الطلبات المتمايزة.',
                source: FactSource::SALES_LINES,
                valueType: ValueType::DECIMAL,
                aggregation: Aggregation::RATIO,
                permission: Permissions::SALES_VIEW,
                group: 'quantity',
                ratio: ['numerator' => 'qty_ordered', 'denominator' => 'order_count'],
                drilldown: 'orders',
            ),
            new MetricDefinition(
                id: 'revenue_per_customer',
                label: 'Revenue per customer (orders)',
                labelAr: 'الإيراد لكل عميل (حسب أوامر البيع)',
                description: 'Net revenue divided by the number of distinct customers.',
                descriptionAr: 'صافي الإيراد مقسوماً على عدد العملاء المتمايزين.',
                source: FactSource::SALES_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::RATIO,
                permission: Permissions::SALES_VIEW_CUSTOMERS,
                taxBasis: 'net',
                group: 'customers',
                ratio: ['numerator' => 'revenue', 'denominator' => 'customer_count'],
                drilldown: 'customers',
            ),
            new MetricDefinition(
                id: 'discount_rate',
                label: 'Discount rate',
                labelAr: 'نسبة الخصم',
                description: 'Discounts as a percentage of list value before discount.',
                descriptionAr: 'الخصومات كنسبة من القيمة المعلنة قبل الخصم.',
                source: FactSource::SALES_LINES,
                valueType: ValueType::PERCENT,
                aggregation: Aggregation::RATIO,
                permission: Permissions::SALES_VIEW,
                taxBasis: 'net',
                group: 'sales',
                ratio: ['numerator' => 'discount_amount', 'denominator' => 'gross_sales', 'scale' => 100],
                higherIsBetter: false,
                drilldown: 'orders',
            ),
            new MetricDefinition(
                id: 'delivery_rate',
                label: 'Delivered share of ordered',
                labelAr: 'نسبة المسلَّم من المطلوب',
                description: 'Delivered quantity as a percentage of ordered quantity.',
                descriptionAr: 'الكمية المسلَّمة كنسبة من الكمية المطلوبة.',
                source: FactSource::SALES_LINES,
                valueType: ValueType::PERCENT,
                aggregation: Aggregation::RATIO,
                permission: Permissions::SALES_VIEW,
                group: 'quantity',
                ratio: ['numerator' => 'qty_delivered', 'denominator' => 'qty_ordered', 'scale' => 100],
                drilldown: 'orders',
            ),
            new MetricDefinition(
                id: 'invoiced_revenue',
                label: 'Invoiced revenue',
                labelAr: 'الإيراد المفوتر',
                description: 'Net invoiced value on posted customer documents, with credit notes subtracted once through Odoo\'s own sign.',
                descriptionAr: 'صافي القيمة المفوترة على مستندات العملاء المرحَّلة، مع طرح إشعارات الدائن مرة واحدة عبر الإشارة التي يضعها أودو.',
                source: FactSource::INVOICE_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW,
                group: 'finance',
                expression: 'SUM(f.price_subtotal * f.sign)',
                taxBasis: 'net',
                drilldown: 'invoices',
            ),
            // The same lines with the tax Odoo put on each, which is what a law reads that takes the
            // price to hold the tax already. No rate is applied to anything.
            new MetricDefinition(
                id: 'invoiced_revenue_incl_tax',
                label: 'Invoiced revenue including tax',
                labelAr: 'الإيراد المفوتر شاملاً الضريبة',
                description: 'What the lines of posted customer documents charged with the tax Odoo put on each, with credit notes subtracted once through Odoo\'s own sign.',
                descriptionAr: 'ما حمّلته بنود مستندات العملاء المرحَّلة مع الضريبة التي وضعها أودو على كل بند، مع طرح إشعارات الدائن مرة واحدة عبر الإشارة التي يضعها أودو.',
                source: FactSource::INVOICE_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW,
                group: 'finance',
                expression: 'SUM(f.price_total * f.sign)',
                taxBasis: 'gross',
                drilldown: 'invoices',
            ),
            new MetricDefinition(
                id: 'invoiced_qty',
                label: 'Invoiced quantity (net of returns)',
                labelAr: 'الكمية المفوترة (صافي المرتجعات)',
                description: 'Quantity on posted customer documents, with credit-note quantities subtracted and down payments left out.',
                descriptionAr: 'الكمية على مستندات العملاء المرحَّلة، مع طرح كميات إشعارات الدائن ودون الدفعات المقدَّمة.',
                source: FactSource::INVOICE_LINES,
                valueType: ValueType::QUANTITY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW,
                group: 'quantity',
                // Down payments left out, by the one predicate that defines it. The row stays in
                // every money measure; a down payment is revenue and not a unit shipped.
                expression: 'SUM(f.quantity * f.sign) FILTER (WHERE '.InvoiceItem::physicalQuantityPredicate().')',
                // The companions carry the same predicate, because one of them is a second
                // reading of this very figure: `uom_converted` replaces the value outright when
                // a bucket mixes convertible units, and `uom_rows` is the line count the partial
                // case reports. Filtering the sum and not the companions would put the down
                // payment back into the figure on exactly the companies that mix units.
                companions: self::invoiceQuantityCompanions('f.quantity * f.sign', InvoiceItem::physicalQuantityPredicate()),
                joins: self::unitJoins(),
                stateResolver: self::quantityState(),
                drilldown: 'invoices',
                unit: 'uom',
            ),
            new MetricDefinition(
                id: 'returned_qty',
                label: 'Credit-noted quantity',
                labelAr: 'الكمية على إشعارات الدائن',
                description: 'Quantity on posted credit notes alone, without down payments. The money side of a return — for the goods that physically came back, see returned goods quantity.',
                descriptionAr: 'الكمية على إشعارات الدائن المرحَّلة وحدها، دون الدفعات المقدَّمة. وهي الجانب المالي للارتجاع؛ أما البضاعة التي عادت فعلياً فانظر كمية البضاعة المرتجعة.',
                source: FactSource::INVOICE_LINES,
                valueType: ValueType::QUANTITY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW,
                group: 'quantity',
                expression: 'SUM(f.quantity) FILTER (WHERE f.move_type = \'out_refund\' AND '.InvoiceItem::physicalQuantityPredicate().')',
                companions: self::invoiceQuantityCompanions('f.quantity', 'f.move_type = \'out_refund\' AND '.InvoiceItem::physicalQuantityPredicate()),
                joins: self::unitJoins(),
                stateResolver: self::quantityState(),
                higherIsBetter: false,
                drilldown: 'invoices',
                unit: 'uom',
            ),
            new MetricDefinition(
                id: 'returned_value',
                label: 'Credit-noted value',
                labelAr: 'قيمة إشعارات الدائن',
                description: 'Net value on posted credit notes alone — what was refunded, which is not always goods coming back and not always all of them.',
                descriptionAr: 'صافي القيمة على إشعارات الدائن المرحَّلة وحدها، أي ما جرى ردّه؛ وليس كل ردّ بضاعةً عائدة ولا يشمل بالضرورة كل العائد.',
                source: FactSource::INVOICE_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW,
                taxBasis: 'net',
                group: 'finance',
                expression: 'SUM(f.price_subtotal) FILTER (WHERE f.move_type = \'out_refund\')',
                higherIsBetter: false,
                drilldown: 'invoices',
            ),
            new MetricDefinition(
                id: 'invoiced_revenue_gross_of_returns',
                label: 'Invoiced revenue before returns',
                labelAr: 'الإيراد المفوتر قبل المرتجعات',
                description: 'Net invoiced value on invoices alone, before credit notes are subtracted — the denominator of the return rate.',
                descriptionAr: 'صافي القيمة المفوترة على الفواتير وحدها قبل طرح إشعارات الدائن، وهو مقام نسبة الارتجاع.',
                source: FactSource::INVOICE_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW,
                taxBasis: 'net',
                group: 'finance',
                expression: 'SUM(f.price_subtotal) FILTER (WHERE f.move_type <> \'out_refund\')',
                drilldown: 'invoices',
            ),
            new MetricDefinition(
                id: 'return_rate',
                label: 'Credit-note rate',
                labelAr: 'نسبة إشعارات الدائن',
                description: 'Credit-note value as a percentage of invoiced value before credit notes.',
                descriptionAr: 'قيمة إشعارات الدائن كنسبة من القيمة المفوترة قبل خصمها.',
                source: FactSource::INVOICE_LINES,
                valueType: ValueType::PERCENT,
                aggregation: Aggregation::RATIO,
                permission: Permissions::FINANCE_VIEW,
                taxBasis: 'net',
                group: 'finance',
                ratio: ['numerator' => 'returned_value', 'denominator' => 'invoiced_revenue_gross_of_returns', 'scale' => 100],
                higherIsBetter: false,
                drilldown: 'invoices',
            ),
            new MetricDefinition(
                id: 'invoice_count',
                label: 'Invoices',
                labelAr: 'عدد الفواتير',
                description: 'The number of posted customer invoices and credit notes.',
                descriptionAr: 'عدد فواتير العملاء وإشعارات الدائن المرحَّلة.',
                source: FactSource::INVOICES,
                valueType: ValueType::COUNT,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW,
                group: 'finance',
                expression: 'COUNT(*)',
                drilldown: 'invoices',
            ),
            new MetricDefinition(
                id: 'invoiced_total',
                label: 'Invoiced total',
                labelAr: 'إجمالي الفواتير',
                description: 'Net invoiced value at document level, signed so credit notes reduce it.',
                descriptionAr: 'صافي القيمة المفوترة على مستوى المستند، موقَّعة بحيث تخفضها إشعارات الدائن.',
                source: FactSource::INVOICES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW,
                group: 'finance',
                expression: 'SUM(f.amount_untaxed_signed)',
                respondsToTaxSwitch: true,
                taxBasis: 'net',
                drilldown: 'invoices',
            ),
            new MetricDefinition(
                id: 'invoiced_total_incl_tax',
                label: 'Invoiced total including tax',
                labelAr: 'إجمالي الفواتير شاملاً الضريبة',
                description: 'Gross invoiced value at document level, signed so credit notes reduce it.',
                descriptionAr: 'إجمالي القيمة المفوترة على مستوى المستند، موقَّعة بحيث تخفضها إشعارات الدائن.',
                source: FactSource::INVOICES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW,
                group: 'finance',
                expression: 'SUM(f.amount_total_signed)',
                taxBasis: 'gross',
                drilldown: 'invoices',
            ),
            new MetricDefinition(
                id: 'invoice_tax',
                label: 'Recorded invoice tax',
                labelAr: 'ضريبة الفواتير المسجَّلة',
                description: 'Tax recorded on posted customer documents, taken as the difference between the signed gross and signed net so credit-note tax is subtracted rather than added.',
                descriptionAr: 'الضريبة المسجَّلة على مستندات العملاء المرحَّلة، مأخوذة كفرق بين الإجمالي والصافي الموقَّعين حتى تُطرح ضريبة إشعارات الدائن بدل أن تُضاف.',
                source: FactSource::INVOICES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW,
                group: 'tax',
                expression: 'SUM(f.amount_total_signed - f.amount_untaxed_signed)',
                taxBasis: 'tax',
                drilldown: 'invoices',
            ),
            new MetricDefinition(
                id: 'outstanding_balance',
                label: 'Outstanding balance',
                labelAr: 'الرصيد المستحق',
                description: 'What remains unpaid on posted customer documents as they stand now. A balance, not a flow: it is never added across dates.',
                descriptionAr: 'ما تبقى غير مسدَّد على مستندات العملاء المرحَّلة بوضعها الحالي. وهو رصيد لا تدفق، فلا يُجمع أبداً عبر التواريخ.',
                source: FactSource::INVOICES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::SEMI_ADDITIVE,
                permission: Permissions::FINANCE_VIEW_RECEIVABLES,
                taxBasis: 'gross',
                group: 'finance',
                expression: 'SUM(f.amount_residual_signed)',
                higherIsBetter: false,
                drilldown: 'invoices',
            ),
            new MetricDefinition(
                id: 'collection_rate',
                label: 'Collected share of invoiced',
                labelAr: 'نسبة المحصَّل من المفوتر',
                description: 'Invoiced value less what is still outstanding, as a percentage of invoiced value. A cohort figure: it is the share of the period\'s own invoicing settled so far, not the cash collected during the period.',
                descriptionAr: 'القيمة المفوترة ناقص ما زال مستحقاً، كنسبة من القيمة المفوترة. وهو رقم فوج: نسبة ما سُدِّد حتى الآن من فواتير الفترة نفسها، لا النقد المحصَّل خلال الفترة.',
                source: FactSource::INVOICES,
                valueType: ValueType::PERCENT,
                aggregation: Aggregation::RATIO,
                permission: Permissions::FINANCE_VIEW_RECEIVABLES,
                taxBasis: 'gross',
                group: 'finance',
                ratio: ['numerator' => 'settled_amount', 'denominator' => 'invoiced_total_incl_tax', 'scale' => 100],
                drilldown: 'invoices',
            ),
            new MetricDefinition(
                id: 'settled_amount',
                label: 'Settled on invoices',
                labelAr: 'المسدَّد على الفواتير',
                description: 'Gross invoiced value less the amount still outstanding on the same documents, as they stand now. A cohort figure: it belongs to the period the invoices were raised in, not the period the money arrived, and asking again tomorrow gives a larger answer for the same past period.',
                descriptionAr: 'إجمالي القيمة المفوترة ناقص المبلغ الذي لا يزال مستحقاً على المستندات نفسها بوضعها الحالي. وهو رقم فوج: ينتمي إلى الفترة التي صدرت فيها الفواتير لا إلى الفترة التي وصل فيها المال، وسؤاله غداً يعطي رقماً أكبر للفترة الماضية نفسها.',
                source: FactSource::INVOICES,
                valueType: ValueType::MONEY,
                // Additive, and deliberately not semi-additive like `outstanding_balance` above,
                // which is built from the same residual column. The difference is what each one
                // is attributed to. A balance belongs to a date, so adding it across dates counts
                // the same money once per date. This belongs to the *invoice*, and an invoice sits
                // in exactly one bucket however the period is cut, so the parts really do add to
                // the whole — which `MetricAdditivityTest` measures rather than asserts.
                //
                // What it is not is stable: the residual is read as of now, so this month's answer
                // for last March is not last month's answer for last March. That is disclosed in
                // the description above rather than encoded in the class, because there is no
                // aggregation class for "summable but moving" and forbidding the time grain would
                // take away the collection trend, which is a legitimate reading of it.
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW_RECEIVABLES,
                taxBasis: 'gross',
                group: 'finance',
                expression: 'SUM(f.amount_total_signed - f.amount_residual_signed)',
                drilldown: 'invoices',
            ),
            new MetricDefinition(
                id: 'collections',
                label: 'Collected payments',
                labelAr: 'المدفوعات المحصَّلة',
                description: 'Settled inbound customer payments from the payment register, excluding the business\'s own internal transfers between its accounts. The dashboard answers the same question from the ledger instead, under "Cash collected (books)", so a receipt posted straight into a bank journal is counted there and not here, and an unposted payment neither.',
                descriptionAr: 'مدفوعات العملاء الواردة المسوّاة من سجل المدفوعات، باستثناء التحويلات الداخلية للمنشأة بين حساباتها. وتُجيب لوحة المعلومات عن السؤال نفسه من دفتر الأستاذ تحت «المبالغ المحصلة (حسب الدفاتر)»، فيُحتسب هناك الإيصال المقيَّد مباشرة في دفتر البنك ولا يُحتسب هنا، ولا تُحتسب الدفعة غير المرحَّلة في أيٍّ منهما.',
                source: FactSource::PAYMENTS,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW,
                taxBasis: 'gross',
                group: 'finance',
                expression: 'SUM(f.amount)',
                drilldown: 'payments',
            ),
            new MetricDefinition(
                id: 'payment_count',
                label: 'Payments received',
                labelAr: 'عدد المدفوعات',
                description: 'The number of settled inbound customer payments.',
                descriptionAr: 'عدد مدفوعات العملاء الواردة المسوّاة.',
                source: FactSource::PAYMENTS,
                valueType: ValueType::COUNT,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW,
                group: 'finance',
                expression: 'COUNT(*)',
                drilldown: 'payments',
            ),
            new MetricDefinition(
                id: 'average_payment',
                label: 'Average payment',
                labelAr: 'متوسط الدفعة',
                description: 'Collected value divided by the number of payments.',
                descriptionAr: 'القيمة المحصَّلة مقسومة على عدد المدفوعات.',
                source: FactSource::PAYMENTS,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::RATIO,
                permission: Permissions::FINANCE_VIEW,
                taxBasis: 'gross',
                group: 'finance',
                ratio: ['numerator' => 'collections', 'denominator' => 'payment_count'],
                drilldown: 'payments',
            ),
            new MetricDefinition(
                /*
                 * The same figure the dashboard publishes, under the same id, for the same reason
                 * `operating_expenses` below is: so the explorer can cut a total the dashboard can
                 * only ever show whole.
                 *
                 * `FinanceMetrics::ledgerRevenue()` has published this since V2 - credits less
                 * debits on posted income lines, the figure that ties to the trial balance and that
                 * can differ from net invoiced sales when revenue is posted by something other than
                 * a customer invoice. What it cannot do is say what the revenue came from, because
                 * the ledger engine groups by nothing.
                 *
                 * V3 §37 is what turned that into a gap. It asks for budgets by revenue category,
                 * and a budget is a plan beside a measured actual; with no source over income lines
                 * there was nothing to measure, so the revenue-category scope shipped declared and
                 * refused by name. This entry and `FactSource::INCOME_LINES` are what remove the
                 * refusal, and they are the whole of its arithmetic - every decision is in the
                 * source.
                 *
                 * Sharing an id and a label with the ledger engine is what
                 * `MetricBasisLabelTest::the_two_engines_never_label_a_shared_money_figure_the_same_way`
                 * exists to catch, and the exemption granted here is conditional on
                 * `LedgerRevenueBreakdownQueryTest::both_engines_answer_the_same_total_for_the_same_lines`.
                 * The figure is shared, so the label is: a second wording for one number would
                 * invent a distinction an owner would then go looking for.
                 */
                id: 'ledger_revenue',
                label: 'Revenue in the ledger',
                labelAr: 'الإيراد في دفتر الأستاذ',
                description: 'Credits less debits on posted journal lines over income accounts. The same figure the dashboard publishes, which this can group by account and by revenue category.',
                descriptionAr: 'الدائن ناقص المدين على بنود القيود المرحَّلة في حسابات الإيراد. وهو الرقم نفسه الذي تعرضه اللوحة، ويمكن تقسيمه هنا حسب الحساب وحسب تصنيف الإيراد.',
                source: FactSource::INCOME_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW,
                group: 'finance',
                expression: 'SUM(f.credit - f.debit)',
                higherIsBetter: true,
                // Grouped by account or by category, a row of this opens the postings behind it.
                drilldown: 'ledger-lines',
            ),
            new MetricDefinition(
                /*
                 * The same figure the dashboard publishes, and deliberately the same id.
                 *
                 * The arithmetic is a plain sum because every decision is in the source: posted
                 * lines, expense accounts, cost of revenue excluded, measured on the accounting
                 * date, in the company's own currency. `FactSource::OPERATING_EXPENSE_LINES`
                 * states each of those and why.
                 *
                 * `KpiDefinitions::operating_expenses` has shown this total since V2, computed by
                 * `FinanceMetrics::operatingExpenses()` from these same posted lines with the same
                 * cost-of-revenue exclusion. What the dashboard cannot do is cut it: the ledger
                 * engine groups by nothing, so an owner could see what was spent and never what it
                 * was spent on. This entry exists so the explorer can group it — by account, by
                 * company, by month — and for no other reason.
                 *
                 * Two engines publishing one money id is what
                 * `MetricBasisLabelTest::the_two_engines_never_label_a_shared_money_figure_the_same_way`
                 * exists to catch, and the exemption it grants this id is conditional on
                 * `ExpenseBreakdownQueryTest::both_engines_answer_the_same_total_for_the_same_lines`,
                 * which asserts on real posted lines that the two agree to the last fils. The
                 * label is shared because the figure is shared: a second wording for one number
                 * would invent a distinction that does not exist, which is the error this registry
                 * has had to undo twice elsewhere. What makes that safe is the test, not the
                 * wording.
                 *
                 * Not built from supplier bills, which would have been the obvious source and the
                 * wrong one. A bill is dated when it arrived and a journal line when it was
                 * posted, `InvoiceLineMapper` drops every bill line that carries no product —
                 * which is rent, utilities and professional fees — and an expense with no bill at
                 * all, a bank charge or a payroll journal, has a line and nothing to read it from.
                 */
                id: 'operating_expenses',
                label: 'Operating expenses',
                labelAr: 'المصروفات التشغيلية',
                description: 'Debits less credits on posted journal lines over expense accounts, excluding cost of revenue and whatever is of a kind not known. The same figure the dashboard publishes, which this can group by account.',
                descriptionAr: 'المدين ناقص الدائن على بنود القيود المرحَّلة في حسابات المصروفات، باستثناء تكلفة الإيراد وكل ما لم يُعرف صنفه. وهو الرقم نفسه الذي تعرضه اللوحة، ويمكن تقسيمه هنا حسب الحساب.',
                source: FactSource::OPERATING_EXPENSE_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW_EXPENSES,
                group: 'finance',
                expression: 'SUM(f.debit - f.credit) FILTER (WHERE '.AccountingEntryLine::kindSql('f').' IS NOT NULL)',
                companions: ExpenseBasis::columns(),
                stateResolver: self::expenseState(),
                higherIsBetter: false,
                // Grouped by account, a row of this opens the postings behind it. That list did
                // not exist when this metric was written — the ledger was served as figures and
                // not as records — and `ledger-lines` is it.
                drilldown: 'ledger-lines',
            ),
            /*
             * What the figures of a known kind stand short of, as a figure. It is a known amount of an
             * unknown kind, so it is not an estimate, and it is offered by account: that is the list of
             * accounts somebody has to say something about.
             */
            new MetricDefinition(
                id: ExpenseBasis::AMOUNT,
                label: 'Expenses of a kind not known',
                labelAr: 'مصروفات غير معروفة الصنف',
                description: 'Debits less credits on posted journal lines over expense accounts whose kind Odoo does not say and nobody here has had approved. They are taken off the net profit and are in no figure of a known kind, so they stand beside the operating expenses.',
                descriptionAr: 'المدين ناقص الدائن على بنود القيود المرحَّلة في حسابات مصروفات لا يذكر أودو صنفها ولم يُعتمد لها صنف هنا. وهي مطروحة من صافي الربح وليست في أي رقم من صنف معروف، فتأتي إلى جانب المصروفات التشغيلية.',
                source: FactSource::OPERATING_EXPENSE_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW_EXPENSES,
                group: 'finance',
                expression: 'SUM(f.debit - f.credit) FILTER (WHERE '.AccountingEntryLine::kindSql('f').' IS NULL)',
                higherIsBetter: false,
                drilldown: 'ledger-lines',
            ),
            /*
             * The figure `FinanceMetrics::operatingProfit()` states, on the same lines and under the
             * same rules: income, less the cost of what was sold, less the operating expenses, each as
             * far as its kind is known. Without a cost of sales there is no gross profit to start from.
             */
            new MetricDefinition(
                id: 'operating_profit',
                label: 'Operating profit (books)',
                labelAr: 'الربح التشغيلي (حسب الدفاتر)',
                description: 'Gross profit less operating expenses, from posted journal lines on their accounting date. An expense of a kind not known is not taken off it: how much there is stands beside the figure, which is an estimate while there is any.',
                descriptionAr: 'إجمالي الربح ناقص المصروفات التشغيلية، من بنود القيود المرحَّلة بتاريخها المحاسبي. ولا يُطرح منه مصروف غير معروف الصنف: يُذكر مبلغه إلى جانب الرقم، والرقم تقديري ما دام موجوداً.',
                source: FactSource::RESULT_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW_PROFIT,
                group: 'finance',
                expression: "SUM(f.credit - f.debit) FILTER (WHERE f.internal_group = 'income' OR ".AccountingEntryLine::kindSql('f').' IS NOT NULL)',
                companions: ['cost_postings' => 'COUNT(*) FILTER (WHERE '.AccountingEntryLine::kindSql('f')." IN ('".implode("', '", AccountingEntryLine::COGS_TYPES)."'))", ...self::companiesCosted(), ...ExpenseBasis::columns()],
                stateResolver: static fn (Metric $metric, array $companions, MetricContext $context): Metric => match (true) {
                    ! $context->can(Permissions::FINANCE_VIEW_EXPENSES) => Metric::unavailable(Unavailable::NOT_PERMITTED),
                    (int) ($companions['cost_postings'] ?? 0) > 0 => GoodsWithoutCost::weigh(ExpenseBasis::decide($metric, $companions), self::uncosted($companions), $context),
                    (int) ($companions[ExpenseBasis::UNKNOWN] ?? 0) > 0 => Metric::missing(
                        Unavailable::ACCOUNTS_NOT_CLASSIFIED,
                        'No entry of this period is known to be the cost of what was sold, and the kind of expense is not known for some of the others.',
                        'لا يُعرف في هذه الفترة قيد لتكلفة ما بيع، وصنف المصروف غير معروف في بعض القيود الأخرى.',
                    ),
                    default => Metric::unavailable(
                        Unavailable::NO_COST_BASIS,
                        'No cost-of-revenue entries were posted in this period.',
                        detailAr: 'لم تُرحَّل في هذه الفترة أي قيود لتكلفة الإيراد.',
                    ),
                },
                drilldown: 'ledger-lines',
            ),
            /*
             * §26 asks that capital expenditure be distinguished from operating expense, and the
             * honest answer to that is not a third expense figure: capital expenditure is not in
             * the expense figure at all. Odoo books the purchase of an asset to a fixed-asset
             * account, which is `internal_group = 'asset'` and therefore outside this source
             * entirely. What reaches the expense figure is the DEPRECIATION of it, spread over the
             * asset's life, and Odoo gives that an account type of its own.
             *
             * So the distinction worth drawing here is the one an owner actually asks for when they
             * ask what running the business cost: depreciation is a real expense and not a payment,
             * and a month with a large one did not spend that money that month. The two figures
             * below say which is which, and both still add to `operating_expenses`, so a reader
             * comparing all three finds them consistent rather than finding a third opinion.
             */
            new MetricDefinition(
                id: 'depreciation_expense',
                label: 'Depreciation',
                labelAr: 'الإهلاك',
                description: 'Debits less credits on posted journal lines over depreciation accounts — the periodic charge against assets already bought, not money spent in this period. Odoo types these accounts itself; where it does not, one counts once its kind has been approved here.',
                descriptionAr: 'المدين ناقص الدائن على بنود القيود المرحَّلة في حسابات الإهلاك، أي العبء الدوري على أصول اشتُريت من قبل، لا مالاً أُنفق في هذه الفترة. وأودو يصنّف هذه الحسابات بنفسه، وما لا يصنّفه يُحتسب متى اعتُمد صنفه هنا.',
                source: FactSource::OPERATING_EXPENSE_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW_EXPENSES,
                group: 'finance',
                expression: 'SUM(f.debit - f.credit) FILTER (WHERE '.AccountingEntryLine::kindSql('f')." = 'expense_depreciation')",
                companions: ExpenseBasis::columns(),
                stateResolver: self::expenseState(),
                higherIsBetter: false,
                drilldown: 'ledger-lines',
            ),
            new MetricDefinition(
                id: 'cash_operating_expenses',
                label: 'Operating expenses excluding depreciation',
                labelAr: 'المصروفات التشغيلية باستثناء الإهلاك',
                description: 'Operating expenses with the depreciation charge taken out — what running the business actually cost in this period, as opposed to what it was charged. Not a cash-flow figure: an expense posted this month may be paid next month, and this says nothing about when it was settled.',
                descriptionAr: 'المصروفات التشغيلية بعد استبعاد عبء الإهلاك، أي ما كلّفه تشغيل العمل فعلاً في هذه الفترة لا ما حُمِّل عليه. وليست رقم تدفق نقدي: فالمصروف المرحَّل هذا الشهر قد يُسدَّد في الشهر التالي، ولا يقول هذا الرقم شيئاً عن موعد سداده.',
                source: FactSource::OPERATING_EXPENSE_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW_EXPENSES,
                group: 'finance',
                // An expense of no known kind is in neither half of the operating expenses, as it is
                // not in the whole: a null answers no comparison.
                expression: 'SUM(f.debit - f.credit) FILTER (WHERE '.AccountingEntryLine::kindSql('f')." <> 'expense_depreciation')",
                companions: ExpenseBasis::columns(),
                stateResolver: self::expenseState(),
                higherIsBetter: false,
                drilldown: 'ledger-lines',
            ),
            /*
             * §26's expense-to-revenue ratio, and the one thing it needs said out loud.
             *
             * The numerator is posted journal lines on expense accounts; the denominator is posted
             * customer invoice lines. Both are the same book — an Odoo invoice IS a journal entry —
             * but they are read through different tables and measured on different columns: the
             * expense on the bookkeeper's accounting date, the revenue on the invoice date. They
             * agree for most documents and not for all, so the description says so rather than
             * leaving a reader to discover it from a ratio that moves at a month end.
             *
             * `inventory_turnover` is the precedent for a ratio spanning two sources and for being
             * explicit about what that costs; the engine has merged sources by dimension key since
             * then. It needs both permissions, which `MetricRegistry::readableBy()` already
             * enforces by checking a derived figure's components.
             */
            new MetricDefinition(
                id: 'expense_to_revenue',
                label: 'Operating expenses as a share of invoiced revenue',
                labelAr: 'المصروفات التشغيلية كنسبة من الإيراد المفوتر',
                description: 'Operating expenses over invoiced revenue, as a percentage. Numerator and denominator are read from the same book through different tables, and on different dates — the expense on its accounting date and the revenue on its invoice date — so a document straddling a month end can sit on one side of the ratio and not the other.',
                descriptionAr: 'المصروفات التشغيلية مقسومة على الإيراد المفوتر كنسبة مئوية. البسط والمقام من الدفتر نفسه لكن عبر جدولين وبتاريخين مختلفين: المصروف بتاريخه المحاسبي والإيراد بتاريخ الفاتورة، فقد يقع مستند عند مفصل الشهر في أحد طرفي النسبة دون الآخر.',
                source: FactSource::OPERATING_EXPENSE_LINES,
                valueType: ValueType::PERCENT,
                aggregation: Aggregation::RATIO,
                permission: Permissions::FINANCE_VIEW_EXPENSES,
                group: 'finance',
                ratio: ['numerator' => 'operating_expenses', 'denominator' => 'invoiced_revenue', 'scale' => 100],
                higherIsBetter: false,
            ),
            new MetricDefinition(
                id: 'expense_entry_count',
                label: 'Expense postings',
                labelAr: 'قيود المصروفات',
                description: 'How many journal lines make up the expense figure. A total spread over three postings and one spread over three hundred are different things to check.',
                descriptionAr: 'عدد بنود القيود التي يتكوَّن منها رقم المصروفات. فالإجمالي الموزَّع على ثلاثة قيود يختلف عن الموزَّع على ثلاثمائة حين تُراجَع الأرقام.',
                source: FactSource::OPERATING_EXPENSE_LINES,
                valueType: ValueType::COUNT,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW_EXPENSES,
                group: 'finance',
                expression: 'COUNT(*) FILTER (WHERE '.AccountingEntryLine::kindSql('f').' IS NOT NULL)',
                companions: ExpenseBasis::columns(),
                stateResolver: self::expenseState(),
                drilldown: 'ledger-lines',
            ),
            new MetricDefinition(
                id: 'stock_quantity',
                label: 'Stock on hand',
                labelAr: 'المخزون الموجود فعلياً',
                description: 'Quantity held in internal stock locations as the last sync recorded it. A snapshot: it is never added across dates, and it does not respond to the date range.',
                descriptionAr: 'الكمية الموجودة في مواقع التخزين الداخلية كما سجَّلتها آخر مزامنة. لقطة لحظية: لا تُجمع عبر التواريخ ولا تتأثر بنطاق التاريخ.',
                source: FactSource::INVENTORY,
                valueType: ValueType::QUANTITY,
                aggregation: Aggregation::SEMI_ADDITIVE,
                permission: Permissions::INVENTORY_VIEW,
                group: 'inventory',
                expression: 'SUM(f.quantity)',
                companions: self::unitCompanions('f.quantity'),
                joins: self::unitJoins('product'),
                stateResolver: self::unitState(),
                drilldown: 'stock',
                unit: 'uom',
            ),
            new MetricDefinition(
                id: 'available_quantity',
                label: 'Available to sell',
                labelAr: 'المتاح للبيع',
                description: 'Stock on hand less what is reserved against orders, as the last sync recorded it.',
                descriptionAr: 'المخزون الموجود فعلياً ناقص المحجوز مقابل الطلبات، كما سجَّلته آخر مزامنة.',
                source: FactSource::INVENTORY,
                valueType: ValueType::QUANTITY,
                aggregation: Aggregation::SEMI_ADDITIVE,
                permission: Permissions::INVENTORY_VIEW,
                group: 'inventory',
                expression: 'SUM(f.available_quantity)',
                companions: self::unitCompanions('f.available_quantity'),
                joins: self::unitJoins('product'),
                stateResolver: self::unitState(),
                drilldown: 'stock',
                unit: 'uom',
            ),
            new MetricDefinition(
                id: 'reserved_quantity',
                label: 'Reserved',
                labelAr: 'المحجوز',
                description: 'Stock reserved against orders, as the last sync recorded it.',
                descriptionAr: 'المخزون المحجوز مقابل الطلبات، كما سجَّلته آخر مزامنة.',
                source: FactSource::INVENTORY,
                valueType: ValueType::QUANTITY,
                aggregation: Aggregation::SEMI_ADDITIVE,
                permission: Permissions::INVENTORY_VIEW,
                group: 'inventory',
                expression: 'SUM(f.reserved_quantity)',
                companions: self::unitCompanions('f.reserved_quantity'),
                joins: self::unitJoins('product'),
                stateResolver: self::unitState(),
                drilldown: 'stock',
                unit: 'uom',
            ),
            new MetricDefinition(
                id: 'inventory_value',
                label: 'Inventory value',
                labelAr: 'قيمة المخزون',
                description: 'The value Odoo records against stock held in internal locations, where it records one at all. A snapshot, never added across dates.',
                descriptionAr: 'القيمة التي يسجلها أودو مقابل المخزون في المواقع الداخلية، حيثما سجَّل قيمة أصلاً. لقطة لحظية لا تُجمع عبر التواريخ.',
                source: FactSource::INVENTORY,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::SEMI_ADDITIVE,
                permission: Permissions::INVENTORY_VIEW_VALUATION,
                group: 'inventory',
                expression: 'SUM(f.value)',
                companions: ['valued_rows' => 'COUNT(f.value)', 'unvalued_rows' => 'COUNT(*) - COUNT(f.value)'],
                stateResolver: self::valuationState(),
                // The one money column in this mirror that is nullable: `inventory_balances.value`
                // is written only where Odoo exposes valuation. A null sum over quants that exist
                // is therefore stock whose worth the platform does not hold, not stock worth
                // nothing — see `MetricDefinition::$nullableMeasure`.
                nullableMeasure: true,
                drilldown: 'stock',
            ),
            new MetricDefinition(
                id: 'inventory_turnover',
                label: 'Stock turns (against closing stock)',
                labelAr: 'معدل دوران المخزون (مقابل مخزون الإقفال)',
                description: 'Cost of sales over the period divided by the value of stock on hand now. Deliberately not the accounting ratio, which divides by AVERAGE stock over the period: this mirror holds one current snapshot of stock and no history of it, so the only honest denominator is the stock there is. Reads high for a period whose stock was run down, and low for one that ended overstocked. The two halves are read on DIFFERENT cost bases: the numerator is the cost stamped on each sales line when it was invoiced, and the denominator is Odoo\'s current stock valuation. While a product\'s cost basis is stable the two agree and the ratio is comparable over time; after a revaluation or a standard-price change they do not, and a movement in the ratio can be a movement in the cost basis rather than in the stock.',
                descriptionAr: 'تكلفة المبيعات خلال الفترة مقسومة على قيمة المخزون المتاح الآن. وهي عمداً ليست النسبة المحاسبية التي تقسم على متوسط المخزون خلال الفترة: فالنسخة المحلية تحتفظ بلقطة واحدة حالية للمخزون دون تاريخه، والمقام الأمين الوحيد هو المخزون الموجود. ترتفع في فترة استُنفد فيها المخزون، وتنخفض في فترة انتهت بمخزون فائض. ويُقرأ طرفا النسبة على أساسَي تكلفة مختلفين: البسط هو التكلفة المثبتة على بند البيع حين فُوتر، والمقام هو تقييم أودو الحالي للمخزون. وما دام أساس تكلفة المنتج ثابتاً يتطابق الطرفان وتصلح النسبة للمقارنة عبر الزمن؛ وبعد إعادة تقييم أو تغيير السعر المعياري لا يتطابقان، وقد يكون تحرّك النسبة تحرّكاً في أساس التكلفة لا في المخزون.',
                source: FactSource::INVENTORY,
                valueType: ValueType::DECIMAL,
                aggregation: Aggregation::RATIO,
                permission: Permissions::INVENTORY_VIEW_VALUATION,
                group: 'inventory',
                ratio: ['numerator' => 'cost_of_sales', 'denominator' => 'inventory_value'],
                drilldown: 'stock',
            ),
            new MetricDefinition(
                id: 'stock_cover_days',
                label: 'Days of stock at this period\'s rate',
                labelAr: 'أيام تغطية المخزون بمعدل هذه الفترة',
                description: 'How long the stock on hand would last if it kept going out at the rate this period consumed it: stock value times the days in the period, divided by the period\'s cost of sales. A rate, not a forecast — it assumes the next days look like the ones measured, and says nothing about seasonality or what is already on order. The two halves are read on DIFFERENT cost bases: the numerator is the cost stamped on each sales line when it was invoiced, and the denominator is Odoo\'s current stock valuation. While a product\'s cost basis is stable the two agree and the ratio is comparable over time; after a revaluation or a standard-price change they do not, and a movement in the ratio can be a movement in the cost basis rather than in the stock.',
                descriptionAr: 'كم تكفي البضاعة المتاحة لو استمر صرفها بالمعدل الذي استهلكته هذه الفترة: قيمة المخزون مضروبة بعدد أيام الفترة، مقسومة على تكلفة المبيعات فيها. وهو معدل لا تنبؤ — يفترض أن الأيام القادمة كالأيام المقيسة، ولا يقول شيئاً عن الموسمية ولا عما هو مطلوب أصلاً. ويُقرأ طرفا النسبة على أساسَي تكلفة مختلفين: البسط هو التكلفة المثبتة على بند البيع حين فُوتر، والمقام هو تقييم أودو الحالي للمخزون. وما دام أساس تكلفة المنتج ثابتاً يتطابق الطرفان وتصلح النسبة للمقارنة عبر الزمن؛ وبعد إعادة تقييم أو تغيير السعر المعياري لا يتطابقان، وقد يكون تحرّك النسبة تحرّكاً في أساس التكلفة لا في المخزون.',
                source: FactSource::INVENTORY,
                valueType: ValueType::DECIMAL,
                aggregation: Aggregation::RATIO,
                permission: Permissions::INVENTORY_VIEW_VALUATION,
                group: 'inventory',
                ratio: [
                    'numerator' => 'inventory_value',
                    'denominator' => 'cost_of_sales',
                    'scale' => MetricDefinition::SCALE_DAYS,
                ],
                drilldown: 'stock',
            ),
            new MetricDefinition(
                id: 'expired_quantity',
                label: 'Stock past its expiry date',
                labelAr: 'المخزون المنتهية صلاحيته',
                description: 'Quantity still on hand in internal locations whose lot expired before today. A snapshot, like the rest of the stock figures. Stock the lot of which carries no expiry date is not counted as expired, because no date is not a date in the past.',
                descriptionAr: 'الكمية التي ما تزال في المواقع الداخلية وقد انتهت صلاحية دفعتها قبل اليوم. لقطة لحظية كبقية أرقام المخزون. والمخزون الذي لا تحمل دفعته تاريخ انتهاء لا يُحتسب منتهياً، لأن غياب التاريخ ليس تاريخاً في الماضي.',
                source: FactSource::INVENTORY,
                valueType: ValueType::QUANTITY,
                aggregation: Aggregation::SEMI_ADDITIVE,
                permission: Permissions::INVENTORY_VIEW,
                group: 'inventory',
                expression: "SUM(f.quantity) FILTER (WHERE {$expired})",
                // The unit companions are filtered the same way, or a warehouse holding one
                // expired box among a thousand loose units would report the expired box in a
                // unit nothing expired was measured in.
                companions: self::unitCompanions('f.quantity', $expired),
                joins: [
                    ...self::unitJoins('product'),
                    ['alias' => 'dim_lot', 'sql' => 'left join inventory_lots as dim_lot on dim_lot.id = f.inventory_lot_id'],
                ],
                stateResolver: self::unitState(),
                higherIsBetter: false,
                drilldown: 'stock',
                unit: 'uom',
            ),

            /*
             * Recurring revenue, read from the subscriptions Odoo records — V3 §17.
             *
             * Four decisions sit under these five figures, and each one is a decision not to
             * produce a number that would look fine and mean nothing.
             *
             * **The amount is Odoo's own.** `recurring_monthly` is what Odoo computes a
             * subscription to be worth per month, and it is read rather than derived. The
             * alternative — dividing the order's untaxed total by its billing cycle — is wrong
             * whenever a subscription order also carries a one-off line, and this mirror cannot
             * tell a recurring line from a one-off one. §17 forbids inferring subscriptions from
             * repeated invoices; inferring the *amount* from an order total is the same mistake
             * one level down.
             *
             * **A database that records no amount says so.** `recurring_monthly` arrives with
             * Odoo's subscription module, and a deployment can have the subscriptions without the
             * field. `$recurringState` reports that as unavailable, naming how many subscriptions
             * carry no amount, rather than summing the ones that do and calling it the total.
             *
             * **Only a running subscription is billing.** `SubscriptionState` holds that judgement
             * and the reasoning for every state it excludes. A paused contract counts in
             * `active_subscriptions` and not in `recurring_revenue`, because those are different
             * questions.
             *
             * **These are snapshots.** The mirror holds each subscription's current state and no
             * history of it, so there is no honest answer to "what was MRR in March" and none is
             * offered. Expansion, contraction, revenue churn and a retention rate all need that
             * history and are therefore absent rather than approximated — `docs/v3/SUBSCRIPTION_SOURCE.md`
             * records which, and why, where an owner can read it.
             */
            new MetricDefinition(
                id: 'recurring_revenue',
                label: 'Monthly recurring revenue',
                labelAr: 'الإيراد الشهري المتكرر',
                description: 'What the running subscriptions are contracted to bill each month, as Odoo itself computes it. Contracted, not invoiced and not collected. A snapshot of how things stand: the mirror keeps no history of what a subscription was worth, so this figure cannot be asked about a past period. Subscriptions that are paused, ended, renewed into a successor, or still a quotation are excluded.',
                descriptionAr: 'ما تلتزم الاشتراكات الجارية بفوترته شهرياً، كما يحسبه أودو نفسه. مبلغ متعاقَد عليه، لا مفوتر ولا محصَّل. لقطة للوضع القائم: لا تحتفظ النسخة المحلية بتاريخ قيمة الاشتراك، لذلك لا يمكن سؤال هذا الرقم عن فترة ماضية. وتُستبعد الاشتراكات الموقوفة والمنتهية والمجدَّدة إلى اشتراك لاحق وتلك التي ما تزال عرض سعر.',
                source: FactSource::SUBSCRIPTIONS,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::SEMI_ADDITIVE,
                permission: Permissions::SALES_VIEW_SUBSCRIPTIONS,
                group: 'subscriptions',
                expression: "SUM(f.recurring_monthly) FILTER (WHERE {$billing})",
                companions: $recurringCompanions,
                stateResolver: $recurringState,
                taxBasis: 'net',
                drilldown: 'subscriptions',
            ),
            new MetricDefinition(
                id: 'annual_recurring_revenue',
                label: 'Annual recurring revenue',
                labelAr: 'الإيراد السنوي المتكرر',
                description: 'Twelve months of the monthly recurring revenue beside it. The annualised monthly figure, which is the definition recurring revenue is normally quoted on: a subscription billed 1,200 once a year and one billed 100 every month are the same annual recurring revenue. Not the amount billed in any calendar year, and not a forecast.',
                descriptionAr: 'اثنا عشر شهراً من الإيراد الشهري المتكرر المجاور له. وهو الرقم الشهري مُسنوَياً، وهو التعريف المعتاد للإيراد المتكرر: اشتراك قيمته 1200 يُفوتر مرة واحدة في السنة، وآخر قيمته 100 يُفوتر كل شهر، لهما الإيراد السنوي المتكرر نفسه. وليس المبلغ المفوتر في سنة تقويمية، وليس توقّعاً.',
                source: FactSource::SUBSCRIPTIONS,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::SEMI_ADDITIVE,
                permission: Permissions::SALES_VIEW_SUBSCRIPTIONS,
                group: 'subscriptions',
                expression: "SUM(f.recurring_monthly) FILTER (WHERE {$billing}) * 12",
                companions: $recurringCompanions,
                stateResolver: $recurringState,
                taxBasis: 'net',
                drilldown: 'subscriptions',
            ),
            new MetricDefinition(
                id: 'active_subscriptions',
                label: 'Live subscriptions',
                labelAr: 'الاشتراكات القائمة',
                description: 'How many subscriptions are live — running or paused. Wider than the revenue figures on purpose: a paused contract is still a subscription and is billing nothing, so it is counted here and not there. A snapshot.',
                descriptionAr: 'عدد الاشتراكات القائمة — الجارية والموقوفة مؤقتاً. وهو أوسع عمداً من أرقام الإيراد: العقد الموقوف مؤقتاً يظل اشتراكاً ولا يُفوتر شيئاً، فيُحتسب هنا لا هناك. لقطة لحظية.',
                source: FactSource::SUBSCRIPTIONS,
                valueType: ValueType::COUNT,
                aggregation: Aggregation::SEMI_ADDITIVE,
                permission: Permissions::SALES_VIEW_SUBSCRIPTIONS,
                group: 'subscriptions',
                expression: "COUNT(*) FILTER (WHERE {$live})",
                drilldown: 'subscriptions',
            ),
            new MetricDefinition(
                id: 'subscribed_customers',
                label: 'Customers on a subscription',
                labelAr: 'العملاء المشتركون',
                description: 'How many different customers hold a live subscription, keyed on the Odoo commercial partner so a company ordering through two site contacts is one customer. A snapshot.',
                descriptionAr: 'عدد العملاء المختلفين الذين يملكون اشتراكاً قائماً، بالاعتماد على الشريك التجاري في أودو حتى تُحتسب الشركة التي تطلب عبر عنوانَي تسليم عميلاً واحداً. لقطة لحظية.',
                source: FactSource::SUBSCRIPTIONS,
                valueType: ValueType::COUNT,
                aggregation: Aggregation::NON_ADDITIVE,
                permission: Permissions::SALES_VIEW_CUSTOMERS,
                group: 'subscriptions',
                // The pair — see `customer_count`. Keyed on the commercial id alone this read 1 over
                // two accounts' subscriptions, which made `revenue_per_subscribed_customer`
                // exactly twice the truth: KWD 110.000 where each customer paid 55.000. ARPA is
                // the figure a subscription business prices on.
                expression: 'COUNT(DISTINCT (f.odoo_connection_id, coalesce(f.commercial_partner_odoo_id, f.partner_odoo_id)))'
                    ." FILTER (WHERE {$live} AND coalesce(f.commercial_partner_odoo_id, f.partner_odoo_id) IS NOT NULL)",
                drilldown: 'subscriptions',
            ),
            /*
             * The denominator ARPA does NOT use, published so the difference is on the screen.
             *
             * **The owner's decision of 2026-12-19**, on the board's recommendation, settling
             * `arpa-numerator-and-denominator-span-different-populations`.
             * `revenue_per_subscribed_customer` divides a BILLING numerator by a LIVE denominator,
             * which is a deliberate convention: a paused contract is still a subscription and
             * bills nothing, so its customer is counted among the subscribers and contributes
             * nothing to the revenue, and ARPA is depressed by their share. The convention is
             * named in the ratio's own description and in both of the figures beside it.
             *
             * What the owner was asked was not whether to change the ratio — they were asked
             * nothing of the sort and the ratio is unchanged — but whether the gap should be
             * visible beside the figure rather than only in a description a reader may not open.
             * It should. This is `subscribed_customers`' expression with the BILLING predicate in
             * place of LIVE, so the two read side by side and the paused-only share is the
             * difference between them. A reader who wants revenue over billing customers can do
             * that division themselves and see that it is a different figure; a reader who does
             * not now at least knows the two populations are not the same size.
             *
             * Keyed on the connection and the commercial partner together, for the reason
             * `subscribed_customers` records: two Odoo accounts number their partners from 1.
             */
            new MetricDefinition(
                id: 'billing_customers',
                label: 'Customers billing a subscription',
                labelAr: 'العملاء الذين تُفوتَر اشتراكاتهم',
                description: 'How many different customers hold a subscription that is actually billing, keyed on the Odoo commercial partner. Narrower than the customers on a subscription beside it, by exactly the customers whose every contract is paused: a paused contract is still a subscription and bills nothing. The pair is published so that gap is visible, because monthly revenue per subscribed customer divides the billing revenue by the wider of the two. A snapshot.',
                descriptionAr: 'عدد العملاء المختلفين الذين يملكون اشتراكاً يُفوتر فعلاً، بالاعتماد على الشريك التجاري في أودو. وهو أضيق من «العملاء المشتركين» المجاور له بمقدار العملاء الذين أُوقفت كل عقودهم تماماً: فالعقد الموقوف يظل اشتراكاً ولا يُفوتر شيئاً. ويُنشَر الرقمان معاً ليكون هذا الفارق ظاهراً، لأن الإيراد الشهري لكل عميل مشترك يقسم إيراد الفوترة على الأوسع منهما. لقطة لحظية.',
                source: FactSource::SUBSCRIPTIONS,
                valueType: ValueType::COUNT,
                aggregation: Aggregation::NON_ADDITIVE,
                permission: Permissions::SALES_VIEW_CUSTOMERS,
                group: 'subscriptions',
                expression: 'COUNT(DISTINCT (f.odoo_connection_id, coalesce(f.commercial_partner_odoo_id, f.partner_odoo_id)))'
                    ." FILTER (WHERE {$billing} AND coalesce(f.commercial_partner_odoo_id, f.partner_odoo_id) IS NOT NULL)",
                drilldown: 'subscriptions',
            ),
            new MetricDefinition(
                id: 'revenue_per_subscribed_customer',
                label: 'Monthly revenue per subscribed customer',
                labelAr: 'الإيراد الشهري لكل عميل مشترك',
                description: 'Monthly recurring revenue divided by the customers holding a live subscription — ARPA, on the two figures beside it. A customer on two subscriptions counts once, so this is revenue per customer and not per subscription. The live set is wider than the billing one: the customers actually billing are published as a figure of their own, so the share whose every contract is paused is the difference between the two counts and needs no note to be seen.',
                descriptionAr: 'الإيراد الشهري المتكرر مقسوماً على العملاء الذين يملكون اشتراكاً قائماً — متوسط الإيراد لكل حساب، محسوباً من الرقمين المجاورين. العميل صاحب اشتراكين يُحتسب مرة واحدة، فهذا إيراد لكل عميل لا لكل اشتراك. والمجموعة القائمة أوسع من المفوترة: فالعملاء الذين تُفوتَر اشتراكاتهم منشورون رقماً مستقلاً، فيصير نصيب مَن أُوقفت كل عقودهم هو الفرق بين الرقمين بلا حاجة إلى قراءة هذه الملاحظة.',
                source: FactSource::SUBSCRIPTIONS,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::RATIO,
                permission: Permissions::SALES_VIEW_CUSTOMERS,
                group: 'subscriptions',
                ratio: ['numerator' => 'recurring_revenue', 'denominator' => 'subscribed_customers'],
                taxBasis: 'net',
                drilldown: 'subscriptions',
            ),

            /*
             * Tax, read from the lines Odoo posted.
             *
             * Every figure here is a sum of amounts Odoo wrote when it posted a document. No
             * rate is applied to anything, now or historically: the brief forbids it, and it
             * would be wrong anyway, because a rate changes, a fiscal position overrides it,
             * and a document rounds per line or per document by company setting.
             *
             * The money is in the company's own currency, which is the currency a return is
             * filed in. `sign` carries the credit-note direction, so a refund subtracts the
             * tax it reversed exactly once.
             */
            new MetricDefinition(
                id: 'tax_collected',
                label: 'Tax collected',
                labelAr: 'الضريبة المحصَّلة',
                description: 'Tax charged on posted customer documents, net of credit notes. Read from the tax lines Odoo posted; never derived by applying a rate.',
                descriptionAr: 'الضريبة المحتسبة على مستندات العملاء المرحَّلة، صافية من إشعارات الدائن. تُقرأ من السطور الضريبية التي رحَّلها أودو ولا تُشتق بتطبيق نسبة.',
                source: FactSource::TAX_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW_TAX,
                group: 'tax',
                expression: "SUM(CASE WHEN f.move_type IN ('out_invoice','out_refund','out_receipt') THEN f.tax_amount_company * f.sign ELSE 0 END)",
                taxBasis: 'tax',
                drilldown: 'invoices',
            ),
            new MetricDefinition(
                id: 'tax_paid',
                label: 'Tax paid on purchases',
                labelAr: 'الضريبة المدفوعة على المشتريات',
                description: 'Tax charged to the business on posted supplier documents, net of supplier credit notes. Whether it is recoverable is a reporting category the owner assigns, not something Odoo records.',
                descriptionAr: 'الضريبة المحتسبة على المنشأة في مستندات الموردين المرحَّلة، صافية من إشعارات الدائن. وكونها قابلة للاسترداد فئة تقريرية يحدّدها المالك ولا يسجّلها أودو.',
                source: FactSource::TAX_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW_TAX,
                group: 'tax',
                expression: "SUM(CASE WHEN f.move_type IN ('in_invoice','in_refund','in_receipt') THEN f.tax_amount_company * f.sign ELSE 0 END)",
                taxBasis: 'tax',
                drilldown: 'invoices',
            ),
            new MetricDefinition(
                id: 'tax_net',
                label: 'Net tax position',
                labelAr: 'صافي المركز الضريبي',
                description: 'Tax collected less tax paid on purchases, over the period. It is an arithmetic position from the posted lines, not a filed return, and it does not know which input tax a jurisdiction allows to be recovered.',
                descriptionAr: 'الضريبة المحصَّلة ناقص الضريبة المدفوعة على المشتريات خلال الفترة. وهو مركز حسابي من السطور المرحَّلة، لا إقرار ضريبي، ولا يعرف أي ضريبة مدخلات تسمح الجهة باستردادها.',
                source: FactSource::TAX_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW_TAX,
                group: 'tax',
                // Subtracted from the two figures beside it rather than summed in SQL, so the
                // three columns of a tax summary always reconcile. See MetricDefinition.
                expression: '',
                difference: ['minuend' => 'tax_collected', 'subtrahend' => 'tax_paid'],
                taxBasis: 'tax',
                drilldown: 'invoices',
            ),
            /*
             * The base, and then the base of each side separately.
             *
             * A base is only a base of something. Output tax is charged on the customer side
             * and input tax on the supplier side, and a return keeps them in different boxes
             * because adding them answers no question anyone asks: 1,400 of sales plus 500 of
             * purchases is 1,900 of nothing, and the 40 collected over that 1,900 is not a
             * rate that was ever charged.
             *
             * So `taxable_base` stays as the base of whatever the report has already scoped —
             * `tax_by_customer` and `tax_by_supplier` fix the direction, `tax_summary` used to
             * group by it — and a report that can show both sides at once takes the two
             * directional figures instead. `TaxBaseScopeTest` holds the catalogue to that,
             * because this is the sort of mistake that comes back when a report is added.
             */
            new MetricDefinition(
                id: 'taxable_base',
                label: 'Taxable base',
                labelAr: 'الوعاء الخاضع للضريبة',
                description: 'The amount each tax was charged on, as Odoo recorded it on the tax line. It is not the document total: a document can carry several taxes on different bases, and one base can be taxed twice. A tax posted in parts, as one that the buyer owes and recovers is, names its base on every part, and the base counts once. Only meaningful where the report has fixed which side of the ledger it is about, because a customer base and a supplier base do not add.',
                descriptionAr: 'المبلغ الذي احتُسبت عليه كل ضريبة كما سجّله أودو في السطر الضريبي. وهو ليس إجمالي المستند: قد يحمل المستند ضرائب عدّة على أوعية مختلفة، وقد يُحتسب الوعاء الواحد مرتين. والضريبة التي تُرحَّل على أجزاء، كالتي يستحقها المشتري ويستردّها، تذكر وعاءها في كل جزء فيُحتسب مرة واحدة. ولا معنى له إلا في تقرير حدَّد جانب الدفتر الذي يتناوله، فوعاء العملاء ووعاء الموردين لا يُجمعان.',
                source: FactSource::TAX_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW_TAX,
                group: 'tax',
                expression: 'SUM(('.TaxBase::once().') * f.sign)',
                taxBasis: 'net',
                drilldown: 'invoices',
            ),
            new MetricDefinition(
                id: 'taxable_base_collected',
                label: 'Base of tax collected',
                labelAr: 'وعاء الضريبة المحصَّلة',
                description: 'The amount output tax was charged on, from posted customer documents only, net of credit notes. The companion of "Tax collected": divide one by the other and the result is a rate that was actually charged.',
                descriptionAr: 'المبلغ الذي احتُسبت عليه ضريبة المخرجات، من مستندات العملاء المرحَّلة وحدها، صافياً من إشعارات الدائن. وهو قرين «الضريبة المحصَّلة»: قسمة إحداهما على الأخرى تعطي نسبة احتُسبت فعلاً.',
                source: FactSource::TAX_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW_TAX,
                group: 'tax',
                expression: "SUM(CASE WHEN f.move_type IN ('out_invoice','out_refund','out_receipt') THEN (".TaxBase::once().') * f.sign ELSE 0 END)',
                taxBasis: 'net',
                drilldown: 'invoices',
            ),
            new MetricDefinition(
                id: 'taxable_base_paid',
                label: 'Base of tax paid',
                labelAr: 'وعاء الضريبة المدفوعة',
                description: 'The amount input tax was charged on, from posted supplier documents only, net of supplier credit notes. The companion of "Tax paid on purchases".',
                descriptionAr: 'المبلغ الذي احتُسبت عليه ضريبة المدخلات، من مستندات الموردين المرحَّلة وحدها، صافياً من إشعارات الدائن الخاصة بهم. وهو قرين «الضريبة المدفوعة على المشتريات».',
                source: FactSource::TAX_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW_TAX,
                group: 'tax',
                expression: "SUM(CASE WHEN f.move_type IN ('in_invoice','in_refund','in_receipt') THEN (".TaxBase::once().') * f.sign ELSE 0 END)',
                taxBasis: 'net',
                drilldown: 'invoices',
            ),
            new MetricDefinition(
                id: 'tax_line_count',
                label: 'Tax lines',
                labelAr: 'عدد السطور الضريبية',
                description: 'How many tax lines Odoo posted. A document with two taxes posts two, so this counts postings rather than documents.',
                descriptionAr: 'عدد السطور الضريبية التي رحَّلها أودو. المستند الذي يحمل ضريبتين يُرحَّل له سطران، فالعدّ هنا للسطور لا للمستندات.',
                source: FactSource::TAX_LINES,
                valueType: ValueType::COUNT,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::FINANCE_VIEW_TAX,
                group: 'tax',
                expression: 'COUNT(*)',
                drilldown: 'invoices',
            ),

            /*
             * Purchasing — §16's "supplier performance" and "purchasing costs".
             *
             * The records were already mirrored and the engine could not read them: there was no
             * purchase fact source, so a business that buys stock had every figure about selling
             * it and none about acquiring it. These are the acquiring side, and they are
             * deliberately not netted against anything on the selling side: cost of sales is what
             * left the shelf, purchasing cost is what was ordered onto it, and the two answer
             * different questions over different periods.
             *
             * Unit prices agreed with suppliers sit behind their own permission, because they
             * are the one figure here that a salesperson has no business reading.
             */
            new MetricDefinition(
                id: 'purchase_cost',
                label: 'Purchasing cost',
                labelAr: 'تكلفة المشتريات',
                description: 'Value of confirmed purchase order lines, before tax. What the business agreed to pay suppliers in this period — not what was received, invoiced or paid.',
                descriptionAr: 'قيمة بنود أوامر الشراء المؤكدة قبل الضريبة. ما التزمت المنشأة بدفعه للموردين في هذه الفترة — لا ما استُلم أو فُوتر أو دُفع.',
                source: FactSource::PURCHASE_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::PURCHASES_VIEW,
                group: 'purchasing',
                expression: 'SUM(f.price_subtotal)',
                taxBasis: 'net',
                respondsToTaxSwitch: true,
                // A rising purchasing cost is not good news on its own, and the default said it
                // was. `cost_of_sales` and the expense figures have always been marked this way;
                // these three were left at the default, which `Delta` then read as a deliberate
                // statement and published as a green arrow on a 40% rise in what suppliers are
                // owed. V3 §37 made the omission visible: a budget's direction is read from here.
                higherIsBetter: false,
                drilldown: 'purchase-orders',
            ),
            new MetricDefinition(
                id: 'purchase_cost_incl_tax',
                label: 'Purchasing cost including tax',
                labelAr: 'تكلفة المشتريات شاملة الضريبة',
                description: 'Value of confirmed purchase order lines including the tax Odoo recorded on them.',
                descriptionAr: 'قيمة بنود أوامر الشراء المؤكدة شاملةً الضريبة التي سجَّلها أودو عليها.',
                source: FactSource::PURCHASE_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::PURCHASES_VIEW,
                group: 'purchasing',
                expression: 'SUM(f.price_total)',
                taxBasis: 'gross',
                higherIsBetter: false,
                drilldown: 'purchase-orders',
            ),
            new MetricDefinition(
                id: 'purchase_line_count',
                label: 'Purchase lines',
                labelAr: 'عدد بنود الشراء',
                description: 'How many purchase order lines were confirmed in this period.',
                descriptionAr: 'عدد بنود أوامر الشراء التي تم تأكيدها في هذه الفترة.',
                source: FactSource::PURCHASE_LINES,
                valueType: ValueType::COUNT,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::PURCHASES_VIEW,
                group: 'purchasing',
                expression: 'COUNT(*)',
                drilldown: 'purchase-orders',
            ),
            new MetricDefinition(
                id: 'purchase_qty_ordered',
                label: 'Quantity ordered from suppliers',
                labelAr: 'الكمية المطلوبة من الموردين',
                description: 'Quantity on confirmed purchase order lines. Lines in different units are converted with the ratio Odoo gives, and the figure is withheld where the units do not convert into one another.',
                descriptionAr: 'الكمية في بنود أوامر الشراء المؤكدة. والبنود المسجَّلة بوحدات مختلفة تُحوَّل بالنسبة التي يعطيها أودو، ويُحجب الرقم حيث لا تتحوّل الوحدات بعضها إلى بعض.',
                source: FactSource::PURCHASE_LINES,
                valueType: ValueType::QUANTITY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::PURCHASES_VIEW,
                group: 'purchasing',
                expression: 'SUM(f.product_qty)',
                companions: self::unitCompanions('f.product_qty'),
                joins: self::unitJoins(),
                stateResolver: self::unitState(),
                drilldown: 'purchase-orders',
                unit: 'uom',
            ),
            new MetricDefinition(
                id: 'purchase_qty_received',
                label: 'Quantity received',
                labelAr: 'الكمية المستلمة',
                description: 'Quantity actually received against confirmed purchase order lines, as Odoo records it.',
                descriptionAr: 'الكمية المستلمة فعلياً مقابل بنود أوامر الشراء المؤكدة، كما يسجلها أودو.',
                source: FactSource::PURCHASE_LINES,
                valueType: ValueType::QUANTITY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::PURCHASES_VIEW,
                group: 'purchasing',
                expression: 'SUM(f.qty_received)',
                companions: self::unitCompanions('f.qty_received'),
                joins: self::unitJoins(),
                stateResolver: self::unitState(),
                drilldown: 'purchase-orders',
                unit: 'uom',
            ),
            new MetricDefinition(
                id: 'purchase_qty_outstanding',
                label: 'Quantity awaited',
                labelAr: 'الكمية المنتظَرة',
                description: 'Ordered quantity less what has been received. Subtracted from the two figures at every level, so the three always reconcile.',
                descriptionAr: 'الكمية المطلوبة ناقص المستلمة. تُطرح من الرقمين عند كل مستوى، فتتوافق الأرقام الثلاثة دائماً.',
                source: FactSource::PURCHASE_LINES,
                valueType: ValueType::QUANTITY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::PURCHASES_VIEW,
                group: 'purchasing',
                difference: ['minuend' => 'purchase_qty_ordered', 'subtrahend' => 'purchase_qty_received'],
                // Goods ordered and not yet delivered. More of them is a supplier keeping the
                // business waiting, which is the reading §16 puts on the same lines from the
                // other side in `purchase_receipt_rate`, and the two should not disagree about
                // which way is good news.
                higherIsBetter: false,
                drilldown: 'purchase-orders',
                unit: 'uom',
            ),
            /*
             * Supplier performance, as far as a purchase order can speak to it: how much of what
             * was ordered has actually arrived. Whether it arrived *on time* is a different
             * question, and a purchase order cannot answer it — `purchase_orders.date_planned` is
             * what was promised and the order carries no date for what happened. The dates for
             * that are on the receipt itself, in `shipments`, which is a source of its own.
             */
            new MetricDefinition(
                id: 'purchase_receipt_rate',
                label: 'Receipt rate',
                labelAr: 'نسبة الاستلام',
                description: 'Received quantity as a share of ordered quantity. Recomputed from the two figures rather than averaged, so a period of many small orders cannot outweigh one large one.',
                descriptionAr: 'الكمية المستلمة كنسبة من الكمية المطلوبة. تُعاد حوسبتها من الرقمين بدل حساب متوسط النسب، حتى لا ترجّح فترةٌ فيها طلبات صغيرة كثيرة على طلب واحد كبير.',
                source: FactSource::PURCHASE_LINES,
                valueType: ValueType::PERCENT,
                aggregation: Aggregation::RATIO,
                permission: Permissions::PURCHASES_VIEW,
                group: 'purchasing',
                ratio: ['numerator' => 'purchase_qty_received', 'denominator' => 'purchase_qty_ordered', 'scale' => 100],
                drilldown: 'purchase-orders',
            ),
            new MetricDefinition(
                id: 'average_purchase_price',
                label: 'Average purchase price',
                labelAr: 'متوسط سعر الشراء',
                description: 'Purchasing cost divided by quantity ordered — the average unit price agreed with suppliers. Meaningful only where the quantities share a unit of measure.',
                descriptionAr: 'تكلفة المشتريات مقسومة على الكمية المطلوبة — متوسط سعر الوحدة المتفق عليه مع الموردين. لا معنى له إلا عندما تشترك الكميات في وحدة قياس واحدة.',
                source: FactSource::PURCHASE_LINES,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::RATIO,
                // Not PURCHASES_VIEW: this is the price agreed with a supplier, which is what
                // `purchases.view_supplier_pricing` exists to protect.
                permission: Permissions::PURCHASES_VIEW_SUPPLIER_PRICING,
                taxBasis: 'net',
                group: 'purchasing',
                ratio: ['numerator' => 'purchase_cost', 'denominator' => 'purchase_qty_ordered'],
                /*
                 * The flag defaults to true, and on a price paid to a supplier that default is a
                 * claim nobody made. `Delta` reads it to decide which way is good news, so a unit
                 * price that rose 14% drew the favourable arrow, in green, next to the figure;
                 * `BudgetMeasure` reads it to decide whether exceeding a budget is good, so a
                 * purchasing budget set on this figure congratulated the buyer for breaching it.
                 *
                 * Same family as the three purchasing metrics §37 corrected, and found the same
                 * way: by writing something that reads the registry for a direction and noticing
                 * the answer was wrong. The others were costs and totals; this is the one with a
                 * denominator, which is why it was missed — it does not look like a cost.
                 */
                higherIsBetter: false,
                drilldown: 'purchase-orders',
            ),
            new MetricDefinition(
                id: 'purchase_order_count',
                label: 'Purchase orders',
                labelAr: 'عدد أوامر الشراء',
                description: 'How many purchase orders were confirmed in this period.',
                descriptionAr: 'عدد أوامر الشراء التي تم تأكيدها في هذه الفترة.',
                source: FactSource::PURCHASE_ORDERS,
                valueType: ValueType::COUNT,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::PURCHASES_VIEW,
                group: 'purchasing',
                expression: 'COUNT(*)',
                drilldown: 'purchase-orders',
            ),
            new MetricDefinition(
                id: 'purchase_total',
                label: 'Purchase order value',
                labelAr: 'قيمة أوامر الشراء',
                description: 'Value of confirmed purchase orders before tax, read from the order rather than summed from its lines.',
                descriptionAr: 'قيمة أوامر الشراء المؤكدة قبل الضريبة، تُقرأ من الأمر نفسه لا بجمع بنوده.',
                source: FactSource::PURCHASE_ORDERS,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::PURCHASES_VIEW,
                group: 'purchasing',
                expression: 'SUM(f.amount_untaxed)',
                taxBasis: 'net',
                higherIsBetter: false,
                drilldown: 'purchase-orders',
            ),
            new MetricDefinition(
                id: 'supplier_count',
                label: 'Distinct suppliers',
                labelAr: 'عدد الموردين',
                description: 'How many different suppliers were ordered from, keyed on the Odoo commercial partner so a supplier\'s branch is not counted as a separate supplier, and on the Odoo account so two accounts\' partners of the same id are two suppliers.',
                descriptionAr: 'عدد الموردين المختلفين الذين صدرت لهم أوامر شراء، بالاعتماد على الشريك التجاري في أودو حتى لا يُحتسب فرع المورّد مورّداً منفصلاً.',
                source: FactSource::PURCHASE_ORDERS,
                valueType: ValueType::COUNT,
                aggregation: Aggregation::NON_ADDITIVE,
                permission: Permissions::PURCHASES_VIEW,
                group: 'purchasing',
                // The pair — see `customer_count`. The join below was already scoped to the account;
                // the count beside it was not, so two accounts' partner 41 was one supplier.
                expression: 'COUNT(DISTINCT (f.odoo_connection_id, coalesce(dim_partner.commercial_partner_odoo_id, f.partner_odoo_id)))'
                    .' FILTER (WHERE coalesce(dim_partner.commercial_partner_odoo_id, f.partner_odoo_id) IS NOT NULL)',
                joins: [[
                    'alias' => 'dim_partner',
                    'sql' => 'left join partners as dim_partner on dim_partner.odoo_id = f.partner_odoo_id'
                        .' and dim_partner.odoo_connection_id = f.odoo_connection_id'
                        .' and dim_partner.removed_at is null',
                ]],
                drilldown: 'suppliers',
            ),
            new MetricDefinition(
                id: 'average_purchase_order_value',
                label: 'Average purchase order value',
                labelAr: 'متوسط قيمة أمر الشراء',
                description: 'Purchase order value divided by the number of purchase orders.',
                descriptionAr: 'قيمة أوامر الشراء مقسومة على عددها.',
                source: FactSource::PURCHASE_ORDERS,
                valueType: ValueType::MONEY,
                aggregation: Aggregation::RATIO,
                permission: Permissions::PURCHASES_VIEW,
                taxBasis: 'net',
                group: 'purchasing',
                ratio: ['numerator' => 'purchase_total', 'denominator' => 'purchase_order_count'],
                drilldown: 'purchase-orders',
            ),

            /*
             * Whether what was promised actually happened, on both sides of the trade.
             *
             * §19 asks for delivery performance and §16 for supplier performance. Until now the
             * product could say which transfers were still outstanding — the deliveries screen
             * answers that against today — and could not say whether a transfer that did happen
             * met the day it was promised for. The two dates were in the mirror the whole time.
             *
             * Three figures rather than one, because an on-time rate on its own is two different
             * failures wearing one number. `*_on_time_rate` judges what was completed against its
             * promise. `*_completion_rate` says how much of what was promised happened at all, so
             * a period half of whose transfers are still in flight cannot read as a punctuality
             * problem. Group either by `transfer_status` to see what the remainder is waiting on.
             */
            new MetricDefinition(
                id: 'deliveries_due',
                label: 'Deliveries promised',
                labelAr: 'عمليات التسليم الموعودة',
                description: 'How many outgoing transfers were promised for a day in this period, cancelled ones aside.',
                descriptionAr: 'عدد التحويلات الصادرة الموعود بها في يوم ضمن هذه الفترة، باستثناء الملغاة.',
                source: FactSource::DELIVERIES,
                valueType: ValueType::COUNT,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::SALES_VIEW,
                group: 'logistics',
                expression: 'COUNT(*)',
                drilldown: 'deliveries',
            ),
            new MetricDefinition(
                id: 'deliveries_completed',
                label: 'Deliveries completed',
                labelAr: 'عمليات التسليم المنفَّذة',
                description: 'Of the outgoing transfers promised in this period, how many have actually gone out, whenever they went.',
                descriptionAr: 'من بين التحويلات الصادرة الموعود بها في هذه الفترة، كم منها خرج فعلاً، أياً كان موعد خروجه.',
                source: FactSource::DELIVERIES,
                valueType: ValueType::COUNT,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::SALES_VIEW,
                group: 'logistics',
                expression: "COUNT(*) FILTER (WHERE {$completed})",
                drilldown: 'deliveries',
            ),
            new MetricDefinition(
                id: 'deliveries_on_time',
                label: 'Deliveries completed on time',
                labelAr: 'عمليات التسليم المنفَّذة في موعدها',
                description: 'Outgoing transfers that went out on or before the day they were promised for, counted as calendar days in the business timezone.',
                descriptionAr: 'التحويلات الصادرة التي خرجت في اليوم الموعود أو قبله، محسوبةً بالأيام التقويمية بتوقيت العمل.',
                source: FactSource::DELIVERIES,
                valueType: ValueType::COUNT,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::SALES_VIEW,
                group: 'logistics',
                expression: "COUNT(*) FILTER (WHERE {$onTime})",
                drilldown: 'deliveries',
            ),
            new MetricDefinition(
                id: 'delivery_days_late',
                label: 'Delivery days late (completed)',
                labelAr: 'أيام تأخّر التسليم (للمنفَّذ)',
                description: 'Days late added up across the deliveries that were completed. An early delivery adds nothing; it is not credit against a late one.',
                descriptionAr: 'مجموع أيام التأخّر عبر عمليات التسليم المنفَّذة. والتسليم المبكر لا يضيف شيئاً، فهو ليس رصيداً يقابل تأخّر غيره.',
                source: FactSource::DELIVERIES,
                valueType: ValueType::DECIMAL,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::SALES_VIEW,
                group: 'logistics',
                expression: "SUM({$daysLate}) FILTER (WHERE {$completed})",
                higherIsBetter: false,
                drilldown: 'deliveries',
            ),
            new MetricDefinition(
                id: 'delivery_on_time_rate',
                label: 'On-time delivery rate',
                labelAr: 'نسبة التسليم في الموعد',
                description: 'Of the deliveries completed, the share that met the day they were promised for. A delivery still outstanding is not in this figure at all: “Completed share of deliveries promised” is where that shows.',
                descriptionAr: 'من بين عمليات التسليم المنفَّذة، نسبة ما التزم باليوم الموعود. أما التسليم الذي لم يتم بعد فلا يدخل في هذا الرقم إطلاقاً، ومكانه «نسبة المنفَّذ من عمليات التسليم الموعودة».',
                source: FactSource::DELIVERIES,
                valueType: ValueType::PERCENT,
                aggregation: Aggregation::RATIO,
                permission: Permissions::SALES_VIEW,
                group: 'logistics',
                ratio: ['numerator' => 'deliveries_on_time', 'denominator' => 'deliveries_completed', 'scale' => 100],
                drilldown: 'deliveries',
            ),
            new MetricDefinition(
                id: 'delivery_completion_rate',
                label: 'Completed share of deliveries promised',
                labelAr: 'نسبة المنفَّذ من عمليات التسليم الموعودة',
                description: 'Of the deliveries promised for a day in this period, the share that has gone out. The remainder is outstanding; group by transfer status to see what it is waiting on.',
                descriptionAr: 'من بين عمليات التسليم الموعود بها في هذه الفترة، نسبة ما خرج فعلاً. والباقي معلَّق؛ ويمكن التجميع حسب حالة التحويل لمعرفة سبب انتظاره.',
                source: FactSource::DELIVERIES,
                valueType: ValueType::PERCENT,
                aggregation: Aggregation::RATIO,
                permission: Permissions::SALES_VIEW,
                group: 'logistics',
                ratio: ['numerator' => 'deliveries_completed', 'denominator' => 'deliveries_due', 'scale' => 100],
                drilldown: 'deliveries',
            ),
            new MetricDefinition(
                id: 'average_delivery_delay',
                label: 'Average delivery days late (completed)',
                labelAr: 'متوسط أيام تأخّر التسليم (للمنفَّذ)',
                description: 'Days late per delivery completed. A period in which nothing was completed reports no figure rather than nought, because nought days late would read as everything on time.',
                descriptionAr: 'أيام التأخّر لكل عملية تسليم منفَّذة. والفترة التي لم يُنفَّذ فيها شيء لا تُعطي رقماً بدل الصفر، لأن صفر يوم تأخّر يُقرأ وكأن كل شيء كان في موعده.',
                source: FactSource::DELIVERIES,
                valueType: ValueType::DECIMAL,
                aggregation: Aggregation::RATIO,
                permission: Permissions::SALES_VIEW,
                group: 'logistics',
                ratio: ['numerator' => 'delivery_days_late', 'denominator' => 'deliveries_completed'],
                higherIsBetter: false,
                drilldown: 'deliveries',
            ),

            /*
             * The same seven questions asked of suppliers. Separate metrics over a separate
             * source, so that a user who may see sales cannot read the business's suppliers out
             * of a delivery report, and so that neither rate is an average of the two sides.
             */
            new MetricDefinition(
                id: 'receipts_due',
                label: 'Receipts due',
                labelAr: 'عمليات الاستلام المستحقة',
                description: 'How many incoming transfers were due on a day in this period, cancelled ones aside.',
                descriptionAr: 'عدد التحويلات الواردة المستحقة في يوم ضمن هذه الفترة، باستثناء الملغاة.',
                source: FactSource::RECEIPTS,
                valueType: ValueType::COUNT,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::PURCHASES_VIEW,
                group: 'logistics',
                expression: 'COUNT(*)',
                drilldown: 'deliveries',
            ),
            new MetricDefinition(
                id: 'receipts_completed',
                label: 'Receipts completed',
                labelAr: 'عمليات الاستلام المنفَّذة',
                description: 'Of the incoming transfers due in this period, how many have actually arrived, whenever they arrived.',
                descriptionAr: 'من بين التحويلات الواردة المستحقة في هذه الفترة، كم منها وصل فعلاً، أياً كان موعد وصوله.',
                source: FactSource::RECEIPTS,
                valueType: ValueType::COUNT,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::PURCHASES_VIEW,
                group: 'logistics',
                expression: "COUNT(*) FILTER (WHERE {$completed})",
                drilldown: 'deliveries',
            ),
            new MetricDefinition(
                id: 'receipts_on_time',
                label: 'Receipts completed on time',
                labelAr: 'عمليات الاستلام المنفَّذة في موعدها',
                description: 'Incoming transfers that arrived on or before the day they were due, counted as calendar days in the business timezone.',
                descriptionAr: 'التحويلات الواردة التي وصلت في اليوم المستحق أو قبله، محسوبةً بالأيام التقويمية بتوقيت العمل.',
                source: FactSource::RECEIPTS,
                valueType: ValueType::COUNT,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::PURCHASES_VIEW,
                group: 'logistics',
                expression: "COUNT(*) FILTER (WHERE {$onTime})",
                drilldown: 'deliveries',
            ),
            new MetricDefinition(
                id: 'receipt_days_late',
                label: 'Receipt days late (completed)',
                labelAr: 'أيام تأخّر الاستلام (للمنفَّذ)',
                description: 'Days late added up across the receipts that arrived. An early delivery from a supplier adds nothing; it is not credit against a late one.',
                descriptionAr: 'مجموع أيام التأخّر عبر عمليات الاستلام التي وصلت. والتوريد المبكر لا يضيف شيئاً، فهو ليس رصيداً يقابل تأخّر غيره.',
                source: FactSource::RECEIPTS,
                valueType: ValueType::DECIMAL,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::PURCHASES_VIEW,
                group: 'logistics',
                expression: "SUM({$daysLate}) FILTER (WHERE {$completed})",
                higherIsBetter: false,
                drilldown: 'deliveries',
            ),
            new MetricDefinition(
                id: 'receipt_on_time_rate',
                label: 'On-time receipt rate',
                labelAr: 'نسبة الاستلام في الموعد',
                description: 'Of the receipts that arrived, the share that met the day they were due. Grouped by supplier, this is the figure that says which supplier to call.',
                descriptionAr: 'من بين عمليات الاستلام التي وصلت، نسبة ما التزم باليوم المستحق. وعند التجميع حسب المورّد، هذا هو الرقم الذي يحدد أي مورّد ينبغي مخاطبته.',
                source: FactSource::RECEIPTS,
                valueType: ValueType::PERCENT,
                aggregation: Aggregation::RATIO,
                permission: Permissions::PURCHASES_VIEW,
                group: 'logistics',
                ratio: ['numerator' => 'receipts_on_time', 'denominator' => 'receipts_completed', 'scale' => 100],
                drilldown: 'deliveries',
            ),
            new MetricDefinition(
                id: 'receipt_completion_rate',
                label: 'Completed share of receipts due',
                labelAr: 'نسبة المنفَّذ من عمليات الاستلام المستحقة',
                description: 'Of the receipts due on a day in this period, the share that has arrived. The remainder is outstanding; group by transfer status to see what it is waiting on.',
                descriptionAr: 'من بين عمليات الاستلام المستحقة في هذه الفترة، نسبة ما وصل فعلاً. والباقي معلَّق؛ ويمكن التجميع حسب حالة التحويل لمعرفة سبب انتظاره.',
                source: FactSource::RECEIPTS,
                valueType: ValueType::PERCENT,
                aggregation: Aggregation::RATIO,
                permission: Permissions::PURCHASES_VIEW,
                group: 'logistics',
                ratio: ['numerator' => 'receipts_completed', 'denominator' => 'receipts_due', 'scale' => 100],
                drilldown: 'deliveries',
            ),
            new MetricDefinition(
                id: 'average_receipt_delay',
                label: 'Average receipt days late (completed)',
                labelAr: 'متوسط أيام تأخّر الاستلام (للمنفَّذ)',
                description: 'Days late per receipt that arrived. A period in which nothing arrived reports no figure rather than nought, because nought days late would read as every supplier on time.',
                descriptionAr: 'أيام التأخّر لكل عملية استلام وصلت. والفترة التي لم يصل فيها شيء لا تُعطي رقماً بدل الصفر، لأن صفر يوم تأخّر يُقرأ وكأن كل المورّدين التزموا بمواعيدهم.',
                source: FactSource::RECEIPTS,
                valueType: ValueType::DECIMAL,
                aggregation: Aggregation::RATIO,
                permission: Permissions::PURCHASES_VIEW,
                group: 'logistics',
                ratio: ['numerator' => 'receipt_days_late', 'denominator' => 'receipts_completed'],
                higherIsBetter: false,
                drilldown: 'deliveries',
            ),

            /*
             * The goods that came back, as goods.
             *
             * §19's returns have been answered since V2 by `returned_qty`, `returned_value` and
             * `return_rate`, all three read off credit-note lines. Those answer the money question.
             * These answer the one the warehouse asks, and the two are different numbers for the
             * reason `StockMoveMapper` has carried in its docblock since V2: a credit note may be a
             * price correction with nothing coming back, and goods may come back with no credit
             * note raised yet. An owner comparing the two is seeing something real — a gap between
             * them is unrefunded returns, or refunds without returns — which is only possible
             * because each figure says which it is.
             *
             * No money metric here. The value of a return is on its credit note, and a second
             * return figure in money, valued at cost or at list depending on who was asked, is how
             * an owner comes to have two answers to one question.
             */
            new MetricDefinition(
                id: 'returned_goods_qty',
                label: 'Returned goods quantity',
                labelAr: 'كمية البضاعة المرتجعة',
                description: 'Quantity on completed goods movements Odoo marked as customer returns — what physically came back, measured on the day it moved.',
                descriptionAr: 'الكمية على حركات البضائع المنجزة التي صنّفها أودو مرتجعات عملاء، أي ما عاد فعلياً، مقاساً على يوم الحركة.',
                source: FactSource::RETURNED_GOODS,
                valueType: ValueType::QUANTITY,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::SALES_VIEW,
                group: 'quantity',
                expression: 'SUM(f.quantity)',
                companions: [
                    ...self::unitCompanions('f.quantity'),
                    'moves_without_a_quantity' => 'COUNT(*) FILTER (WHERE f.quantity is null)',
                ],
                joins: self::unitJoins(),
                stateResolver: self::movedState(),
                higherIsBetter: false,
                drilldown: 'returns',
                unit: 'uom',
            ),
            new MetricDefinition(
                id: 'returned_goods_movements',
                label: 'Return movements',
                labelAr: 'عدد حركات الارتجاع',
                description: 'How many completed return movements there were. Counted beside the quantity because one customer sending back a pallet and twenty sending back one item each are the same quantity and not the same problem.',
                descriptionAr: 'عدد حركات الارتجاع المنجزة. ويُحسب إلى جانب الكمية لأن عميلاً واحداً يُعيد منصّة كاملة وعشرين عميلاً يُعيد كلٌّ منهم قطعة واحدة كميةٌ واحدة ومشكلتان مختلفتان.',
                source: FactSource::RETURNED_GOODS,
                valueType: ValueType::COUNT,
                aggregation: Aggregation::ADDITIVE,
                permission: Permissions::SALES_VIEW,
                group: 'logistics',
                expression: 'COUNT(*)',
                higherIsBetter: false,
                drilldown: 'returns',
            ),
        ];

        $keyed = [];

        foreach ([...$definitions, ...self::ofTheAreas()] as $definition) {
            $keyed[$definition->id] = $definition;
        }

        return $keyed;
    }

    /**
     * The figures over what connected sources tell, each area in a file of its own.
     *
     * @return list<MetricDefinition>
     */
    private static function ofTheAreas(): array
    {
        $found = [];

        foreach (glob(__DIR__.'/Metrics/Of*.php') ?: [] as $file) {
            /** @var class-string<MetricsOfAnArea> $area */
            $area = __NAMESPACE__.'\\Metrics\\'.basename($file, '.php');
            $found = [...$found, ...$area::all()];
        }

        return $found;
    }
}
