<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills\Library;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Skills\Ways\AsksATool;
use App\Domain\Workforce\Skills\Ways\Fields;
use App\Domain\Workforce\Skills\Ways\ReadsFigures;
use App\Domain\Workforce\Skills\WhatIsThere;

/** What is sold, bought and kept, to whom and from whom. */
final class Trade extends Shelf
{
    private const RETAIL = ['trading', 'retail', 'wholesale', 'ecommerce', 'cosmetics', 'food_supplements', 'import_export'];

    private const SUBSCRIPTIONS = ['services', 'saas', 'software', 'hosting', 'mobile_apps', 'digital_services'];

    public static function skills(): array
    {
        $days = static fn (string $report): AsksATool => self::tool('run_report', AsksATool::BOOKS, ['report' => $report], overDays: true);
        $odoo = [WhatIsThere::BOOKS_IN_ODOO];

        return [
            self::skill('product_analysis', 'read_figures', ['commercial', 'products'], [Permissions::REPORTS_VIEW, Permissions::SALES_VIEW], [
                $days('sales_by_product'), $days('sales_by_brand'), $days('sales_by_category'),
            ], opens: [Permissions::FINANCE_VIEW_PROFIT, Permissions::PRODUCTS_VIEW], needs: $odoo, instead: ['financial_analysis']),

            self::skill('abc_classes', 'read_figures', ['commercial', 'operations', 'products'], [Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW], [
                self::tool('concentration_analysis', AsksATool::BOOKS, takes: ['metric' => Fields::words(40), 'dimension' => Fields::words(40)], overDays: true),
            ], opens: [Permissions::FINANCE_VIEW_PROFIT, Permissions::FINANCE_VIEW, Permissions::SALES_VIEW_CUSTOMERS], needs: $odoo, instead: ['product_analysis']),

            self::skill('demand_forecast', 'read_figures', ['commercial', 'operations'], [Permissions::DASHBOARD_VIEW_FORECASTS], [
                self::tool('forecast', AsksATool::BOOKS, takes: ['metric' => Fields::words(40), 'grain' => Fields::oneOf(['day', 'week', 'month']), 'horizon' => Fields::number(1, 90)], requires: ['metric'], overDays: true),
            ], opens: [Permissions::SALES_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_PROFIT, Permissions::PURCHASES_VIEW, Permissions::INVENTORY_VIEW], needs: $odoo, instead: ['product_analysis']),

            // It says what should be ordered. Ordering is done by a person, in Odoo.
            self::skill('stock_and_reorder', 'read_records', ['operations', 'commercial'], [Permissions::INVENTORY_VIEW], [
                self::tool('reorder_suggestions', AsksATool::BOOKS, ['actionable_only' => true], ['product_ids' => Fields::several(Fields::number(), 50), 'limit' => Fields::number(1, 100)]),
                $days('expiring_lots'),
            ], opens: [Permissions::REPORTS_VIEW, Permissions::INVENTORY_VIEW_VALUATION, Permissions::PURCHASES_VIEW, Permissions::PURCHASES_VIEW_SUPPLIER_PRICING, Permissions::SALES_VIEW], needs: $odoo, instead: ['demand_forecast'], fits: [...self::RETAIL, 'logistics']),

            self::skill('supplier_performance', 'read_figures', ['operations'], [Permissions::REPORTS_VIEW, Permissions::PURCHASES_VIEW], [
                $days('supplier_performance'), $days('purchase_orders'),
            ], opens: [Permissions::PURCHASES_VIEW_SUPPLIER_PRICING], needs: $odoo, instead: ['stock_and_reorder'], fits: [...self::RETAIL, 'logistics', 'projects']),

            self::skill('commerce', 'read_figures', ['commercial', 'marketing', 'operations'], [Permissions::SALES_VIEW], [
                new ReadsFigures(['revenue', 'order_count', 'average_order_value', 'delivery_on_time_rate', 'return_rate']), $days('sales_over_time'), $days('deliveries'),
            ], opens: [Permissions::REPORTS_VIEW, Permissions::FINANCE_VIEW, Permissions::INVENTORY_VIEW], needs: $odoo, instead: ['financial_analysis'], fits: self::RETAIL),

            self::skill('customer_analysis', 'read_records', ['commercial', 'marketing'], [Permissions::REPORTS_VIEW, Permissions::SALES_VIEW, Permissions::SALES_VIEW_CUSTOMERS], [
                new ReadsFigures(['customer_count', 'revenue_per_customer']), $days('sales_by_customer'),
            ], opens: [Permissions::FINANCE_VIEW_PROFIT], needs: $odoo, instead: ['product_analysis', 'receivables_review'], data: 'restricted'),

            self::skill('subscriptions', 'read_figures', ['commercial', 'finance'], [Permissions::SALES_VIEW_SUBSCRIPTIONS], [
                self::tool('subscription_intelligence', AsksATool::BOOKS, takes: ['view' => Fields::oneOf(['movement', 'renewals', 'cohorts', 'coverage']), 'days' => Fields::number(1, 365), 'months' => Fields::number(1, 24)], overDays: true),
            ], opens: [Permissions::SALES_VIEW_CUSTOMERS, Permissions::SALES_VIEW, Permissions::FINANCE_VIEW], needs: [...$odoo, WhatIsThere::ACTIVITY.implode('|', self::SUBSCRIPTIONS)], instead: ['customer_analysis'], fits: self::SUBSCRIPTIONS),
        ];
    }
}
