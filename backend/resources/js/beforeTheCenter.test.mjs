/*
 * What this application answered before the Legal & Compliance Center was built, it still answers,
 * and for whoever could open it then.
 *
 * The list is the router's as it stood at 6818316, the last commit before the center. It is written
 * out here because what is lost from today's table is lost from whatever is read out of it.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
// What the router looks for as it loads stands here too.
import './testing/openPage.mjs';

const { createMemoryHistory, createRouter } = await import('vue-router');
const { routes } = await import('./router.js');
const { asksOf, PAGES } = await import('./testing/pages.mjs');

const BEFORE = [
    ['/login', []],
    ['/password', []],
    ['/', ['dashboard.view']],
    ['/statistics', ['dashboard.view']],
    ['/explorer', ['dashboard.view']],
    ['/outlook', ['dashboard.view']],
    ['/insights', ['dashboard.view']],
    ['/insights/decisions', ['dashboard.view']],
    ['/abc', ['dashboard.view']],
    ['/sales', ['sales.view']],
    ['/subscriptions', ['sales.view']],
    ['/finance', ['finance.view']],
    ['/cash-flow', ['finance.view']],
    ['/budgets', ['targets.view']],
    ['/what-if', ['finance.view']],
    ['/inventory', ['inventory.view']],
    ['/reorder', ['inventory.view']],
    ['/orders', ['sales.view']],
    ['/orders/7', ['sales.view']],
    ['/customers', ['sales.view_customers']],
    ['/customers/7', ['sales.view_customers']],
    ['/purchase-orders', ['purchases.view']],
    ['/purchase-orders/7', ['purchases.view']],
    ['/suppliers', ['purchases.view']],
    ['/suppliers/7', ['purchases.view']],
    ['/invoices', ['finance.view']],
    ['/invoices/7', ['finance.view']],
    ['/payments', ['finance.view']],
    ['/payments/7', ['finance.view']],
    ['/deliveries', ['inventory.view']],
    ['/deliveries/7', ['inventory.view']],
    ['/products', ['products.view']],
    ['/products/7', ['products.view']],
    ['/stock', ['inventory.view']],
    ['/reports', ['reports.view']],
    ['/targets', ['targets.view']],
    ['/exports', ['reports.export']],
    ['/assistant', ['ai.use']],
    ['/notifications', []],
    ['/definitions', []],
    ['/settings', []],
    ['/dashboards', ['dashboard.view']],
    ['/admin/users', ['admin.view', 'admin.manage_users']],
    ['/admin/permissions', ['admin.view', 'admin.manage_users']],
    ['/admin/roles', ['admin.view', 'admin.manage_roles']],
    ['/admin/companies', ['admin.view', 'admin.manage_companies']],
    ['/admin/odoo', ['admin.view', 'admin.manage_odoo']],
    ['/admin/sync', ['admin.view', 'admin.view_sync_health']],
    ['/admin/brands', ['admin.view', 'products.manage_brands']],
    ['/admin/thresholds', ['admin.view', 'inventory.manage_thresholds']],
    ['/admin/tax', ['admin.view', 'admin.manage_settings']],
    ['/admin/ai', ['admin.view', 'ai.manage']],
    ['/admin/benchmarks', ['admin.view', 'ai.manage']],
    ['/admin/data-quality', ['admin.view', 'admin.view_sync_health']],
    ['/admin/reconciliation', ['admin.view', 'admin.view_sync_health']],
    ['/admin/accounts', ['admin.view', 'admin.manage_settings']],
    ['/admin/audit', ['admin.view', 'admin.view_audit_log']],
    ['/forbidden', []],
    ['/an/address/nobody/has', []],
];

/** The pages that were moved into the center since, by the name of the page that answers now. */
const MOVED = { '/admin/tax': 'legal.tax' };

/**
 * What the owner has decided since. Tax was divided into permissions of its own, and the page of tax
 * settings asks for the ones its answer asks for. Whoever could read that answer before was given the
 * new one (docs/UPGRADE.md, "Who may do what with tax").
 */
const DECIDED_SINCE = {
    '/admin/tax': ['finance.view', 'finance.view_tax', 'tax.view_registrations'],
    // The door says since V5 what the page's own answer always asked for: with less, it opened on a refusal.
    '/outlook': ['dashboard.view', 'dashboard.view_forecasts'],
    '/subscriptions': ['sales.view', 'dashboard.view', 'sales.view_subscriptions'],
    '/cash-flow': ['finance.view', 'dashboard.view'],
    '/what-if': ['finance.view', 'dashboard.view', 'finance.view_simulations'],
    '/reorder': ['inventory.view', 'dashboard.view'],
};
/** One of these is asked for besides: a payment comes in or goes out. */
const ONE_OF = { '/payments': ['finance.view_receivables', 'finance.view_payables'] };

const router = createRouter({ history: createMemoryHistory(), routes });

/** What an address opens, a redirect followed as a browser follows it. */
function opened(address) {
    const found = router.resolve(address);
    const aim = found.matched.at(-1)?.redirect;

    return aim ? router.resolve(aim) : found;
}

test('all fifty-nine are named here', () => {
    assert.equal(new Set(BEFORE.map(([address]) => address)).size, 59);
});

test('each opens a page of its own, or the page it was moved to', () => {
    for (const [address] of BEFORE) {
        const page = opened(address);
        const [record] = page.matched.slice(-1);

        assert.ok(record?.components?.default, `${address} opens nothing`);
        assert.equal(page.name === 'not-found', address === '/an/address/nobody/has', address);
        assert.equal(page.path === address ? undefined : page.name, MOVED[address], `${address} leads elsewhere`);
    }
});

test('each asks for what it asked, and for no more, but for what the owner decided since', () => {
    for (const [address, before] of BEFORE) {
        const held = DECIDED_SINCE[address] ?? before;
        const { name } = opened(address);

        assert.deepEqual(asksOf(name), held, address);
        assert.deepEqual(PAGES.get(name)?.any, ONE_OF[address], address);
    }
});
