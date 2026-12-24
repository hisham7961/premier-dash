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

    /*
     * People from outside the business. Not `ACCOUNTANT` above, who works here and holds companies:
     * one of these opens nothing at all until an engagement says which legal entity, for what and
     * until when, and then opens only what that engagement names.
     */
    public const EXTERNAL_ACCOUNTANT = 'external_accountant';

    public const EXTERNAL_LAWYER = 'external_lawyer';

    public const EXTERNAL_AUDITOR = 'external_auditor';

    public const EXTERNAL_ADVISOR = 'external_advisor';

    /** @var list<string> */
    public const OUTSIDE = [self::EXTERNAL_ACCOUNTANT, self::EXTERNAL_LAWYER, self::EXTERNAL_AUDITOR, self::EXTERNAL_ADVISOR];

    /** Whether whoever holds this role comes from outside the business. */
    public static function isOutside(?string $key): bool
    {
        return in_array($key, self::OUTSIDE, true);
    }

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
                    // The six keys §27 names that the catalogue gained later, all six of them.
                    // Each role keeps exactly the features it had before those keys existed: a key
                    // that narrows an existing grant has to be handed back to whoever held the
                    // grant, or the narrowing is a silent removal rather than a finer boundary.
                    // This role holds `ai.use`, `sales.view`, `dashboard.view` and `finance.view`,
                    // which are the four parents the six were carved out of, so attachments,
                    // voice, the subscription book, Outlook's forecast, What-if and the tax screen
                    // were all reachable here before the carve-out and are all granted back.
                    //
                    // `finance.plan_cash` and `inventory.decide_reorder` are the contrast and are
                    // deliberately absent: each opens something no parent grant reached, so
                    // leaving it out removes nothing, and the owner grants it per person.
                    Permissions::AI_USE_ATTACHMENTS,
                    Permissions::AI_USE_VOICE,
                    Permissions::SALES_VIEW_SUBSCRIPTIONS,
                    Permissions::DASHBOARD_VIEW_FORECASTS,
                    Permissions::FINANCE_VIEW_SIMULATIONS,
                    // The fourteen tax report definitions moved from `finance.view` to
                    // `finance.view_tax`, which is what §27's "view tax reports" names, so the
                    // role that held `finance.view` keeps the reports it had.
                    Permissions::FINANCE_VIEW_TAX,
                    // The tax screen and those reports were later held behind permissions of their
                    // own as well. They are what this role could already see and take away in a file.
                    Permissions::TAX_VIEW_REGISTRATIONS,
                    Permissions::TAX_VIEW_EXPOSURE,
                    Permissions::TAX_EXPORT,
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
                    // As above: the same six keys, each narrowing a grant this role already
                    // held. Manager holds all six as well — including the tax screen, because
                    // Manager holds `finance.view`, which is what opened that screen before
                    // `finance.view_tax` existed. Nothing here is a judgement about which role
                    // ought to read tax; it is the narrowing handed back to both roles that could
                    // already reach it. Withholding it from one person is a `granted = false`
                    // override, which is the boundary the key was split to make possible.
                    Permissions::AI_USE_ATTACHMENTS,
                    Permissions::AI_USE_VOICE,
                    Permissions::SALES_VIEW_SUBSCRIPTIONS,
                    Permissions::DASHBOARD_VIEW_FORECASTS,
                    Permissions::FINANCE_VIEW_SIMULATIONS,
                    Permissions::FINANCE_VIEW_TAX,
                    Permissions::TAX_VIEW_REGISTRATIONS,
                    Permissions::TAX_VIEW_EXPOSURE,
                    Permissions::TAX_EXPORT,
                    // Books kept here by hand, for whoever may open the legal centre as well. Saying that
                    // something counts is not among them: that is the owner's until the owner gives it.
                    Permissions::BOOKS_PREPARE,
                    Permissions::BOOKS_RECORD,
                    Permissions::BOOKS_REVIEW,
                    Permissions::BOOKS_VIEW_STATEMENTS,
                    Permissions::BOOKS_EXPORT,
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
                    // `sales.view` opened the subscriptions screen before it had a key of its
                    // own, and `dashboard.view` opened Outlook's forecast. This role is read-only
                    // sales performance; a subscription book and a sales forecast are both sales
                    // performance and neither is a financial, cost or margin figure, which is
                    // what the description excludes. So it keeps both.
                    Permissions::SALES_VIEW_SUBSCRIPTIONS,
                    Permissions::DASHBOARD_VIEW_FORECASTS,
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
                    // Demand forecasting is what this role's dashboard forecast is: how much
                    // stock the measured history says will move. It had it before the key, and
                    // a projected quantity is not a valuation or a cost figure, which is what
                    // the description excludes.
                    Permissions::DASHBOARD_VIEW_FORECASTS,
                ],
            ],

            /*
             * One key each, and it opens nothing by itself: `EngagementInForce` answers it only
             * while an engagement stands, and adds what that engagement opens. Whatever else is
             * ticked on one of these roles is not read.
             */
            self::EXTERNAL_ACCOUNTANT => [
                'name' => 'External accountant',
                'name_ar' => 'محاسب خارجي',
                'description' => 'An accountant from outside the business. Reaches one legal entity at a time, for as long as an engagement stands, and nothing else.',
                'sort' => 60,
                'permissions' => [Permissions::LEGAL_VIEW],
            ],

            self::EXTERNAL_LAWYER => [
                'name' => 'External lawyer',
                'name_ar' => 'محامٍ خارجي',
                'description' => 'A lawyer from outside the business. Reaches one legal entity at a time, for as long as an engagement stands, and nothing else.',
                'sort' => 61,
                'permissions' => [Permissions::LEGAL_VIEW],
            ],

            self::EXTERNAL_AUDITOR => [
                'name' => 'External auditor',
                'name_ar' => 'مدقق خارجي',
                'description' => 'An auditor from outside the business. Reaches one legal entity at a time, for as long as an engagement stands, and nothing else.',
                'sort' => 62,
                'permissions' => [Permissions::LEGAL_VIEW],
            ],

            self::EXTERNAL_ADVISOR => [
                'name' => 'Other outside adviser',
                'name_ar' => 'مستشار خارجي آخر',
                'description' => 'Any other adviser from outside the business. Reaches one legal entity at a time, for as long as an engagement stands, and nothing else.',
                'sort' => 63,
                'permissions' => [Permissions::LEGAL_VIEW],
            ],
        ];
    }
}
