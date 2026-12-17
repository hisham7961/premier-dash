<?php

declare(strict_types=1);

namespace App\Domain\Access;

/**
 * The system roles shipped with the platform.
 *
 * The owner role is special: it is not defined by a permission list. `User::permissionKeys()`
 * grants an owner every permission, so adding a new permission never silently locks the
 * owner out of their own data.
 */
final class Roles
{
    public const OWNER = 'owner';

    public const MANAGER = 'manager';

    public const ACCOUNTANT = 'accountant';

    public const SALES_VIEWER = 'sales_viewer';

    public const INVENTORY_VIEWER = 'inventory_viewer';

    /**
     * @return array<string, array{name: string, name_ar: string, description: string, sort: int, permissions: list<string>|'*'}>
     */
    public static function catalogue(): array
    {
        return [
            self::OWNER => [
                'name' => 'Owner',
                'name_ar' => 'المالك',
                'description' => 'Full access to every company and every figure, including costs, profit and bank balances.',
                'sort' => 10,
                'permissions' => '*',
            ],

            self::MANAGER => [
                'name' => 'Manager',
                'name_ar' => 'مدير',
                'description' => 'Operational oversight: sales, inventory, receivables, reports and targets. No profit, cost or bank figures unless granted individually.',
                'sort' => 20,
                'permissions' => [
                    Permissions::DASHBOARD_VIEW,
                    Permissions::SALES_VIEW,
                    Permissions::SALES_VIEW_ORDER_DETAIL,
                    Permissions::SALES_VIEW_CUSTOMERS,
                    Permissions::FINANCE_VIEW,
                    Permissions::FINANCE_VIEW_RECEIVABLES,
                    Permissions::INVENTORY_VIEW,
                    Permissions::INVENTORY_MANAGE_THRESHOLDS,
                    Permissions::PRODUCTS_VIEW,
                    Permissions::PRODUCTS_MANAGE_BRANDS,
                    Permissions::PURCHASES_VIEW,
                    Permissions::REPORTS_VIEW,
                    Permissions::REPORTS_EXPORT,
                    Permissions::REPORTS_VIEW_COMBINED,
                    Permissions::TARGETS_VIEW,
                    Permissions::TARGETS_MANAGE,
                    Permissions::NOTIFICATIONS_MANAGE_RULES,
                    Permissions::ADMIN_VIEW_SYNC_HEALTH,
                    Permissions::AI_USE,
                ],
            ],

            self::ACCOUNTANT => [
                'name' => 'Accountant',
                'name_ar' => 'محاسب',
                'description' => 'Financial detail: invoiced sales, expenses, profit, receivables, payables and bank balances.',
                'sort' => 30,
                'permissions' => [
                    Permissions::DASHBOARD_VIEW,
                    Permissions::SALES_VIEW,
                    Permissions::SALES_VIEW_ORDER_DETAIL,
                    Permissions::SALES_VIEW_CUSTOMERS,
                    Permissions::FINANCE_VIEW,
                    Permissions::FINANCE_VIEW_PROFIT,
                    Permissions::FINANCE_VIEW_EXPENSES,
                    // Posting the payroll journal is an accountant's own work, so the role that
                    // describes itself as "financial detail" would be strange without it. The
                    // Manager role holds no expense grant at all and so needs no decision here.
                    Permissions::FINANCE_VIEW_PAYROLL_EXPENSES,
                    Permissions::FINANCE_VIEW_RECEIVABLES,
                    Permissions::FINANCE_VIEW_PAYABLES,
                    Permissions::FINANCE_VIEW_BANK_BALANCES,
                    Permissions::INVENTORY_VIEW,
                    Permissions::INVENTORY_VIEW_VALUATION,
                    Permissions::PRODUCTS_VIEW,
                    Permissions::PRODUCTS_VIEW_COST,
                    Permissions::PURCHASES_VIEW,
                    Permissions::PURCHASES_VIEW_SUPPLIER_PRICING,
                    Permissions::REPORTS_VIEW,
                    Permissions::REPORTS_EXPORT,
                    Permissions::REPORTS_VIEW_COMBINED,
                    Permissions::ADMIN_VIEW_SYNC_HEALTH,
                    Permissions::AI_USE,
                ],
            ],

            self::SALES_VIEWER => [
                'name' => 'Sales viewer',
                'name_ar' => 'مشاهد المبيعات',
                'description' => 'Read-only sales performance. No financial, cost or margin figures.',
                'sort' => 40,
                'permissions' => [
                    Permissions::DASHBOARD_VIEW,
                    Permissions::SALES_VIEW,
                    Permissions::SALES_VIEW_ORDER_DETAIL,
                    Permissions::SALES_VIEW_CUSTOMERS,
                    Permissions::PRODUCTS_VIEW,
                    Permissions::TARGETS_VIEW,
                    Permissions::REPORTS_VIEW,
                ],
            ],

            self::INVENTORY_VIEWER => [
                'name' => 'Inventory viewer',
                'name_ar' => 'مشاهد المخزون',
                'description' => 'Read-only stock levels, movements and expiry alerts. No valuation or cost figures.',
                'sort' => 50,
                'permissions' => [
                    Permissions::DASHBOARD_VIEW,
                    Permissions::INVENTORY_VIEW,
                    Permissions::INVENTORY_MANAGE_THRESHOLDS,
                    Permissions::PRODUCTS_VIEW,
                    Permissions::REPORTS_VIEW,
                ],
            ],
        ];
    }
}
