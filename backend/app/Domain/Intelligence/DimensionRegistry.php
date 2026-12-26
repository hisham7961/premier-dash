<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Business\Subscriptions\BillingPeriod;
use App\Domain\Business\Subscriptions\SubscriptionState;
use App\Domain\Intelligence\Told\ToldDimensions;
use App\Domain\Intelligence\Told\ToldHere;
use App\Domain\Tax\TaxCategory;
use App\Domain\Tax\TaxClassification;

/**
 * Every dimension the engine can group or filter by.
 *
 * Only dimensions the mirrored data can actually support are usable. Where a dimension is
 * meaningful to the business but the field is not in the mirror — warehouse on a sales order, for
 * instance, which Odoo keeps but this mirror does not yet carry — it is registered with a reason
 * and marked unavailable, so the interface can show it greyed with an explanation instead of
 * offering a filter that silently returns nothing.
 *
 * Customers are keyed on the Odoo *commercial partner*, not the contact. A delivery contact and
 * its parent company are one buyer; keying on the contact splits one customer into several and
 * corrupts every ranking and every balance built on top.
 */
final class DimensionRegistry
{
    /** @var array<string, DimensionDefinition>|null */
    private static ?array $cache = null;

    /** @return array<string, DimensionDefinition> */
    public static function all(): array
    {
        return self::$cache ??= self::build();
    }

    /**
     * Those a page has any use for where somebody looks now. See {@see ToldHere}.
     *
     * @return array<string, DimensionDefinition>
     */
    public static function offered(): array
    {
        return ToldHere::anything() ? self::all() : array_filter(self::all(), static fn (DimensionDefinition $one): bool => ! $one->isOnlyTold());
    }

    public static function has(string $id): bool
    {
        return isset(self::all()[$id]);
    }

    public static function get(string $id): DimensionDefinition
    {
        return self::all()[$id] ?? throw new \InvalidArgumentException("Unknown dimension '{$id}'.");
    }

    /** @return list<string> */
    public static function ids(): array
    {
        return array_keys(self::all());
    }

    /** Dimensions a given fact source can actually group by. @return list<string> */
    public static function forSource(string $source): array
    {
        return array_values(array_map(
            static fn (DimensionDefinition $d): string => $d->id,
            array_filter(self::all(), static fn (DimensionDefinition $d): bool => $d->supports($source)),
        ));
    }

    /** @return array<string, DimensionDefinition> */
    private static function build(): array
    {
        /*
         * The words for the two coded dimensions a subscription brings, taken from the classes
         * that own them instead of retyped here.
         *
         * A stage is a closed set, so every one of Odoo's seven is labelled. A billing cycle is
         * not — `BillingPeriod::key()` will name any interval of any unit, and "every 37 days" is
         * a cycle somebody can configure — so the cycles anyone plausibly bills on are labelled
         * and anything past them reaches the screen as its own key. That is a legible fallback
         * (`14_month`) rather than a wrong word, and the alternative is shipping several hundred
         * labels in the metadata of every request to cover cycles nobody uses.
         */
        $stateLabels = [];

        foreach (SubscriptionState::ALL as $state) {
            $stateLabels[$state] = ['en' => SubscriptionState::label($state), 'ar' => SubscriptionState::labelAr($state)];
        }

        $cycleLabels = [];

        foreach (BillingPeriod::UNITS as $unit) {
            foreach ([1, 2, 3, 4, 6, 12] as $interval) {
                $period = BillingPeriod::of($unit, $interval);
                $cycleLabels[$period->key()] = ['en' => $period->label(), 'ar' => $period->labelAr()];
            }
        }

        /*
         * An Odoo id is unique within one database and nowhere else. `PartnerIdentity` guards that
         * explicitly where the dashboard joins partners, and this join — which serves the customer,
         * country and city dimensions alike — did not, so two unrelated partners sharing an id
         * across two connected databases would read as one counterparty. Nothing in the product
         * creates a second connection today, which is why no figure is wrong now; the guard is here
         * so that adding one is a configuration change rather than a silent merge of two companies'
         * customers.
         *
         * Left, not inner: a payment or an order against a partner row the mirror has not reached
         * yet keeps its figure in the breakdown instead of disappearing from it.
         */
        /*
         * An Odoo id together with the Odoo account it was read from, as one group key.
         *
         * An Odoo id identifies a record only inside one database. Odoo numbers every database's
         * partners, salespeople and teams from 1, so two connected accounts collide on every one
         * of them — the owner's own benchmark dataset has all 5,700 distinct partner identities
         * colliding, which is to say 100% of them. Grouped on the bare id, a combined scope
         * published ONE row for two unrelated businesses: KWD 160.000 of revenue labelled "Beta
         * Stores" where Alpha had earned 100 of it from a customer Beta has never heard of, and
         * `customer_count` reading 1 over two customers.
         *
         * The joins beside these keys were already scoped — `dim_partner.odoo_connection_id =
         * f.odoo_connection_id` is right there in `$partnerJoin` — so the labels were correct
         * while the keys were not. The guard had been applied to the join and not to the
         * grouping, which is why nothing on the page contradicted itself: the row total equalled
         * the response total, both of them merged.
         *
         * Rendered as `<connectionId>:<odooId>`, the same token
         * {@see \App\Domain\Analytics\Kpi\CounterpartyKey} parses out of `/customers/{id}`,
         * so a key from a breakdown addresses the customer page it is a breakdown of.
         *
         * Null survives: `text || null` is null in PostgreSQL, so a fact with no partner keeps a
         * null key and stays distinguishable from a fact with one — rather than being cast to 0
         * and sharing a bucket with every other unknown.
         *
         * `f.odoo_connection_id` and not `h.`: every fact source carries it, and a header row
         * always belongs to the same account as its lines.
         */
        $pair = static fn (string $key): string => "f.odoo_connection_id || ':' || ({$key})";

        $partnerJoin = static fn (string $onKey): array => [
            'alias' => 'dim_partner',
            'sql' => "left join partners as dim_partner on dim_partner.odoo_id = {$onKey}"
                .' and dim_partner.odoo_connection_id = f.odoo_connection_id'
                .' and dim_partner.removed_at is null',
        ];

        // Whom a sale was made to, by the source it is read from: the business, not whichever contact of it.
        $soldTo = [
            FactSource::SALES_LINES => 'coalesce(h.commercial_partner_odoo_id, h.partner_odoo_id)',
            FactSource::SALES_ORDERS => 'coalesce(f.commercial_partner_odoo_id, f.partner_odoo_id)',
            FactSource::SUBSCRIPTIONS => 'coalesce(f.commercial_partner_odoo_id, f.partner_odoo_id)',
            FactSource::INVOICES => 'coalesce(f.commercial_partner_odoo_id, f.partner_odoo_id)',
        ];

        /*
         * The partner the key names, which is not always the partner the row names.
         *
         * A dimension keyed on the commercial parent has to be *labelled* from the parent too.
         * Without this join the label comes off whichever contact's row the grouping happened to
         * see first, so a supplier billed through its warehouse branch appeared in a breakdown as
         * "Gulf Medical Warehouse" while holding the parent's whole spend. The key was right and
         * the name over it was a branch.
         */
        $parentJoin = static fn (string $onKey): array => [
            'alias' => 'dim_parent',
            'sql' => "left join partners as dim_parent on dim_parent.odoo_id = {$onKey}"
                .' and dim_parent.odoo_connection_id = f.odoo_connection_id'
                .' and dim_parent.removed_at is null',
        ];

        /*
         * The lot a quant belongs to, which is where its expiry date lives.
         *
         * `inventory_balances.inventory_lot_id` is null for a product Odoo does not track by lot,
         * and that is a different thing from a lot with no expiry date recorded. The banding below
         * keeps them apart rather than filing both under "unknown".
         */
        $productJoin = ['alias' => 'dim_product', 'sql' => 'left join products as dim_product on dim_product.id = f.product_id'];

        $lotJoin = ['alias' => 'dim_lot', 'sql' => 'left join inventory_lots as dim_lot on dim_lot.id = f.inventory_lot_id'];

        /*
         * The bands, and the one piece of SQL that decides them. `todaySql()` puts the business
         * timezone in the expression and leaves `now()` in it, so the day is the database's at
         * the moment the question is asked and not the day this registry was first built — which
         * on a long-lived worker would be whenever it last restarted.
         */
        $today = BusinessTime::todaySql();
        $expiryBand = "CASE WHEN f.inventory_lot_id IS NULL THEN 'not_tracked'"
            ." WHEN dim_lot.expiration_date IS NULL THEN 'no_expiry'"
            ." WHEN dim_lot.expiration_date < {$today} THEN 'expired'"
            ." WHEN dim_lot.expiration_date <= {$today} + 30 THEN 'within_30'"
            ." WHEN dim_lot.expiration_date <= {$today} + 90 THEN 'within_90'"
            ." WHEN dim_lot.expiration_date <= {$today} + 180 THEN 'within_180'"
            .' ELSE \'later\' END';

        /*
         * The words for a coded vocabulary, taken from the class that owns it rather than
         * written out again here. One definition of what `zero_or_exempt` means, used by the
         * tax settings screen, the reports and this registry alike.
         *
         * @param list<string> $codes
         * @param class-string $vocabulary
         * @return array<string, array{en: string, ar: string}>
         */
        $words = static function (array $codes, string $vocabulary): array {
            $labels = [];

            foreach ($codes as $code) {
                $labels[$code] = ['en' => $vocabulary::label($code), 'ar' => $vocabulary::labelAr($code)];
            }

            return $labels;
        };

        $definitions = [
            new DimensionDefinition(
                id: 'company', label: 'Company', labelAr: 'الشركة', group: 'business',
                expressions: [
                    FactSource::SALES_LINES => ['key' => 'f.company_id', 'label' => 'dim_company.name', 'joins' => [['alias' => 'dim_company', 'sql' => 'left join companies as dim_company on dim_company.id = f.company_id']]],
                    FactSource::SALES_ORDERS => ['key' => 'f.company_id', 'label' => 'dim_company.name', 'joins' => [['alias' => 'dim_company', 'sql' => 'left join companies as dim_company on dim_company.id = f.company_id']]],
                    FactSource::SUBSCRIPTIONS => ['key' => 'f.company_id', 'label' => 'dim_company.name', 'joins' => [['alias' => 'dim_company', 'sql' => 'left join companies as dim_company on dim_company.id = f.company_id']]],
                    FactSource::INVOICE_LINES => ['key' => 'f.company_id', 'label' => 'dim_company.name', 'joins' => [['alias' => 'dim_company', 'sql' => 'left join companies as dim_company on dim_company.id = f.company_id']]],
                    FactSource::INVOICES => ['key' => 'f.company_id', 'label' => 'dim_company.name', 'joins' => [['alias' => 'dim_company', 'sql' => 'left join companies as dim_company on dim_company.id = f.company_id']]],
                    FactSource::PAYMENTS => ['key' => 'f.company_id', 'label' => 'dim_company.name', 'joins' => [['alias' => 'dim_company', 'sql' => 'left join companies as dim_company on dim_company.id = f.company_id']]],
                    FactSource::TAX_LINES => ['key' => 'f.company_id', 'label' => 'dim_company.name', 'joins' => [['alias' => 'dim_company', 'sql' => 'left join companies as dim_company on dim_company.id = f.company_id']]],
                    FactSource::INVENTORY => ['key' => 'f.company_id', 'label' => 'dim_company.name', 'joins' => [['alias' => 'dim_company', 'sql' => 'left join companies as dim_company on dim_company.id = f.company_id']]],
                    FactSource::PURCHASE_LINES => ['key' => 'f.company_id', 'label' => 'dim_company.name', 'joins' => [['alias' => 'dim_company', 'sql' => 'left join companies as dim_company on dim_company.id = f.company_id']]],
                    FactSource::PURCHASE_ORDERS => ['key' => 'f.company_id', 'label' => 'dim_company.name', 'joins' => [['alias' => 'dim_company', 'sql' => 'left join companies as dim_company on dim_company.id = f.company_id']]],
                    FactSource::DELIVERIES => ['key' => 'f.company_id', 'label' => 'dim_company.name', 'joins' => [['alias' => 'dim_company', 'sql' => 'left join companies as dim_company on dim_company.id = f.company_id']]],
                    FactSource::RECEIPTS => ['key' => 'f.company_id', 'label' => 'dim_company.name', 'joins' => [['alias' => 'dim_company', 'sql' => 'left join companies as dim_company on dim_company.id = f.company_id']]],
                    FactSource::RETURNED_GOODS => ['key' => 'f.company_id', 'label' => 'dim_company.name', 'joins' => [['alias' => 'dim_company', 'sql' => 'left join companies as dim_company on dim_company.id = f.company_id']]],
                    FactSource::OPERATING_EXPENSE_LINES => ['key' => 'f.company_id', 'label' => 'dim_company.name', 'joins' => [['alias' => 'dim_company', 'sql' => 'left join companies as dim_company on dim_company.id = f.company_id']]],
                    FactSource::INCOME_LINES => ['key' => 'f.company_id', 'label' => 'dim_company.name', 'joins' => [['alias' => 'dim_company', 'sql' => 'left join companies as dim_company on dim_company.id = f.company_id']]],
                    FactSource::RESULT_LINES => ['key' => 'f.company_id', 'label' => 'dim_company.name', 'joins' => [['alias' => 'dim_company', 'sql' => 'left join companies as dim_company on dim_company.id = f.company_id']]],
                ],
            ),
            /*
             * Which installation a figure was read from — §47's multi-connection overview.
             *
             * Every mirrored fact carries `odoo_connection_id`, so this is a label on rows the
             * scope has already narrowed, never a way to reach another installation's data: a
             * reader sees the connections their companies belong to and no others, because the
             * `company_id IN (...)` filter runs first and this only groups what survives it.
             */
            new DimensionDefinition(
                id: 'connection', label: 'Odoo connection', labelAr: 'اتصال أودو', group: 'business',
                expressions: [
                    FactSource::SALES_LINES => ['key' => 'f.odoo_connection_id', 'label' => 'dim_connection.name', 'joins' => [['alias' => 'dim_connection', 'sql' => 'left join odoo_connections as dim_connection on dim_connection.id = f.odoo_connection_id']]],
                    FactSource::SALES_ORDERS => ['key' => 'f.odoo_connection_id', 'label' => 'dim_connection.name', 'joins' => [['alias' => 'dim_connection', 'sql' => 'left join odoo_connections as dim_connection on dim_connection.id = f.odoo_connection_id']]],
                    FactSource::SUBSCRIPTIONS => ['key' => 'f.odoo_connection_id', 'label' => 'dim_connection.name', 'joins' => [['alias' => 'dim_connection', 'sql' => 'left join odoo_connections as dim_connection on dim_connection.id = f.odoo_connection_id']]],
                    FactSource::INVOICE_LINES => ['key' => 'f.odoo_connection_id', 'label' => 'dim_connection.name', 'joins' => [['alias' => 'dim_connection', 'sql' => 'left join odoo_connections as dim_connection on dim_connection.id = f.odoo_connection_id']]],
                    FactSource::INVOICES => ['key' => 'f.odoo_connection_id', 'label' => 'dim_connection.name', 'joins' => [['alias' => 'dim_connection', 'sql' => 'left join odoo_connections as dim_connection on dim_connection.id = f.odoo_connection_id']]],
                    FactSource::PAYMENTS => ['key' => 'f.odoo_connection_id', 'label' => 'dim_connection.name', 'joins' => [['alias' => 'dim_connection', 'sql' => 'left join odoo_connections as dim_connection on dim_connection.id = f.odoo_connection_id']]],
                    FactSource::TAX_LINES => ['key' => 'f.odoo_connection_id', 'label' => 'dim_connection.name', 'joins' => [['alias' => 'dim_connection', 'sql' => 'left join odoo_connections as dim_connection on dim_connection.id = f.odoo_connection_id']]],
                    FactSource::INVENTORY => ['key' => 'f.odoo_connection_id', 'label' => 'dim_connection.name', 'joins' => [['alias' => 'dim_connection', 'sql' => 'left join odoo_connections as dim_connection on dim_connection.id = f.odoo_connection_id']]],
                    FactSource::PURCHASE_LINES => ['key' => 'f.odoo_connection_id', 'label' => 'dim_connection.name', 'joins' => [['alias' => 'dim_connection', 'sql' => 'left join odoo_connections as dim_connection on dim_connection.id = f.odoo_connection_id']]],
                    FactSource::PURCHASE_ORDERS => ['key' => 'f.odoo_connection_id', 'label' => 'dim_connection.name', 'joins' => [['alias' => 'dim_connection', 'sql' => 'left join odoo_connections as dim_connection on dim_connection.id = f.odoo_connection_id']]],
                    FactSource::DELIVERIES => ['key' => 'f.odoo_connection_id', 'label' => 'dim_connection.name', 'joins' => [['alias' => 'dim_connection', 'sql' => 'left join odoo_connections as dim_connection on dim_connection.id = f.odoo_connection_id']]],
                    FactSource::RECEIPTS => ['key' => 'f.odoo_connection_id', 'label' => 'dim_connection.name', 'joins' => [['alias' => 'dim_connection', 'sql' => 'left join odoo_connections as dim_connection on dim_connection.id = f.odoo_connection_id']]],
                    FactSource::RETURNED_GOODS => ['key' => 'f.odoo_connection_id', 'label' => 'dim_connection.name', 'joins' => [['alias' => 'dim_connection', 'sql' => 'left join odoo_connections as dim_connection on dim_connection.id = f.odoo_connection_id']]],
                    FactSource::OPERATING_EXPENSE_LINES => ['key' => 'f.odoo_connection_id', 'label' => 'dim_connection.name', 'joins' => [['alias' => 'dim_connection', 'sql' => 'left join odoo_connections as dim_connection on dim_connection.id = f.odoo_connection_id']]],
                    FactSource::INCOME_LINES => ['key' => 'f.odoo_connection_id', 'label' => 'dim_connection.name', 'joins' => [['alias' => 'dim_connection', 'sql' => 'left join odoo_connections as dim_connection on dim_connection.id = f.odoo_connection_id']]],
                    FactSource::RESULT_LINES => ['key' => 'f.odoo_connection_id', 'label' => 'dim_connection.name', 'joins' => [['alias' => 'dim_connection', 'sql' => 'left join odoo_connections as dim_connection on dim_connection.id = f.odoo_connection_id']]],
                ],
            ),
            new DimensionDefinition(
                id: 'product', label: 'Product', labelAr: 'المنتج', group: 'catalogue',
                expressions: [
                    FactSource::SALES_LINES => ['key' => 'f.product_id', 'label' => 'coalesce(dim_product.name, f.name)', 'joins' => [['alias' => 'dim_product', 'sql' => 'left join products as dim_product on dim_product.id = f.product_id']]],
                    FactSource::INVOICE_LINES => ['key' => 'f.product_id', 'label' => 'coalesce(dim_product.name, f.name)', 'joins' => [['alias' => 'dim_product', 'sql' => 'left join products as dim_product on dim_product.id = f.product_id']]],
                    FactSource::INVENTORY => ['key' => 'f.product_id', 'label' => 'dim_product.name', 'joins' => [['alias' => 'dim_product', 'sql' => 'left join products as dim_product on dim_product.id = f.product_id']]],
                    FactSource::PURCHASE_LINES => ['key' => 'f.product_id', 'label' => 'coalesce(dim_product.name, f.name)', 'joins' => [['alias' => 'dim_product', 'sql' => 'left join products as dim_product on dim_product.id = f.product_id']]],
                    // What came back. The question a returns figure is read in order to ask.
                    FactSource::RETURNED_GOODS => ['key' => 'f.product_id', 'label' => 'dim_product.name', 'joins' => [['alias' => 'dim_product', 'sql' => 'left join products as dim_product on dim_product.id = f.product_id']]],
                ],
            ),
            new DimensionDefinition(
                id: 'brand', label: 'Brand', labelAr: 'العلامة التجارية', group: 'catalogue',
                expressions: [
                    FactSource::SALES_LINES => ['key' => 'f.product_brand_id', 'label' => 'dim_brand.name', 'joins' => [['alias' => 'dim_brand', 'sql' => 'left join product_brands as dim_brand on dim_brand.id = f.product_brand_id']]],
                    FactSource::INVOICE_LINES => ['key' => 'f.product_brand_id', 'label' => 'dim_brand.name', 'joins' => [['alias' => 'dim_brand', 'sql' => 'left join product_brands as dim_brand on dim_brand.id = f.product_brand_id']]],
                    FactSource::INVENTORY => ['key' => 'dim_product.product_brand_id', 'label' => 'dim_brand.name', 'joins' => [['alias' => 'dim_product', 'sql' => 'left join products as dim_product on dim_product.id = f.product_id'], ['alias' => 'dim_brand', 'sql' => 'left join product_brands as dim_brand on dim_brand.id = dim_product.product_brand_id']]],
                    FactSource::PURCHASE_LINES => ['key' => 'f.product_brand_id', 'label' => 'dim_brand.name', 'joins' => [['alias' => 'dim_brand', 'sql' => 'left join product_brands as dim_brand on dim_brand.id = f.product_brand_id']]],
                    // Through the product row, as the stock arm does: a goods movement carries the
                    // product and no denormalised brand, because `StockMoveMapper` reads
                    // `stock.move`, which has no brand on it either.
                    FactSource::RETURNED_GOODS => ['key' => 'dim_product.product_brand_id', 'label' => 'dim_brand.name', 'joins' => [['alias' => 'dim_product', 'sql' => 'left join products as dim_product on dim_product.id = f.product_id'], ['alias' => 'dim_brand', 'sql' => 'left join product_brands as dim_brand on dim_brand.id = dim_product.product_brand_id']]],
                ],
            ),
            new DimensionDefinition(
                /*
                 * Two things here are load-bearing and both were once absent.
                 *
                 * The join carries `odoo_connection_id` as well as `odoo_id`. Without it the join
                 * matched one category row per connection holding that id, which does not merge two
                 * keys — it duplicates the fact row. One KWD 100 order line was reported as KWD 200
                 * under the *other* account's category name, to a reader holding one company and no
                 * combined permission, because Odoo numbers every database's categories from 1.
                 *
                 * The key is `dim_cat.id`, the Premier primary key, not `dim_cat.odoo_id`. An Odoo id
                 * identifies a category only within one account, and a scope spanning two accounts
                 * would otherwise group two unrelated categories together even with the join fixed.
                 * It also makes this dimension's key agree with the one `BudgetScope::members()`
                 * hands out, which is what a product-category budget is measured against — keyed on
                 * the Odoo id, every such budget measured 0.000 against whatever was sold.
                 */
                id: 'category', label: 'Product category', labelAr: 'فئة المنتج', group: 'catalogue',
                expressions: [
                    FactSource::SALES_LINES => [
                        'key' => 'dim_cat.id',
                        'label' => 'coalesce(dim_cat.complete_name, dim_cat.name)',
                        'joins' => [
                            ['alias' => 'dim_product', 'sql' => 'left join products as dim_product on dim_product.id = f.product_id'],
                            ['alias' => 'dim_cat', 'sql' => 'left join product_categories as dim_cat on dim_cat.odoo_id = dim_product.category_odoo_id and dim_cat.odoo_connection_id = dim_product.odoo_connection_id'],
                        ],
                    ],
                    FactSource::INVENTORY => [
                        'key' => 'dim_cat.id',
                        'label' => 'coalesce(dim_cat.complete_name, dim_cat.name)',
                        'joins' => [
                            ['alias' => 'dim_product', 'sql' => 'left join products as dim_product on dim_product.id = f.product_id'],
                            ['alias' => 'dim_cat', 'sql' => 'left join product_categories as dim_cat on dim_cat.odoo_id = dim_product.category_odoo_id and dim_cat.odoo_connection_id = dim_product.odoo_connection_id'],
                        ],
                    ],
                    FactSource::PURCHASE_LINES => [
                        'key' => 'dim_cat.id',
                        'label' => 'coalesce(dim_cat.complete_name, dim_cat.name)',
                        'joins' => [
                            ['alias' => 'dim_product', 'sql' => 'left join products as dim_product on dim_product.id = f.product_id'],
                            ['alias' => 'dim_cat', 'sql' => 'left join product_categories as dim_cat on dim_cat.odoo_id = dim_product.category_odoo_id and dim_cat.odoo_connection_id = dim_product.odoo_connection_id'],
                        ],
                    ],
                    FactSource::RETURNED_GOODS => [
                        'key' => 'dim_cat.id',
                        'label' => 'coalesce(dim_cat.complete_name, dim_cat.name)',
                        'joins' => [
                            ['alias' => 'dim_product', 'sql' => 'left join products as dim_product on dim_product.id = f.product_id'],
                            ['alias' => 'dim_cat', 'sql' => 'left join product_categories as dim_cat on dim_cat.odoo_id = dim_product.category_odoo_id and dim_cat.odoo_connection_id = dim_product.odoo_connection_id'],
                        ],
                    ],
                ],
            ),
            new DimensionDefinition(
                /*
                 * What kind of thing was sold, which is how §18 asks for revenue by service type.
                 *
                 * `products.product_type` is Odoo's own `type`, mirrored since V2 and read by
                 * nothing. It is the only field in this mirror that tells a service apart from a
                 * good, and without it a company that sells both could not ask what share of its
                 * revenue was labour — the question every service business starts from.
                 *
                 * Odoo 19 split the old `product` type into `type` plus `is_storable`, so a
                 * database of either generation answers `consu` for a non-service product and
                 * `service` for a service; `ProductMapper` records both columns and this reads
                 * the one both generations agree on.
                 */
                id: 'product_type', label: 'Kind of product', labelAr: 'نوع الصنف', group: 'catalogue',
                expressions: [
                    FactSource::SALES_LINES => ['key' => "coalesce(dim_product.product_type, 'unknown')", 'label' => "coalesce(dim_product.product_type, 'unknown')", 'joins' => [$productJoin]],
                    FactSource::INVOICE_LINES => ['key' => "coalesce(dim_product.product_type, 'unknown')", 'label' => "coalesce(dim_product.product_type, 'unknown')", 'joins' => [$productJoin]],
                    FactSource::PURCHASE_LINES => ['key' => "coalesce(dim_product.product_type, 'unknown')", 'label' => "coalesce(dim_product.product_type, 'unknown')", 'joins' => [$productJoin]],
                    FactSource::INVENTORY => ['key' => "coalesce(dim_product.product_type, 'unknown')", 'label' => "coalesce(dim_product.product_type, 'unknown')", 'joins' => [$productJoin]],
                ],
                valueLabels: [
                    'service' => ['en' => 'Service', 'ar' => 'خدمة'],
                    'consu' => ['en' => 'Goods', 'ar' => 'سلعة'],
                    // Odoo before 19 called a stock-tracked good `product`; 19 calls it `consu`
                    // and marks it storable. Both words appear in a mirror that has seen both.
                    'product' => ['en' => 'Goods (stock tracked)', 'ar' => 'سلعة (متتبَّعة بالمخزون)'],
                    'combo' => ['en' => 'Combination', 'ar' => 'باقة'],
                    'unknown' => ['en' => 'Kind not recorded', 'ar' => 'النوع غير مسجَّل'],
                ],
            ),
            new DimensionDefinition(
                id: 'customer', label: 'Customer', labelAr: 'العميل', group: 'business',
                expressions: [
                    FactSource::SALES_LINES => ['key' => $pair('coalesce(h.commercial_partner_odoo_id, h.partner_odoo_id)'), 'label' => 'coalesce(dim_partner.display_name, dim_partner.name, h.partner_name)', 'joins' => [$partnerJoin('coalesce(h.commercial_partner_odoo_id, h.partner_odoo_id)')]],
                    FactSource::SALES_ORDERS => ['key' => $pair('coalesce(f.commercial_partner_odoo_id, f.partner_odoo_id)'), 'label' => 'coalesce(dim_partner.display_name, dim_partner.name, f.partner_name)', 'joins' => [$partnerJoin('coalesce(f.commercial_partner_odoo_id, f.partner_odoo_id)')]],
                    FactSource::SUBSCRIPTIONS => ['key' => $pair('coalesce(f.commercial_partner_odoo_id, f.partner_odoo_id)'), 'label' => 'coalesce(dim_partner.display_name, dim_partner.name, f.partner_name)', 'joins' => [$partnerJoin('coalesce(f.commercial_partner_odoo_id, f.partner_odoo_id)')]],
                    FactSource::INVOICE_LINES => ['key' => $pair('coalesce(h.commercial_partner_odoo_id, h.partner_odoo_id)'), 'label' => 'coalesce(dim_partner.display_name, dim_partner.name, h.partner_name)', 'joins' => [$partnerJoin('coalesce(h.commercial_partner_odoo_id, h.partner_odoo_id)')]],
                    FactSource::INVOICES => ['key' => $pair('coalesce(f.commercial_partner_odoo_id, f.partner_odoo_id)'), 'label' => 'coalesce(dim_partner.display_name, dim_partner.name, f.partner_name)', 'joins' => [$partnerJoin('coalesce(f.commercial_partner_odoo_id, f.partner_odoo_id)')]],
                    /*
                     * The invoicing parent, as the other four sources read it. `payments` carries
                     * no commercial-partner column of its own — Odoo does not write one on
                     * `account.payment` — so the parent comes off the partner row the label is
                     * already joined for, falling back to the contact when the mirror has not
                     * reached that partner or the partner is itself the parent.
                     *
                     * Keyed on the contact, a company trading through three site contacts was
                     * three customers in a collections breakdown, each holding a third of its
                     * money, and ranked below single-contact customers that had paid less.
                     */
                    FactSource::PAYMENTS => [
                        'key' => $pair('coalesce(dim_partner.commercial_partner_odoo_id, f.partner_odoo_id)'),
                        // Labelled from the parent, for the reason `$parentJoin` gives: keyed on
                        // the parent and labelled from the contact, a company paying through its
                        // Salmiya branch grouped correctly under one row and that row was called
                        // "Salmiya branch". `CollectionsDefinitionTest` pins the name as well as
                        // the grouping now.
                        'label' => 'coalesce(dim_parent.display_name, dim_parent.name, dim_partner.display_name, dim_partner.name, f.partner_name)',
                        'joins' => [$partnerJoin('f.partner_odoo_id'), $parentJoin('coalesce(dim_partner.commercial_partner_odoo_id, f.partner_odoo_id)')],
                    ],
                    /*
                     * The customer a delivery was going to, read exactly as the payments arm reads
                     * the one that paid: `shipments` carries no commercial-partner column either,
                     * so the invoicing parent comes off the partner row and the label comes off
                     * the parent. A customer taking delivery at three of its own sites is one
                     * customer with three addresses, not three customers each a third as
                     * well-served.
                     */
                    FactSource::DELIVERIES => [
                        'key' => $pair('coalesce(dim_partner.commercial_partner_odoo_id, f.partner_odoo_id)'),
                        'label' => 'coalesce(dim_parent.display_name, dim_parent.name, dim_partner.display_name, dim_partner.name, f.partner_name)',
                        'joins' => [$partnerJoin('f.partner_odoo_id'), $parentJoin('coalesce(dim_partner.commercial_partner_odoo_id, f.partner_odoo_id)')],
                    ],
                    /*
                     * Who sent it back, keyed on the commercial partner like every other arm here.
                     * `inventory_movements.partner_odoo_id` is nullable — `stock.move` carries a
                     * partner only where the transfer had one, so a return recorded without the
                     * customer groups under a null key rather than under someone else's name.
                     *
                     * Offered on this source and not on a wider movements source, which is the
                     * whole reason returns are a source of their own: a sales reader grouping
                     * returns by counterparty is reading their own customers. The same grouping
                     * over every goods movement would have read the suppliers too.
                     */
                    FactSource::RETURNED_GOODS => [
                        'key' => $pair('coalesce(dim_partner.commercial_partner_odoo_id, f.partner_odoo_id)'),
                        'label' => 'coalesce(dim_parent.display_name, dim_parent.name, dim_partner.display_name, dim_partner.name)',
                        'joins' => [$partnerJoin('f.partner_odoo_id'), $parentJoin('coalesce(dim_partner.commercial_partner_odoo_id, f.partner_odoo_id)')],
                    ],
                ],
            ),
            new DimensionDefinition(
                id: 'salesperson', label: 'Salesperson', labelAr: 'مندوب المبيعات', group: 'business',
                expressions: [
                    FactSource::SALES_LINES => ['key' => $pair('h.salesperson_odoo_id'), 'label' => 'h.salesperson_name'],
                    FactSource::SALES_ORDERS => ['key' => $pair('f.salesperson_odoo_id'), 'label' => 'f.salesperson_name'],
                    FactSource::SUBSCRIPTIONS => ['key' => $pair('f.salesperson_odoo_id'), 'label' => 'f.salesperson_name'],
                ],
            ),
            new DimensionDefinition(
                id: 'sales_team', label: 'Sales team', labelAr: 'فريق المبيعات', group: 'business',
                expressions: [
                    FactSource::SALES_LINES => ['key' => $pair('h.team_odoo_id'), 'label' => 'h.team_name'],
                    FactSource::SALES_ORDERS => ['key' => $pair('f.team_odoo_id'), 'label' => 'f.team_name'],
                    FactSource::SUBSCRIPTIONS => ['key' => $pair('f.team_odoo_id'), 'label' => 'f.team_name'],
                ],
            ),
            new DimensionDefinition(
                id: 'country', label: 'Customer country', labelAr: 'دولة العميل', group: 'geography',
                expressions: [
                    FactSource::SALES_LINES => ['key' => 'dim_partner.country_code', 'label' => 'coalesce(dim_partner.country_name, dim_partner.country_code)', 'joins' => [$partnerJoin('coalesce(h.commercial_partner_odoo_id, h.partner_odoo_id)')]],
                    FactSource::SALES_ORDERS => ['key' => 'dim_partner.country_code', 'label' => 'coalesce(dim_partner.country_name, dim_partner.country_code)', 'joins' => [$partnerJoin('coalesce(f.commercial_partner_odoo_id, f.partner_odoo_id)')]],
                    FactSource::SUBSCRIPTIONS => ['key' => 'dim_partner.country_code', 'label' => 'coalesce(dim_partner.country_name, dim_partner.country_code)', 'joins' => [$partnerJoin('coalesce(f.commercial_partner_odoo_id, f.partner_odoo_id)')]],
                    FactSource::INVOICES => ['key' => 'dim_partner.country_code', 'label' => 'coalesce(dim_partner.country_name, dim_partner.country_code)', 'joins' => [$partnerJoin('coalesce(f.commercial_partner_odoo_id, f.partner_odoo_id)')]],
                    FactSource::INVOICE_LINES => ['key' => 'dim_partner.country_code', 'label' => 'coalesce(dim_partner.country_name, dim_partner.country_code)', 'joins' => [$partnerJoin('coalesce(h.commercial_partner_odoo_id, h.partner_odoo_id)')]],
                ],
            ),
            /*
             * Where goods and services are bought from. The supplier's own country where its
             * parent record has one, since a purchase is placed with a contact of the supplier and
             * the country is the supplier's.
             */
            new DimensionDefinition(
                id: 'supplier_country', label: 'Supplier country', labelAr: 'دولة المورّد', group: 'geography',
                expressions: array_map(static fn (string $partner): array => [
                    'key' => 'coalesce(dim_parent.country_code, dim_partner.country_code)',
                    'label' => 'coalesce(dim_parent.country_name, dim_parent.country_code, dim_partner.country_name, dim_partner.country_code)',
                    'joins' => [$partnerJoin($partner), $parentJoin("coalesce(dim_partner.commercial_partner_odoo_id, {$partner})")],
                ], [
                    FactSource::PURCHASE_LINES => 'h.partner_odoo_id',
                    FactSource::PURCHASE_ORDERS => 'f.partner_odoo_id',
                    FactSource::RECEIPTS => 'f.partner_odoo_id',
                ]),
            ),
            new DimensionDefinition(
                id: 'city', label: 'Customer city', labelAr: 'مدينة العميل', group: 'geography',
                expressions: [
                    FactSource::SALES_LINES => ['key' => 'dim_partner.city', 'label' => 'dim_partner.city', 'joins' => [$partnerJoin('coalesce(h.commercial_partner_odoo_id, h.partner_odoo_id)')]],
                    FactSource::SALES_ORDERS => ['key' => 'dim_partner.city', 'label' => 'dim_partner.city', 'joins' => [$partnerJoin('coalesce(f.commercial_partner_odoo_id, f.partner_odoo_id)')]],
                    FactSource::SUBSCRIPTIONS => ['key' => 'dim_partner.city', 'label' => 'dim_partner.city', 'joins' => [$partnerJoin('coalesce(f.commercial_partner_odoo_id, f.partner_odoo_id)')]],
                ],
            ),
            /*
             * The state, emirate or governorate on the customer's address, in Odoo's words and with
             * the country it writes behind each: "Wyoming (US)".
             */
            new DimensionDefinition(
                id: 'customer_state', label: 'Customer state', labelAr: 'ولاية العميل أو محافظته', group: 'geography',
                expressions: array_map(static fn (string $partner): array => [
                    'key' => 'dim_partner.state_name', 'label' => 'dim_partner.state_name', 'joins' => [$partnerJoin($partner)],
                ], $soldTo),
            ),
            new DimensionDefinition(
                id: 'customer_kind', label: 'Business or individual', labelAr: 'منشأة أو فرد', group: 'business',
                expressions: array_map(static fn (string $partner): array => [
                    'key' => CustomerKind::sql('dim_partner'), 'label' => CustomerKind::sql('dim_partner'), 'joins' => [$partnerJoin($partner)],
                ], $soldTo),
                valueLabels: $words(CustomerKind::ALL, CustomerKind::class),
            ),
            new DimensionDefinition(
                id: 'currency', label: 'Transaction currency', labelAr: 'عملة المعاملة', group: 'finance',
                expressions: [
                    FactSource::SALES_LINES => ['key' => 'f.currency_code', 'label' => 'f.currency_code'],
                    FactSource::SALES_ORDERS => ['key' => 'f.currency_code', 'label' => 'f.currency_code'],
                    FactSource::SUBSCRIPTIONS => ['key' => 'f.currency_code', 'label' => 'f.currency_code'],
                    FactSource::INVOICE_LINES => ['key' => 'f.currency_code', 'label' => 'f.currency_code'],
                    FactSource::INVOICES => ['key' => 'f.currency_code', 'label' => 'f.currency_code'],
                    FactSource::PAYMENTS => ['key' => 'f.currency_code', 'label' => 'f.currency_code'],
                    FactSource::PURCHASE_LINES => ['key' => 'f.currency_code', 'label' => 'f.currency_code'],
                    FactSource::PURCHASE_ORDERS => ['key' => 'f.currency_code', 'label' => 'f.currency_code'],
                ],
            ),
            new DimensionDefinition(
                id: 'expense_category', label: 'Expense category', labelAr: 'تصنيف المصروف', group: 'finance',
                expressions: [
                    /*
                     * What the money went on, as this company classified its own chart.
                     *
                     * Joined on the account alone, for the reason `ExpenseClassification::constrain`
                     * sets out at length: a local account id already names one account on one
                     * connection, there is at most one classification row per account, and a chart
                     * Odoo shares between companies is mirrored as a single row whose `company_id`
                     * is an artifact of sync order. Adding the company to this join would give the
                     * same shared account two different categories depending on which company's
                     * line was being grouped.
                     *
                     * `coalesce(..., 'other')` is what keeps a grouped report adding up. An
                     * expense account nobody has classified yet is not absent from the report; it
                     * is `other`, which the catalogue describes as "not a judgement about the
                     * spending, a statement that nobody has said what it is". Leaving it out would
                     * make the rows silently short of the total beside them.
                     *
                     * The key is emitted raw, as `invoice_status` and `delivery_status` are, and
                     * translated by `StatusLabels::EXPENSE_CATEGORY` for an export and by the apps
                     * for a screen.
                     */
                    FactSource::OPERATING_EXPENSE_LINES => [
                        'key' => "coalesce(dim_expense_category.category, 'other')",
                        'label' => "coalesce(dim_expense_category.category, 'other')",
                        'joins' => [[
                            'alias' => 'dim_expense_category',
                            'sql' => 'left join expense_account_categories as dim_expense_category'
                                .' on dim_expense_category.accounting_account_id = f.accounting_account_id',
                        ]],
                    ],
                ],
            ),
            new DimensionDefinition(
                id: 'revenue_category', label: 'Revenue category', labelAr: 'تصنيف الإيراد', group: 'finance',
                expressions: [
                    /*
                     * Where the money came from, as this company classified its own chart.
                     *
                     * Built exactly as `expense_category` above is, and every reason given there
                     * holds here: joined on the account alone because a local account id already
                     * names one account on one connection; `coalesce(..., 'other')` because an
                     * income account nobody has classified is not absent from the report but
                     * unclassified in it, and leaving it out would make the rows silently short of
                     * the total beside them; the key emitted raw and translated by
                     * `StatusLabels::REVENUE_CATEGORY` for an export and by the apps for a screen.
                     *
                     * This is the dimension V3 §37's revenue-category budgets are measured over.
                     * Until it existed, that scope was declared and refused by name.
                     */
                    FactSource::INCOME_LINES => [
                        'key' => "coalesce(dim_revenue_category.category, 'other')",
                        'label' => "coalesce(dim_revenue_category.category, 'other')",
                        'joins' => [[
                            'alias' => 'dim_revenue_category',
                            'sql' => 'left join revenue_account_categories as dim_revenue_category'
                                .' on dim_revenue_category.accounting_account_id = f.accounting_account_id',
                        ]],
                    ],
                ],
            ),
            new DimensionDefinition(
                id: 'invoice_status', label: 'Invoicing status', labelAr: 'حالة الفوترة', group: 'status',
                expressions: [
                    FactSource::SALES_LINES => ['key' => 'h.invoice_status', 'label' => 'h.invoice_status'],
                    FactSource::SALES_ORDERS => ['key' => 'f.invoice_status', 'label' => 'f.invoice_status'],
                ],
                valueLabels: [
                    'upselling' => ['en' => 'Upselling opportunity', 'ar' => 'فرصة بيع إضافي'],
                    'invoiced' => ['en' => 'Fully invoiced', 'ar' => 'مفوتر بالكامل'],
                    'to invoice' => ['en' => 'To invoice', 'ar' => 'بانتظار الفوترة'],
                    'no' => ['en' => 'Nothing to invoice', 'ar' => 'لا شيء للفوترة'],
                ],
            ),
            new DimensionDefinition(
                id: 'delivery_status', label: 'Delivery status', labelAr: 'حالة التسليم', group: 'status',
                expressions: [
                    FactSource::SALES_LINES => ['key' => 'h.delivery_status', 'label' => 'h.delivery_status'],
                    FactSource::SALES_ORDERS => ['key' => 'f.delivery_status', 'label' => 'f.delivery_status'],
                ],
                valueLabels: [
                    'pending' => ['en' => 'Not delivered', 'ar' => 'لم يُسلَّم'],
                    'started' => ['en' => 'Started', 'ar' => 'بدأ التسليم'],
                    'partial' => ['en' => 'Partially delivered', 'ar' => 'سُلِّم جزئياً'],
                    'full' => ['en' => 'Fully delivered', 'ar' => 'سُلِّم بالكامل'],
                ],
            ),
            new DimensionDefinition(
                id: 'order_status', label: 'Order status', labelAr: 'حالة الطلب', group: 'status',
                expressions: [
                    FactSource::SALES_LINES => ['key' => 'h.state', 'label' => 'h.state'],
                    FactSource::SALES_ORDERS => ['key' => 'f.state', 'label' => 'f.state'],
                ],
                valueLabels: [
                    'draft' => ['en' => 'Quotation', 'ar' => 'عرض سعر'],
                    'sent' => ['en' => 'Quotation sent', 'ar' => 'عرض سعر مُرسل'],
                    'sale' => ['en' => 'Confirmed', 'ar' => 'مؤكد'],
                    'done' => ['en' => 'Locked', 'ar' => 'مقفل'],
                    'cancel' => ['en' => 'Cancelled', 'ar' => 'ملغى'],
                ],
            ),
            new DimensionDefinition(
                /*
                 * The transfer's own state, which is not `delivery_status`.
                 *
                 * `delivery_status` is a field on the sales order — Odoo's summary of how much of
                 * that order has gone out. This is the state of a single transfer. Adding a
                 * shipments arm to the other dimension would head one column with two different
                 * Odoo fields depending on which source the question happened to be answered
                 * from, so they stay apart.
                 *
                 * It earns its place by saying why something was not completed: a transfer still
                 * waiting on stock and one that is packed and ready are both missing from the
                 * on-time figure, and only one of them is the warehouse's to fix.
                 */
                id: 'transfer_status', label: 'Transfer status', labelAr: 'حالة التحويل', group: 'status',
                expressions: [
                    FactSource::DELIVERIES => ['key' => 'f.state', 'label' => 'f.state'],
                    FactSource::RECEIPTS => ['key' => 'f.state', 'label' => 'f.state'],
                ],
                // Odoo's own vocabulary for `stock.picking.state`, less `cancel`, which neither
                // source carries. Written out here rather than taken from a class because no
                // class in this codebase owns these words — the mirror stores Odoo's string.
                valueLabels: [
                    'draft' => ['en' => 'Draft', 'ar' => 'مسودة'],
                    'waiting' => ['en' => 'Waiting another operation', 'ar' => 'بانتظار عملية أخرى'],
                    'confirmed' => ['en' => 'Waiting for stock', 'ar' => 'بانتظار توفر المخزون'],
                    'assigned' => ['en' => 'Ready', 'ar' => 'جاهز'],
                    'done' => ['en' => 'Done', 'ar' => 'منتهٍ'],
                ],
            ),
            new DimensionDefinition(
                /*
                 * Which plan a subscription is on — what §17 calls revenue by plan.
                 *
                 * Keyed on the Odoo id rather than the mirror's own foreign key, because a
                 * database on Odoo 16.4 has no plan model to point at: `SalesOrderMapper` reads
                 * its `recurrence_id` into this column and its name into the label, and resolves
                 * no foreign key from it. Keying on `subscription_plan_id` would therefore group
                 * every subscription on those databases under one empty bucket.
                 */
                id: 'subscription_plan', label: 'Subscription plan', labelAr: 'خطة الاشتراك', group: 'business',
                expressions: [
                    FactSource::SUBSCRIPTIONS => ['key' => $pair('f.subscription_plan_odoo_id'), 'label' => 'f.subscription_plan_name'],
                ],
            ),
            new DimensionDefinition(
                /*
                 * How often it bills — §17's revenue by billing cycle.
                 *
                 * The key is the one `BillingPeriod::key()` computes, stored on the plan at sync
                 * time rather than derived here. A `CASE` over the unit and the interval could
                 * produce most of it, but not the part that matters: `tryFrom()` also reconciles
                 * Odoo 16's vocabulary with Odoo 17's, so that a database calling a cycle
                 * `quarterly` and one calling it `month`/3 land in the same bucket. That
                 * reconciliation lives in one class and the column carries its answer.
                 */
                id: 'billing_cycle', label: 'Billing cycle', labelAr: 'دورة الفوترة', group: 'business',
                expressions: [
                    FactSource::SUBSCRIPTIONS => [
                        'key' => 'dim_plan.billing_cycle_key',
                        'label' => 'dim_plan.billing_cycle_key',
                        'joins' => [['alias' => 'dim_plan', 'sql' => 'left join subscription_plans as dim_plan on dim_plan.id = f.subscription_plan_id']],
                    ],
                ],
                valueLabels: $cycleLabels,
            ),
            new DimensionDefinition(
                /*
                 * Where the subscription stands in its own life.
                 *
                 * Worth cutting by even though the revenue figures already restrict themselves to
                 * the running ones: it is how an owner sees that the figure fell because four
                 * contracts went to `6_churn` rather than because one was renewed into a
                 * successor. The words come from {@see SubscriptionState}, which is also what the
                 * metrics filter on, so the column and the figure cannot drift apart.
                 */
                id: 'subscription_state', label: 'Subscription stage', labelAr: 'مرحلة الاشتراك', group: 'status',
                expressions: [
                    FactSource::SUBSCRIPTIONS => ['key' => 'f.subscription_state', 'label' => 'f.subscription_state'],
                ],
                valueLabels: $stateLabels,
            ),
            new DimensionDefinition(
                id: 'payment_status', label: 'Payment status', labelAr: 'حالة السداد', group: 'status',
                expressions: [
                    FactSource::INVOICES => ['key' => 'f.payment_state', 'label' => 'f.payment_state'],
                    FactSource::INVOICE_LINES => ['key' => 'h.payment_state', 'label' => 'h.payment_state'],
                ],
                valueLabels: [
                    'not_paid' => ['en' => 'Not paid', 'ar' => 'غير مدفوعة'],
                    'in_payment' => ['en' => 'In payment', 'ar' => 'قيد السداد'],
                    'partial' => ['en' => 'Partially paid', 'ar' => 'مدفوعة جزئياً'],
                    'paid' => ['en' => 'Paid', 'ar' => 'مدفوعة'],
                    'reversed' => ['en' => 'Reversed', 'ar' => 'معكوسة'],
                    'invoicing_legacy' => ['en' => 'Legacy invoicing', 'ar' => 'فوترة قديمة'],
                    'blocked' => ['en' => 'Blocked', 'ar' => 'محجوبة'],
                ],
            ),
            new DimensionDefinition(
                id: 'document_type', label: 'Document type', labelAr: 'نوع المستند', group: 'status',
                expressions: [
                    FactSource::INVOICES => ['key' => 'f.move_type', 'label' => 'f.move_type'],
                    FactSource::INVOICE_LINES => ['key' => 'f.move_type', 'label' => 'f.move_type'],
                ],
                valueLabels: [
                    'out_invoice' => ['en' => 'Invoice', 'ar' => 'فاتورة'],
                    'out_refund' => ['en' => 'Credit note', 'ar' => 'إشعار دائن'],
                    'out_receipt' => ['en' => 'Receipt', 'ar' => 'إيصال'],
                    'in_invoice' => ['en' => 'Supplier bill', 'ar' => 'فاتورة مورّد'],
                    'in_refund' => ['en' => 'Supplier credit note', 'ar' => 'إشعار دائن من مورّد'],
                    'in_receipt' => ['en' => 'Purchase receipt', 'ar' => 'إيصال شراء'],
                ],
            ),
            // Odoo records the warehouse on the sales order, but this mirror does not yet carry
            // sale.order.warehouse_id, so a warehouse cut of sales would be a column of nulls.
            // Stock itself is warehouse-aware; the inventory surfaces use that directly.
            // Stock is warehouse-aware. Sales are not: Odoo records a warehouse on the sales order,
            // but this mirror does not carry sale.order.warehouse_id, so asking for revenue by
            // warehouse would return a column of nulls. The dimension is therefore offered on the
            // inventory source alone, and the engine refuses it elsewhere with a reason rather than
            // an empty table.
            new DimensionDefinition(
                id: 'warehouse', label: 'Warehouse', labelAr: 'المستودع', group: 'operations',
                expressions: [
                    FactSource::INVENTORY => ['key' => 'f.warehouse_id', 'label' => 'coalesce(dim_wh.name, dim_wh.code)', 'joins' => [['alias' => 'dim_wh', 'sql' => 'left join warehouses as dim_wh on dim_wh.id = f.warehouse_id']]],
                ],
            ),
            new DimensionDefinition(
                id: 'stock_location', label: 'Stock location', labelAr: 'موقع التخزين', group: 'operations',
                expressions: [
                    FactSource::INVENTORY => ['key' => 'f.inventory_location_id', 'label' => 'coalesce(dim_loc.complete_name, dim_loc.name)', 'joins' => [['alias' => 'dim_loc', 'sql' => 'left join inventory_locations as dim_loc on dim_loc.id = f.inventory_location_id']]],
                ],
            ),
            new DimensionDefinition(
                /*
                 * How long the stock on hand has left, §16's expiration analysis.
                 *
                 * This is a dimension and not a fact source, because the stock is already per lot:
                 * `inventory_balances` carries `inventory_lot_id`, so the quantity actually held in
                 * internal locations is a quant figure and the expiry date is one join away. Read
                 * the other way — summing `inventory_lots.product_qty` — it would be the quantity
                 * the lot was received in, which is neither what is left nor filtered to the
                 * owner's own locations.
                 *
                 * Being a dimension rather than a metric is the point: every inventory figure
                 * becomes expiry-aware at once, so the value of stock about to expire is
                 * `inventory_value` grouped by this, with the valuation honesty that figure
                 * already carries, and not a second valuation metric that has to repeat it.
                 *
                 * The bands are a presentation, stated openly and labelled, rather than a
                 * threshold hidden inside a figure. The owner's own `expiry_warning_days` rules
                 * decide what they are *alerted* about, which is a different question and is
                 * answered by `ExpiringStockDetector`; a report that silently used those rules
                 * would change shape per product and could not be totalled.
                 */
                id: 'expiry_window', label: 'Time to expiry', labelAr: 'المدة حتى انتهاء الصلاحية', group: 'operations',
                expressions: [
                    FactSource::INVENTORY => ['key' => $expiryBand, 'label' => $expiryBand, 'joins' => [$lotJoin]],
                ],
                valueLabels: [
                    'expired' => ['en' => 'Already expired', 'ar' => 'منتهية الصلاحية'],
                    'within_30' => ['en' => 'Within 30 days', 'ar' => 'خلال 30 يوماً'],
                    'within_90' => ['en' => 'Within 90 days', 'ar' => 'خلال 90 يوماً'],
                    'within_180' => ['en' => 'Within 180 days', 'ar' => 'خلال 180 يوماً'],
                    'later' => ['en' => 'More than 180 days', 'ar' => 'أكثر من 180 يوماً'],
                    'no_expiry' => ['en' => 'Lot carries no expiry date', 'ar' => 'الدفعة بلا تاريخ انتهاء'],
                    'not_tracked' => ['en' => 'Not tracked by lot', 'ar' => 'غير متتبَّعة بالدفعات'],
                ],
            ),
            /*
             * Tax dimensions. Each one answers a different question about the same posted
             * line, and the three are not interchangeable: a rate says what was charged, a
             * group says which line of a return it is filed on, and a category says what the
             * owner has declared it to be.
             */
            new DimensionDefinition(
                id: 'tax', label: 'Tax', labelAr: 'الضريبة', group: 'tax',
                expressions: [
                    FactSource::TAX_LINES => [
                        'key' => 'f.tax_id',
                        'label' => "coalesce(dim_tax.name, f.name, 'Unidentified tax')",
                        'joins' => [['alias' => 'dim_tax', 'sql' => 'left join taxes as dim_tax on dim_tax.id = f.tax_id']],
                    ],
                ],
            ),
            new DimensionDefinition(
                id: 'tax_group', label: 'Tax group', labelAr: 'مجموعة الضريبة', group: 'tax',
                expressions: [
                    FactSource::TAX_LINES => [
                        'key' => 'f.tax_group_id',
                        'label' => "coalesce(dim_tax_group.name, 'No group')",
                        'joins' => [['alias' => 'dim_tax_group', 'sql' => 'left join tax_groups as dim_tax_group on dim_tax_group.id = f.tax_group_id']],
                    ],
                ],
            ),
            new DimensionDefinition(
                id: 'tax_category', label: 'Reporting category', labelAr: 'الفئة التقريرية', group: 'tax',
                expressions: [
                    FactSource::TAX_LINES => [
                        // A tax the owner has not categorised groups under `unknown` rather
                        // than being folded into whichever category would look tidiest.
                        'key' => "coalesce(dim_tax_cat.category, 'unknown')",
                        'label' => "coalesce(dim_tax_cat.category, 'unknown')",
                        'joins' => [['alias' => 'dim_tax_cat', 'sql' => 'left join tax_category_assignments as dim_tax_cat on dim_tax_cat.tax_id = f.tax_id']],
                    ],
                ],
                valueLabels: $words(TaxCategory::ALL, TaxCategory::class),
            ),
            new DimensionDefinition(
                id: 'tax_classification', label: 'What Odoo recorded', labelAr: 'ما سجَّله أودو', group: 'tax',
                expressions: [
                    FactSource::TAX_LINES => [
                        'key' => "coalesce(dim_tax.classification, 'unknown')",
                        'label' => "coalesce(dim_tax.classification, 'unknown')",
                        'joins' => [['alias' => 'dim_tax', 'sql' => 'left join taxes as dim_tax on dim_tax.id = f.tax_id']],
                    ],
                ],
                valueLabels: $words(TaxClassification::ALL, TaxClassification::class),
            ),
            new DimensionDefinition(
                id: 'tax_direction', label: 'Collected or paid', labelAr: 'محصَّلة أم مدفوعة', group: 'tax',
                expressions: [
                    FactSource::TAX_LINES => [
                        'key' => "CASE WHEN f.move_type IN ('out_invoice','out_refund','out_receipt') THEN 'collected' ELSE 'paid' END",
                        'label' => "CASE WHEN f.move_type IN ('out_invoice','out_refund','out_receipt') THEN 'collected' ELSE 'paid' END",
                        'joins' => [],
                    ],
                ],
                valueLabels: [
                    'collected' => ['en' => 'Collected from customers', 'ar' => 'محصَّلة من العملاء'],
                    'paid' => ['en' => 'Paid to suppliers', 'ar' => 'مدفوعة للموردين'],
                ],
            ),
            new DimensionDefinition(
                /*
                 * One label for both sides of the trade, deliberately.
                 *
                 * A tax line belongs to a customer invoice or to a supplier bill, and the
                 * partner column is the same column in both cases. Offering this as
                 * `customer` would head a column of suppliers "Customer" the moment somebody
                 * grouped supplier tax by partner, and offering it twice under two names
                 * would make the mislabelling available in two places instead of one. The
                 * reports that are about one side say so in their own title and narrow the
                 * rows to it; grouped on its own, the column tells the truth about what it
                 * holds.
                 */
                id: 'counterparty', label: 'Customer or supplier', labelAr: 'العميل أو المورّد', group: 'business',
                expressions: [
                    FactSource::TAX_LINES => [
                        'key' => $pair('coalesce(h.commercial_partner_odoo_id, h.partner_odoo_id)'),
                        'label' => "coalesce(dim_partner.display_name, dim_partner.name, h.partner_name, 'Unnamed')",
                        'joins' => [$partnerJoin('coalesce(h.commercial_partner_odoo_id, h.partner_odoo_id)')],
                    ],
                ],
            ),
            /*
             * The supplier, keyed the way the customer is: on Odoo's commercial partner.
             *
             * `purchase_orders` carries no `commercial_partner_odoo_id` of its own — Odoo does not
             * write one on `purchase.order` — so the invoicing parent comes off the partner row
             * this dimension already joins for its label, exactly as the payments arm of
             * `customer` does. Keyed on the contact instead, a supplier billed through three of
             * its own branches would read as three suppliers, each holding a third of the spend
             * and each ranked below single-contact suppliers that were paid less.
             */
            new DimensionDefinition(
                id: 'supplier', label: 'Supplier', labelAr: 'المورّد', group: 'business',
                expressions: [
                    FactSource::PURCHASE_LINES => [
                        'key' => $pair('coalesce(dim_partner.commercial_partner_odoo_id, h.partner_odoo_id)'),
                        'label' => "coalesce(dim_parent.display_name, dim_parent.name, dim_partner.display_name, dim_partner.name, h.partner_name, 'Unnamed')",
                        'joins' => [$partnerJoin('h.partner_odoo_id'), $parentJoin('coalesce(dim_partner.commercial_partner_odoo_id, h.partner_odoo_id)')],
                    ],
                    FactSource::PURCHASE_ORDERS => [
                        'key' => $pair('coalesce(dim_partner.commercial_partner_odoo_id, f.partner_odoo_id)'),
                        'label' => "coalesce(dim_parent.display_name, dim_parent.name, dim_partner.display_name, dim_partner.name, f.partner_name, 'Unnamed')",
                        'joins' => [$partnerJoin('f.partner_odoo_id'), $parentJoin('coalesce(dim_partner.commercial_partner_odoo_id, f.partner_odoo_id)')],
                    ],
                    // The supplier a receipt came from, keyed and labelled as the order arms are.
                    // This is the arm that makes supplier reliability readable per supplier, which
                    // is what §16 asks of supplier performance: a rate for the business as a whole
                    // says something is wrong without saying who to call about it.
                    FactSource::RECEIPTS => [
                        'key' => $pair('coalesce(dim_partner.commercial_partner_odoo_id, f.partner_odoo_id)'),
                        'label' => "coalesce(dim_parent.display_name, dim_parent.name, dim_partner.display_name, dim_partner.name, f.partner_name, 'Unnamed')",
                        'joins' => [$partnerJoin('f.partner_odoo_id'), $parentJoin('coalesce(dim_partner.commercial_partner_odoo_id, f.partner_odoo_id)')],
                    ],
                ],
            ),
            new DimensionDefinition(
                /*
                 * Which journal the money came through, §19's "payment methods where available".
                 *
                 * Odoo records a payment method on `account.payment.method.line`, which this
                 * mirror does not carry. What it does carry is the journal, by id and by type, and
                 * the journal is how an owner actually separates ways of being paid: a KNET
                 * journal, a cash drawer, a bank account. Labelled from the journal's own name
                 * where the mirror has reached it, because that is the word the owner chose in
                 * Odoo, and from the journal type where it has not — `bank` and `cash` are
                 * coarser than a name and still true.
                 *
                 * Named for the journal rather than for the method, because calling a journal a
                 * payment method would be the mislabel this registry keeps having to undo: two
                 * methods can share one journal, and a report headed "Payment method" would be
                 * claiming a distinction the records do not hold.
                 */
                id: 'payment_journal', label: 'Received through', labelAr: 'وردت عبر', group: 'finance',
                expressions: [
                    FactSource::PAYMENTS => [
                        'key' => $pair('f.journal_odoo_id'),
                        'label' => "coalesce(dim_journal.name, f.journal_type, 'Not recorded')",
                        'joins' => [[
                            'alias' => 'dim_journal',
                            'sql' => 'left join journals as dim_journal on dim_journal.odoo_id = f.journal_odoo_id'
                                .' and dim_journal.odoo_connection_id = f.odoo_connection_id',
                        ]],
                    ],
                ],
            ),
            new DimensionDefinition(
                /*
                 * What the money went on, read off the account the bookkeeper posted it to.
                 *
                 * §18's operating expenses were never a missing figure — the dashboard has
                 * published the total since V2 — and this is the thing an owner asks the moment
                 * they see it. The chart of accounts is the business's own answer to "on what",
                 * written by whoever set the books up, and it is already mirrored: every line
                 * carries `accounting_account_id`, and `accounting_accounts` carries the code and
                 * the name the owner chose.
                 *
                 * Keyed on the local row id and not on the code. Two companies keep two charts,
                 * and in a consolidated report an account coded 6100 in one is not the same
                 * account as 6100 in the other; keying on the code would silently add two
                 * unrelated accounts into one row. Where the mirror has not reached the account
                 * itself, the line's own denormalised code still names it, which is coarser than
                 * a name and still true.
                 */
                id: 'account', label: 'Account', labelAr: 'الحساب', group: 'finance',
                expressions: [
                    FactSource::OPERATING_EXPENSE_LINES => [
                        'key' => 'f.accounting_account_id',
                        'label' => "coalesce(dim_account.code || ' ' || dim_account.name, f.account_code, 'Not recorded')",
                        'joins' => [[
                            'alias' => 'dim_account',
                            'sql' => 'left join accounting_accounts as dim_account on dim_account.id = f.accounting_account_id',
                        ]],
                    ],
                    /*
                     * The same expression over the income side of the ledger, added with
                     * `FactSource::INCOME_LINES` for §37.
                     *
                     * Keyed on the mirror's own row id and not on the account code, which is what
                     * keeps two companies' charts apart: both may code product sales 4000 and both
                     * may call it that, and keying on the code would add two unrelated accounts
                     * into one row. The label falls back to the line's denormalised code where the
                     * mirror has not reached the account itself - coarser than a name, and true.
                     */
                    FactSource::INCOME_LINES => [
                        'key' => 'f.accounting_account_id',
                        'label' => "coalesce(dim_account.code || ' ' || dim_account.name, f.account_code, 'Not recorded')",
                        'joins' => [[
                            'alias' => 'dim_account',
                            'sql' => 'left join accounting_accounts as dim_account on dim_account.id = f.accounting_account_id',
                        ]],
                    ],
                ],
            ),
            new DimensionDefinition(
                id: 'fiscal_position', label: 'Fiscal position', labelAr: 'الوضع الضريبي', group: 'tax',
                expressions: [
                    FactSource::TAX_LINES => [
                        'key' => 'h.fiscal_position_id',
                        'label' => "coalesce(dim_fiscal.name, 'None recorded')",
                        'joins' => [['alias' => 'dim_fiscal', 'sql' => 'left join fiscal_positions as dim_fiscal on dim_fiscal.id = h.fiscal_position_id']],
                    ],
                    FactSource::INVOICE_LINES => [
                        'key' => 'h.fiscal_position_id',
                        'label' => "coalesce(dim_fiscal.name, 'None recorded')",
                        'joins' => [['alias' => 'dim_fiscal', 'sql' => 'left join fiscal_positions as dim_fiscal on dim_fiscal.id = h.fiscal_position_id']],
                    ],
                ],
            ),
            new DimensionDefinition(
                id: 'sales_channel', label: 'Sales channel', labelAr: 'قناة البيع', group: 'business',
                expressions: [],
                unavailable: [
                    'en' => 'No sales channel field is imported from Odoo. Sales team is the closest dimension this mirror supports.',
                    'ar' => 'لا يوجد حقل لقناة البيع مستورد من أودو. وأقرب بُعد تدعمه النسخة المحلية هو فريق المبيعات.',
                ],
            ),
        ];

        $keyed = [];

        foreach (ToldDimensions::beside($definitions) as $definition) {
            $keyed[$definition->id] = $definition;
        }

        return $keyed;
    }
}
