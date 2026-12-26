<?php

declare(strict_types=1);

namespace App\Domain\Navigation;

use App\Domain\Access\Permissions;

/**
 * Every record list a figure can be opened into, declared once.
 *
 * V3 §20 asks for a shared drilldown registry. Two things were already shared and neither was a
 * registry: `MetricDefinition::$drilldown` and `ReportDefinition::$drilldown`, both free-form
 * strings, both serialised into the API, both validated by nothing. They had drifted into two
 * vocabularies — 62 metrics said `purchase-orders`, `invoices`, `customers`, while eleven reports
 * said `purchase_order`, `invoice`, `customer` — and seven metrics named `stock`, which is neither
 * a route nor a page. Nothing failed, because nothing read them: the front end never used either
 * one to navigate. The first client to try would have found a third of the links broken.
 *
 * So this registry is the vocabulary, and `DrilldownRegistryTest` is what keeps it one vocabulary:
 * every string either registry declares must name a target here, every target's route must exist,
 * and every target's permission must be the one that route's own middleware enforces. That last
 * check is the point of writing the permission down at all — a figure must never offer a reader a
 * destination the router will refuse them, which is a worse experience than offering nothing.
 *
 * Route names carry the `api.v1.` prefix the route file's own group applies, and are written out
 * in full rather than assembled from it, so that grepping for a route name finds every place it
 * is declared.
 *
 * What a target does NOT carry is company and connection scope. §20 asks for it, and the honest
 * answer is that it is not a drilldown's to declare: every one of these endpoints reads a model
 * carrying `CompanyScoped`, whose global scope fails closed, and every controller re-checks the
 * resolved scope besides. A drilldown that carried its own scope would be a second answer to a
 * question already answered structurally, and `IsolationGateTest` exists to prove the first answer
 * holds — including, since §49, that a drilldown cannot leave the scope it started in.
 */
final class DrilldownRegistry
{
    /** What connected sources told. It is offered where one of them can be asked at all. */
    public const TOLD_FACTS = 'told_facts';

    /** @var array<string, DrilldownTarget>|null */
    private static ?array $targets = null;

    /** @return array<string, DrilldownTarget> */
    public static function all(): array
    {
        return self::$targets ??= self::build();
    }

    public static function valid(string $id): bool
    {
        return isset(self::all()[$id]);
    }

    public static function get(string $id): DrilldownTarget
    {
        return self::all()[$id] ?? throw new \InvalidArgumentException("Unknown drilldown target '{$id}'.");
    }

    /** Only for tests that mutate the registry; the catalogue is otherwise immutable. */
    public static function flush(): void
    {
        self::$targets = null;
    }

    /** @return array<string, DrilldownTarget> */
    private static function build(): array
    {
        /*
         * Status filters are deliberately absent from these maps. `state` on orders and
         * `payment_state` on invoices take a list rather than a scalar, so mapping a dimension
         * onto them would hand a client a parameter name whose encoding this registry has not
         * stated and no test has exercised. The counterparty, the company and the product are the
         * filters a drilldown actually needs to preserve its context, and those are all scalars.
         *
         * `product` is absent from payments and transfers because neither record one. A payment
         * settles a document and not a line; a transfer carries lines this mirror does not read
         * into `stock.move.line`. Declaring the filter and having it ignored would be worse than
         * not declaring it: a product page would show every payment the customer ever made under
         * a heading saying they were for that product.
         */
        $targets = [
            new DrilldownTarget(
                id: 'orders',
                label: 'Sales orders',
                labelAr: 'طلبات البيع',
                route: 'api.v1.orders.index',
                detailRoute: 'api.v1.orders.show',
                permission: Permissions::SALES_VIEW,
                filters: [
                    'customer' => 'commercial_partner_odoo_id',
                    'company' => 'company_id',
                    'salesperson' => 'salesperson_odoo_id',
                    'product' => 'product_id',
                ],
            ),
            new DrilldownTarget(
                /*
                 * The subscriptions among the sales orders — V3 §17's figures open into this.
                 *
                 * Shares the orders route and pins the filter, exactly as `returns` shares the
                 * deliveries route: on this Odoo shape a subscription IS a sales order, so a
                 * separate endpoint would be a second query over one table. `ranged` is false
                 * because every subscription figure is a snapshot of how things stand now —
                 * carrying a figure's period over would list the subscriptions *ordered* in that
                 * month, which is a different set from the ones the figure counted and would read
                 * as the figure disagreeing with its own record list.
                 */
                id: 'subscriptions',
                label: 'Subscriptions',
                labelAr: 'الاشتراكات',
                route: 'api.v1.orders.index',
                detailRoute: 'api.v1.orders.show',
                permission: Permissions::SALES_VIEW,
                filters: [
                    'customer' => 'commercial_partner_odoo_id',
                    'company' => 'company_id',
                    'salesperson' => 'salesperson_odoo_id',
                ],
                ranged: false,
                fixed: ['subscriptions' => '1'],
            ),
            new DrilldownTarget(
                id: 'invoices',
                label: 'Invoices',
                labelAr: 'الفواتير',
                route: 'api.v1.invoices.index',
                detailRoute: 'api.v1.invoices.show',
                permission: Permissions::FINANCE_VIEW,
                filters: [
                    'customer' => 'commercial_partner_odoo_id',
                    'supplier' => 'commercial_partner_odoo_id',
                    'company' => 'company_id',
                    'product' => 'product_id',
                ],
            ),
            new DrilldownTarget(
                id: 'payments',
                label: 'Payments',
                labelAr: 'المدفوعات',
                route: 'api.v1.payments.index',
                detailRoute: 'api.v1.payments.show',
                permission: Permissions::FINANCE_VIEW,
                filters: [
                    'customer' => 'commercial_partner_odoo_id',
                    'supplier' => 'commercial_partner_odoo_id',
                    'company' => 'company_id',
                ],
            ),
            new DrilldownTarget(
                id: 'customers',
                label: 'Customers',
                labelAr: 'العملاء',
                route: 'api.v1.customers.index',
                detailRoute: 'api.v1.customers.show',
                permission: Permissions::SALES_VIEW_CUSTOMERS,
                filters: ['company' => 'company_id'],
            ),
            new DrilldownTarget(
                id: 'suppliers',
                label: 'Suppliers',
                labelAr: 'الموردون',
                route: 'api.v1.suppliers.index',
                detailRoute: 'api.v1.suppliers.show',
                permission: Permissions::PURCHASES_VIEW,
                filters: ['company' => 'company_id'],
            ),
            new DrilldownTarget(
                id: 'products',
                label: 'Products',
                labelAr: 'المنتجات',
                route: 'api.v1.products.index',
                detailRoute: 'api.v1.products.show',
                permission: Permissions::PRODUCTS_VIEW,
                filters: [
                    'brand' => 'brand_id',
                    'company' => 'company_id',
                ],
            ),
            new DrilldownTarget(
                id: 'purchase-orders',
                label: 'Purchase orders',
                labelAr: 'أوامر الشراء',
                route: 'api.v1.purchase-orders.index',
                detailRoute: 'api.v1.purchase-orders.show',
                permission: Permissions::PURCHASES_VIEW,
                filters: [
                    'supplier' => 'commercial_partner_odoo_id',
                    'company' => 'company_id',
                    'product' => 'product_id',
                ],
            ),
            new DrilldownTarget(
                id: 'deliveries',
                label: 'Transfers',
                labelAr: 'التحويلات',
                route: 'api.v1.deliveries.index',
                detailRoute: 'api.v1.deliveries.show',
                permission: Permissions::INVENTORY_VIEW,
                filters: [
                    'customer' => 'commercial_partner_odoo_id',
                    'supplier' => 'commercial_partner_odoo_id',
                    'company' => 'company_id',
                ],
            ),
            /*
             * The same endpoint as `deliveries`, asking it a narrower question.
             *
             * A returns figure opening the whole transfers list would hand a reader a list its own
             * total is a small part of, and leave them to find the returns in it. `returns=1` is
             * the parameter that narrows it, and it travels in `fixed` because it is not a
             * grouping: whatever the figure was cut by, the destination is still returns.
             *
             * The permission is `inventory.view` because that is what the route's middleware
             * enforces, and `DrilldownRegistryTest` holds this field to the router rather than to
             * intent. What the endpoint then does with `returns=1` is let a `sales.view` holder
             * reach the incoming transfers that are customer returns, which is the exception the
             * controller explains at length — but the door is still the door.
             */
            new DrilldownTarget(
                id: 'returns',
                label: 'Returns',
                labelAr: 'المرتجعات',
                route: 'api.v1.deliveries.index',
                detailRoute: 'api.v1.deliveries.show',
                permission: Permissions::INVENTORY_VIEW,
                filters: [
                    'customer' => 'commercial_partner_odoo_id',
                    'company' => 'company_id',
                ],
                fixed: ['returns' => '1'],
            ),
            /*
             * Stock is the one target with no detail page and no period. A quant is not a document
             * an owner opens — there is nothing in it that the row did not already show — and a
             * balance has no from and to, which is why `FactSource::INVENTORY` ignores the range
             * too. Mapping `from` and `to` onto it would hand back a filtered list that answered a
             * different question from the figure that was clicked.
             */
            new DrilldownTarget(
                id: 'stock',
                label: 'Stock on hand',
                labelAr: 'المخزون الموجود فعلياً',
                route: 'api.v1.inventory.balances',
                detailRoute: null,
                permission: Permissions::INVENTORY_VIEW,
                filters: [
                    'product' => 'product_id',
                    'warehouse' => 'warehouse_id',
                    'company' => 'company_id',
                ],
                ranged: false,
            ),

            /*
             * The journal lines behind a financial figure — V3 §26's drilldown into source
             * transactions, and the target §18's expense breakdown had nowhere to send a reader
             * until now. The permission for journal lines is what the route enforces, which is what this has to
             * declare for `DrilldownRegistryTest` to hold the two in step; the rows a reader
             * actually gets are narrowed further by `LedgerDisclosure`, so a link offered here
             * never 403s but can legitimately return a segment of the book rather than all of it.
             *
             * `account` is the filter that makes the expense breakdown clickable: a row reading
             * "6100 Rent — 1,200" opens the four postings that make it up.
             */
            'ledger-lines' => new DrilldownTarget(
                id: 'ledger-lines',
                label: 'Journal lines',
                labelAr: 'بنود القيود',
                route: 'api.v1.ledger.entry-lines',
                detailRoute: null,
                permission: Permissions::FINANCE_VIEW_JOURNAL_DETAILS,
                filters: [
                    'account' => 'accounting_account_id',
                    'company' => 'company_id',
                ],
            ),

            /*
             * The records of the Legal Center, which the legal reports open into row by row. They
             * are this platform's own and not the mirror's, so no metric counts them and no
             * dimension narrows them. None has a period to carry: a register says how things stand
             * now, and a duty that fell due last month and is still open belongs in it.
             */
            new DrilldownTarget(
                id: 'legal-obligations',
                label: 'Legal duties',
                labelAr: 'الالتزامات القانونية',
                route: 'api.v1.legal.obligations.index',
                detailRoute: 'api.v1.legal.obligations.show',
                permission: Permissions::LEGAL_VIEW,
                ranged: false,
            ),
            new DrilldownTarget(
                id: 'legal-documents',
                label: 'Legal papers',
                labelAr: 'المستندات القانونية',
                route: 'api.v1.legal.entities.documents.index',
                detailRoute: 'api.v1.legal.entities.documents.show',
                permission: Permissions::LEGAL_VIEW,
                ranged: false,
                under: 'entity',
            ),
            new DrilldownTarget(
                id: 'legal-rule-versions',
                label: 'Rules',
                labelAr: 'القواعد',
                route: 'api.v1.legal.rules.in-force',
                detailRoute: 'api.v1.legal.rule-versions.show',
                permission: Permissions::LEGAL_VIEW,
                ranged: false,
            ),
            new DrilldownTarget(
                id: 'legal-cases',
                label: 'Cases',
                labelAr: 'القضايا',
                route: 'api.v1.legal.entities.cases.index',
                detailRoute: 'api.v1.legal.entities.cases.show',
                permission: Permissions::LEGAL_VIEW,
                ranged: false,
                under: 'entity',
            ),
            new DrilldownTarget(
                id: 'legal-filings',
                label: 'Filings',
                labelAr: 'الإقرارات',
                route: 'api.v1.legal.filings.index',
                detailRoute: 'api.v1.legal.filings.show',
                permission: Permissions::LEGAL_VIEW,
                ranged: false,
            ),
            /*
             * The facts of the connected sources behind a figure of the center, found by the figure's own rule. One address
             * serves all of them, and is told by `figure` which one is opened.
             */
            new DrilldownTarget(
                id: self::TOLD_FACTS,
                label: 'What the sources told',
                labelAr: 'ما ذكرته المصادر',
                route: 'api.v1.enterprise.views.metrics.facts',
                detailRoute: null,
                permission: Permissions::ENTERPRISE_VIEW,
                // It is asked for with the name of a figure and that figure's own days, which are called start and end there.
                filters: [],
                ranged: false,
                under: 'companies',
            ),
        ];

        $keyed = [];

        foreach ($targets as $target) {
            $keyed[$target->id] = $target;
        }

        return $keyed;
    }
}
