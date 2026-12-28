import { wayIntoTheCenter } from './legalModules.js';
import { wayIntoStrategy } from './strategy/center.js';
import { wayIntoEnterprise } from './enterprise/center.js';
import { wayIntoWorkforce } from './workforce/center.js';

/*
 * What the main menu holds, group by group. Whose a page is, the server says.
 *
 * It is handed the words it is written in, because the search finds a page by its name in either
 * language. `terminology` says what this business calls an order and a product.
 */
export const menuOf = (t, terminology, waiting = null) => [
    {
        key: 'groupAnalytics',
        icon: 'dashboard',
        items: [
            { to: '/', label: t('nav.dashboard'), icon: 'dashboard', exact: true },
            { to: '/statistics', label: t('nav.statistics'), icon: 'statistics' },
            { to: '/explorer', label: t('nav.explorer'), icon: 'explorer' },
            { to: '/outlook', label: t('nav.outlook'), icon: 'outlook' },
            { to: '/insights', label: t('nav.insights'), icon: 'insights' },
            { to: '/insights/decisions', label: t('nav.decisions'), icon: 'decisions' },
            { to: '/sales', label: t('nav.sales'), icon: 'sales' },
            { to: '/subscriptions', label: t('nav.subscriptions'), icon: 'subscriptions' },
            { to: '/finance', label: t('nav.finance'), icon: 'finance' },
            { to: '/finance/consolidation', label: t('nav.consolidation'), icon: 'consolidation' },
            { to: '/inventory', label: t('nav.inventory'), icon: 'inventory' },
        ],
    },
    {
        /*
         * V4 §3, binding: "precisely one main navigation destination for legal, regulatory,
         * tax-compliance and governance functions". One group, one entry, and the center's own
         * modules — the control tower, tax and filings, and whatever follows — are reached from
         * inside it by `legal/LegalNav.vue`. A second legal link here, or a legal item added to the
         * groups above, is the scattered sidebar §3 forbids by name.
         *
         * It has its own group, directly under the overview: it is where an owner goes to find out
         * what the business owes and who is doing something about it, and on a laptop everything
         * after the records is below the fold.
         */
        key: 'groupCompliance',
        icon: 'legal',
        items: [
            { to: '/legal', label: t('nav.legal'), icon: 'legal', waiting },
        ],
    },
    {
        // One entry as well: where the companies stand against the world outside, and what to do next.
        key: 'groupStrategy',
        icon: 'strategy',
        items: [
            { to: '/strategy', label: t('nav.strategy'), icon: 'strategy' },
        ],
    },
    {
        // And one for who works on all of it: the employees that are not people, and the people beside them.
        key: 'groupWorkforce',
        icon: 'workforce',
        items: [
            { to: '/workforce', label: t('nav.workforce'), icon: 'workforce' },
        ],
    },
    {
        // One entry for every system the companies work with, and what those tell together.
        key: 'groupEnterprise',
        icon: 'enterprise',
        items: [
            { to: '/enterprise', label: t('nav.enterprise'), icon: 'enterprise' },
        ],
    },
    {
        // The screens that answer "what should I do", rather than "what happened". They are kept
        // apart from the overview because an owner reaches for them at a different moment.
        key: 'groupPlanning',
        icon: 'scenario',
        items: [
            { to: '/cash-flow', label: t('nav.cashFlow'), icon: 'cash' },
            { to: '/budgets', label: t('nav.budgets'), icon: 'budget' },
            { to: '/what-if', label: t('nav.whatIf'), icon: 'scenario' },
            { to: '/reorder', label: t('nav.reorder'), icon: 'reorder' },
            { to: '/abc', label: t('nav.abc'), icon: 'abc' },
        ],
    },
    {
        key: 'groupRecords',
        icon: 'ledger',
        items: [
            { to: '/orders', label: terminology.term('orders', t('nav.orders')), icon: 'orders' },
            { to: '/customers', label: t('nav.customers'), icon: 'customers' },
            { to: '/purchase-orders', label: t('nav.purchases'), icon: 'purchases' },
            { to: '/suppliers', label: t('nav.suppliers'), icon: 'suppliers' },
            { to: '/invoices', label: t('nav.invoices'), icon: 'invoices' },
            { to: '/payments', label: t('nav.payments'), icon: 'payments' },
            { to: '/products', label: terminology.term('products', t('nav.products')), icon: 'products' },
            { to: '/stock', label: t('nav.stock'), icon: 'stock' },
            { to: '/deliveries', label: t('nav.deliveries'), icon: 'deliveries' },
        ],
    },
    {
        key: 'groupTools',
        icon: 'display',
        items: [
            { to: '/dashboards', label: t('nav.dashboards'), icon: 'display' },
            { to: '/assistant', label: t('nav.assistant'), icon: 'assistant' },
            { to: '/reports', label: t('nav.reports'), icon: 'reports' },
            { to: '/targets', label: t('nav.targets'), icon: 'targets' },
            { to: '/exports', label: t('nav.exports'), icon: 'exports' },
            { to: '/notifications', label: t('nav.notifications'), icon: 'notifications' },
            { to: '/definitions', label: t('nav.definitions'), icon: 'definitions' },
        ],
    },
    {
        key: 'admin',
        icon: 'sliders',
        items: [
            { to: '/admin/users', label: t('nav.adminUsers'), icon: 'users' },
            { to: '/admin/recoveries', label: t('nav.adminRecoveries'), icon: 'recover' },
            { to: '/admin/files', label: t('nav.adminFiles'), icon: 'setAside' },
            { to: '/admin/permissions', label: t('nav.adminPermissions'), icon: 'permissions' },
            { to: '/admin/roles', label: t('nav.adminRoles'), icon: 'roles' },
            { to: '/admin/companies', label: t('nav.adminCompanies'), icon: 'companies' },
            { to: '/admin/odoo', label: t('nav.adminOdoo'), icon: 'odoo' },
            { to: '/admin/sync', label: t('nav.adminSync'), icon: 'sync' },
            { to: '/admin/brands', label: t('nav.adminBrands'), icon: 'brands' },
            { to: '/admin/thresholds', label: t('nav.adminThresholds'), icon: 'thresholds' },
            { to: '/admin/ai', label: t('nav.adminAi'), icon: 'ai' },
            { to: '/admin/benchmarks', label: t('nav.adminBenchmarks'), icon: 'benchmark' },
            { to: '/admin/data-quality', label: t('nav.adminQuality'), icon: 'quality' },
            { to: '/admin/reconciliation', label: t('nav.adminReconciliation'), icon: 'reconcile' },
            { to: '/admin/accounts', label: t('nav.adminAccounts'), icon: 'classify' },
            { to: '/admin/audit', label: t('nav.adminAudit'), icon: 'audit' },

            /*
             * V4-OPS. Two links, two keys: reading what broke is not the same authority as deciding
             * that customer data may leave the building, and `admin.manage_integrations` is
             * deliberately not `admin.manage_settings`.
             */
            { to: '/admin/errors', label: t('nav.adminErrors'), icon: 'alert' },
            { to: '/admin/integrations', label: t('nav.adminIntegrations'), icon: 'link' },
        ],
    },
];

/** A centre is one entry for whoever may open any page of it, and leads to the first of those that is theirs. */
const WAYS_IN = { '/legal': wayIntoTheCenter, '/strategy': wayIntoStrategy, '/workforce': wayIntoWorkforce, '/enterprise': wayIntoEnterprise };

/**
 * Where an entry leads for this reader, or null where it is not theirs. `opens` is `useOpenable`'s.
 * Somebody from outside starts on their own page of the engagement.
 */
export const leadsTo = ({ to }, opens, isFromOutside = false) => {
    if (to === '/legal' && isFromOutside) return to;

    return to in WAYS_IN ? WAYS_IN[to](opens) : opens(to);
};
