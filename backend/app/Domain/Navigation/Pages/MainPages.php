<?php

declare(strict_types=1);

namespace App\Domain\Navigation\Pages;

use App\Domain\Access\Permissions as P;
use App\Domain\Navigation\Page;

/** The pages of the main menu and the records behind them. {@see Page} says what stands in a row. */
final class MainPages
{
    /** @return list<Page> */
    public static function all(): array
    {
        return [
            new Page('dashboard', '/', [P::DASHBOARD_VIEW], ['dashboard']),
            new Page('statistics', '/statistics', [P::DASHBOARD_VIEW], ['statistics.panel']),
            new Page('explorer', '/explorer', [P::DASHBOARD_VIEW], ['saved-analyses.index']),
            new Page('outlook', '/outlook', [P::DASHBOARD_VIEW, P::DASHBOARD_VIEW_FORECASTS], ['analytics.forecast']),
            new Page('insights', '/insights', [P::DASHBOARD_VIEW], ['insights']),
            new Page('decisions', '/insights/decisions', [P::DASHBOARD_VIEW], ['insights.decisions.index']),
            new Page('abc', '/abc', [P::DASHBOARD_VIEW], ['analytics.abc.options']),
            new Page('sales', '/sales', [P::SALES_VIEW], ['sales'], parts: ['analysis' => [P::DASHBOARD_VIEW]]),
            new Page('subscriptions', '/subscriptions', [P::SALES_VIEW, P::DASHBOARD_VIEW, P::SALES_VIEW_SUBSCRIPTIONS], ['analytics.subscriptions.movement']),
            new Page('account-kinds', '/finance/account-kinds', [P::FINANCE_VIEW_EXPENSES], ['finance.account-kinds.index']),
            new Page('finance', '/finance', [P::FINANCE_VIEW], ['finance'], parts: ['latePayers' => [P::FINANCE_VIEW_RECEIVABLES]]),
            new Page('cash-flow', '/cash-flow', [P::FINANCE_VIEW, P::DASHBOARD_VIEW], ['analytics.cash-flow']),
            new Page('budgets', '/budgets', [P::TARGETS_VIEW], ['budgets.index']),
            new Page('what-if', '/what-if', [P::FINANCE_VIEW, P::DASHBOARD_VIEW, P::FINANCE_VIEW_SIMULATIONS], ['analytics.what-if.levers']),
            new Page('inventory', '/inventory', [P::INVENTORY_VIEW], ['inventory']),
            new Page('reorder', '/reorder', [P::INVENTORY_VIEW, P::DASHBOARD_VIEW], ['analytics.reorder']),
            new Page('orders', '/orders', [P::SALES_VIEW], ['orders.index']),
            new Page('order', '/orders/:id', [P::SALES_VIEW], ['orders.show']),
            new Page('customers', '/customers', [P::SALES_VIEW_CUSTOMERS], ['customers.index']),
            new Page('customer', '/customers/:id', [P::SALES_VIEW_CUSTOMERS], ['customers.show']),
            new Page('purchase-orders', '/purchase-orders', [P::PURCHASES_VIEW], ['purchase-orders.index']),
            new Page('purchase-order', '/purchase-orders/:id', [P::PURCHASES_VIEW], ['purchase-orders.show']),
            new Page('suppliers', '/suppliers', [P::PURCHASES_VIEW], ['suppliers.index']),
            new Page('supplier', '/suppliers/:id', [P::PURCHASES_VIEW], ['suppliers.show']),
            new Page('invoices', '/invoices', [P::FINANCE_VIEW], ['invoices.index']),
            new Page('invoice', '/invoices/:id', [P::FINANCE_VIEW], ['invoices.show']),
            new Page('payments', '/payments', [P::FINANCE_VIEW], ['payments.index'], any: [P::FINANCE_VIEW_RECEIVABLES, P::FINANCE_VIEW_PAYABLES]),
            new Page('payment', '/payments/:id', [P::FINANCE_VIEW], ['payments.show']),
            new Page('deliveries', '/deliveries', [P::INVENTORY_VIEW], ['deliveries.index']),
            new Page('delivery', '/deliveries/:id', [P::INVENTORY_VIEW], ['deliveries.show']),
            new Page('products', '/products', [P::PRODUCTS_VIEW], ['products.index']),
            new Page('product', '/products/:id', [P::PRODUCTS_VIEW], ['products.show']),
            new Page('stock', '/stock', [P::INVENTORY_VIEW], ['inventory.warehouses']),
            new Page('reports', '/reports', [P::REPORTS_VIEW], ['reports.saved.index'], parts: ['schedules' => [P::REPORTS_EXPORT]]),
            new Page('targets', '/targets', [P::TARGETS_VIEW], ['targets.index']),
            new Page('exports', '/exports', [P::REPORTS_EXPORT], ['exports.index']),
            new Page('assistant', '/assistant', [P::AI_USE], ['ai.conversations.index']),
            new Page('notifications', '/notifications', [], ['notifications.index']),
            new Page('definitions', '/definitions', [], []),
            new Page('settings', '/settings', [], []),
            new Page('dashboards', '/dashboards', [P::DASHBOARD_VIEW], ['dashboards.catalogue']),
        ];
    }
}
