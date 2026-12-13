<?php

declare(strict_types=1);

namespace App\Domain\Intelligence;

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
        $partnerJoin = static fn (string $onKey): array => [
            'alias' => 'dim_partner',
            'sql' => "left join partners as dim_partner on dim_partner.odoo_id = {$onKey} and dim_partner.removed_at is null",
        ];

        $definitions = [
            new DimensionDefinition(
                id: 'company', label: 'Company', labelAr: 'الشركة', group: 'business',
                expressions: [
                    FactSource::SALES_LINES => ['key' => 'f.company_id', 'label' => 'dim_company.name', 'joins' => [['alias' => 'dim_company', 'sql' => 'left join companies as dim_company on dim_company.id = f.company_id']]],
                    FactSource::SALES_ORDERS => ['key' => 'f.company_id', 'label' => 'dim_company.name', 'joins' => [['alias' => 'dim_company', 'sql' => 'left join companies as dim_company on dim_company.id = f.company_id']]],
                    FactSource::INVOICE_LINES => ['key' => 'f.company_id', 'label' => 'dim_company.name', 'joins' => [['alias' => 'dim_company', 'sql' => 'left join companies as dim_company on dim_company.id = f.company_id']]],
                    FactSource::INVOICES => ['key' => 'f.company_id', 'label' => 'dim_company.name', 'joins' => [['alias' => 'dim_company', 'sql' => 'left join companies as dim_company on dim_company.id = f.company_id']]],
                    FactSource::PAYMENTS => ['key' => 'f.company_id', 'label' => 'dim_company.name', 'joins' => [['alias' => 'dim_company', 'sql' => 'left join companies as dim_company on dim_company.id = f.company_id']]],
                    FactSource::INVENTORY => ['key' => 'f.company_id', 'label' => 'dim_company.name', 'joins' => [['alias' => 'dim_company', 'sql' => 'left join companies as dim_company on dim_company.id = f.company_id']]],
                ],
            ),
            new DimensionDefinition(
                id: 'product', label: 'Product', labelAr: 'المنتج', group: 'catalogue',
                expressions: [
                    FactSource::SALES_LINES => ['key' => 'f.product_id', 'label' => 'coalesce(dim_product.name, f.name)', 'joins' => [['alias' => 'dim_product', 'sql' => 'left join products as dim_product on dim_product.id = f.product_id']]],
                    FactSource::INVOICE_LINES => ['key' => 'f.product_id', 'label' => 'coalesce(dim_product.name, f.name)', 'joins' => [['alias' => 'dim_product', 'sql' => 'left join products as dim_product on dim_product.id = f.product_id']]],
                    FactSource::INVENTORY => ['key' => 'f.product_id', 'label' => 'dim_product.name', 'joins' => [['alias' => 'dim_product', 'sql' => 'left join products as dim_product on dim_product.id = f.product_id']]],
                ],
            ),
            new DimensionDefinition(
                id: 'brand', label: 'Brand', labelAr: 'العلامة التجارية', group: 'catalogue',
                expressions: [
                    FactSource::SALES_LINES => ['key' => 'f.product_brand_id', 'label' => 'dim_brand.name', 'joins' => [['alias' => 'dim_brand', 'sql' => 'left join product_brands as dim_brand on dim_brand.id = f.product_brand_id']]],
                    FactSource::INVOICE_LINES => ['key' => 'f.product_brand_id', 'label' => 'dim_brand.name', 'joins' => [['alias' => 'dim_brand', 'sql' => 'left join product_brands as dim_brand on dim_brand.id = f.product_brand_id']]],
                    FactSource::INVENTORY => ['key' => 'dim_product.product_brand_id', 'label' => 'dim_brand.name', 'joins' => [['alias' => 'dim_product', 'sql' => 'left join products as dim_product on dim_product.id = f.product_id'], ['alias' => 'dim_brand', 'sql' => 'left join product_brands as dim_brand on dim_brand.id = dim_product.product_brand_id']]],
                ],
            ),
            new DimensionDefinition(
                id: 'category', label: 'Product category', labelAr: 'فئة المنتج', group: 'catalogue',
                expressions: [
                    FactSource::SALES_LINES => [
                        'key' => 'dim_cat.odoo_id',
                        'label' => 'coalesce(dim_cat.complete_name, dim_cat.name)',
                        'joins' => [
                            ['alias' => 'dim_product', 'sql' => 'left join products as dim_product on dim_product.id = f.product_id'],
                            ['alias' => 'dim_cat', 'sql' => 'left join product_categories as dim_cat on dim_cat.odoo_id = dim_product.category_odoo_id'],
                        ],
                    ],
                    FactSource::INVENTORY => [
                        'key' => 'dim_cat.odoo_id',
                        'label' => 'coalesce(dim_cat.complete_name, dim_cat.name)',
                        'joins' => [
                            ['alias' => 'dim_product', 'sql' => 'left join products as dim_product on dim_product.id = f.product_id'],
                            ['alias' => 'dim_cat', 'sql' => 'left join product_categories as dim_cat on dim_cat.odoo_id = dim_product.category_odoo_id'],
                        ],
                    ],
                ],
            ),
            new DimensionDefinition(
                id: 'customer', label: 'Customer', labelAr: 'العميل', group: 'business',
                expressions: [
                    FactSource::SALES_LINES => ['key' => 'coalesce(h.commercial_partner_odoo_id, h.partner_odoo_id)', 'label' => 'coalesce(dim_partner.display_name, dim_partner.name, h.partner_name)', 'joins' => [$partnerJoin('coalesce(h.commercial_partner_odoo_id, h.partner_odoo_id)')]],
                    FactSource::SALES_ORDERS => ['key' => 'coalesce(f.commercial_partner_odoo_id, f.partner_odoo_id)', 'label' => 'coalesce(dim_partner.display_name, dim_partner.name, f.partner_name)', 'joins' => [$partnerJoin('coalesce(f.commercial_partner_odoo_id, f.partner_odoo_id)')]],
                    FactSource::INVOICE_LINES => ['key' => 'coalesce(h.commercial_partner_odoo_id, h.partner_odoo_id)', 'label' => 'coalesce(dim_partner.display_name, dim_partner.name, h.partner_name)', 'joins' => [$partnerJoin('coalesce(h.commercial_partner_odoo_id, h.partner_odoo_id)')]],
                    FactSource::INVOICES => ['key' => 'coalesce(f.commercial_partner_odoo_id, f.partner_odoo_id)', 'label' => 'coalesce(dim_partner.display_name, dim_partner.name, f.partner_name)', 'joins' => [$partnerJoin('coalesce(f.commercial_partner_odoo_id, f.partner_odoo_id)')]],
                    FactSource::PAYMENTS => ['key' => 'f.partner_odoo_id', 'label' => 'coalesce(dim_partner.display_name, dim_partner.name, f.partner_name)', 'joins' => [$partnerJoin('f.partner_odoo_id')]],
                ],
            ),
            new DimensionDefinition(
                id: 'salesperson', label: 'Salesperson', labelAr: 'مندوب المبيعات', group: 'business',
                expressions: [
                    FactSource::SALES_LINES => ['key' => 'h.salesperson_odoo_id', 'label' => 'h.salesperson_name'],
                    FactSource::SALES_ORDERS => ['key' => 'f.salesperson_odoo_id', 'label' => 'f.salesperson_name'],
                ],
            ),
            new DimensionDefinition(
                id: 'sales_team', label: 'Sales team', labelAr: 'فريق المبيعات', group: 'business',
                expressions: [
                    FactSource::SALES_LINES => ['key' => 'h.team_odoo_id', 'label' => 'h.team_name'],
                    FactSource::SALES_ORDERS => ['key' => 'f.team_odoo_id', 'label' => 'f.team_name'],
                ],
            ),
            new DimensionDefinition(
                id: 'country', label: 'Customer country', labelAr: 'دولة العميل', group: 'geography',
                expressions: [
                    FactSource::SALES_LINES => ['key' => 'dim_partner.country_code', 'label' => 'coalesce(dim_partner.country_name, dim_partner.country_code)', 'joins' => [$partnerJoin('coalesce(h.commercial_partner_odoo_id, h.partner_odoo_id)')]],
                    FactSource::SALES_ORDERS => ['key' => 'dim_partner.country_code', 'label' => 'coalesce(dim_partner.country_name, dim_partner.country_code)', 'joins' => [$partnerJoin('coalesce(f.commercial_partner_odoo_id, f.partner_odoo_id)')]],
                    FactSource::INVOICES => ['key' => 'dim_partner.country_code', 'label' => 'coalesce(dim_partner.country_name, dim_partner.country_code)', 'joins' => [$partnerJoin('coalesce(f.commercial_partner_odoo_id, f.partner_odoo_id)')]],
                ],
            ),
            new DimensionDefinition(
                id: 'city', label: 'Customer city', labelAr: 'مدينة العميل', group: 'geography',
                expressions: [
                    FactSource::SALES_LINES => ['key' => 'dim_partner.city', 'label' => 'dim_partner.city', 'joins' => [$partnerJoin('coalesce(h.commercial_partner_odoo_id, h.partner_odoo_id)')]],
                    FactSource::SALES_ORDERS => ['key' => 'dim_partner.city', 'label' => 'dim_partner.city', 'joins' => [$partnerJoin('coalesce(f.commercial_partner_odoo_id, f.partner_odoo_id)')]],
                ],
            ),
            new DimensionDefinition(
                id: 'currency', label: 'Transaction currency', labelAr: 'عملة المعاملة', group: 'finance',
                expressions: [
                    FactSource::SALES_LINES => ['key' => 'f.currency_code', 'label' => 'f.currency_code'],
                    FactSource::SALES_ORDERS => ['key' => 'f.currency_code', 'label' => 'f.currency_code'],
                    FactSource::INVOICE_LINES => ['key' => 'f.currency_code', 'label' => 'f.currency_code'],
                    FactSource::INVOICES => ['key' => 'f.currency_code', 'label' => 'f.currency_code'],
                    FactSource::PAYMENTS => ['key' => 'f.currency_code', 'label' => 'f.currency_code'],
                ],
            ),
            new DimensionDefinition(
                id: 'invoice_status', label: 'Invoicing status', labelAr: 'حالة الفوترة', group: 'status',
                expressions: [
                    FactSource::SALES_LINES => ['key' => 'h.invoice_status', 'label' => 'h.invoice_status'],
                    FactSource::SALES_ORDERS => ['key' => 'f.invoice_status', 'label' => 'f.invoice_status'],
                ],
            ),
            new DimensionDefinition(
                id: 'delivery_status', label: 'Delivery status', labelAr: 'حالة التسليم', group: 'status',
                expressions: [
                    FactSource::SALES_LINES => ['key' => 'h.delivery_status', 'label' => 'h.delivery_status'],
                    FactSource::SALES_ORDERS => ['key' => 'f.delivery_status', 'label' => 'f.delivery_status'],
                ],
            ),
            new DimensionDefinition(
                id: 'order_status', label: 'Order status', labelAr: 'حالة الطلب', group: 'status',
                expressions: [
                    FactSource::SALES_LINES => ['key' => 'h.state', 'label' => 'h.state'],
                    FactSource::SALES_ORDERS => ['key' => 'f.state', 'label' => 'f.state'],
                ],
            ),
            new DimensionDefinition(
                id: 'payment_status', label: 'Payment status', labelAr: 'حالة السداد', group: 'status',
                expressions: [
                    FactSource::INVOICES => ['key' => 'f.payment_state', 'label' => 'f.payment_state'],
                    FactSource::INVOICE_LINES => ['key' => 'h.payment_state', 'label' => 'h.payment_state'],
                ],
            ),
            new DimensionDefinition(
                id: 'document_type', label: 'Document type', labelAr: 'نوع المستند', group: 'status',
                expressions: [
                    FactSource::INVOICES => ['key' => 'f.move_type', 'label' => 'f.move_type'],
                    FactSource::INVOICE_LINES => ['key' => 'f.move_type', 'label' => 'f.move_type'],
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
                id: 'sales_channel', label: 'Sales channel', labelAr: 'قناة البيع', group: 'business',
                expressions: [],
                unavailable: [
                    'en' => 'No sales channel field is imported from Odoo. Sales team is the closest dimension this mirror supports.',
                    'ar' => 'لا يوجد حقل لقناة البيع مستورد من أودو. وأقرب بُعد تدعمه النسخة المحلية هو فريق المبيعات.',
                ],
            ),
        ];

        $keyed = [];

        foreach ($definitions as $definition) {
            $keyed[$definition->id] = $definition;
        }

        return $keyed;
    }
}
