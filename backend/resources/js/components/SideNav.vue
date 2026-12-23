<script>
/*
 * What the main menu holds, group by group, each page with the permission it needs.
 *
 * It is handed the words it is written in, because the search finds a page by its name in either
 * language. `terminology` says what this business calls an order and a product.
 */
export const menuOf = (t, terminology, waiting = null) => [
    {
        key: 'groupAnalytics',
        items: [
            { to: '/', label: t('nav.dashboard'), icon: 'dashboard', permission: 'dashboard.view', exact: true },
            { to: '/statistics', label: t('nav.statistics'), icon: 'statistics', permission: 'dashboard.view' },
            { to: '/explorer', label: t('nav.explorer'), icon: 'explorer', permission: 'dashboard.view' },
            { to: '/outlook', label: t('nav.outlook'), icon: 'outlook', permission: 'dashboard.view' },
            { to: '/insights', label: t('nav.insights'), icon: 'insights', permission: 'dashboard.view' },
            { to: '/insights/decisions', label: t('nav.decisions'), icon: 'decisions', permission: 'dashboard.view' },
            { to: '/sales', label: t('nav.sales'), icon: 'sales', permission: 'sales.view' },
            { to: '/subscriptions', label: t('nav.subscriptions'), icon: 'subscriptions', permission: 'sales.view' },
            { to: '/finance', label: t('nav.finance'), icon: 'finance', permission: 'finance.view' },
            { to: '/finance/consolidation', label: t('nav.consolidation'), icon: 'consolidation', permission: 'finance.view_consolidation' },
            { to: '/inventory', label: t('nav.inventory'), icon: 'inventory', permission: 'inventory.view' },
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
        items: [
            { to: '/legal', label: t('nav.legal'), icon: 'legal', permission: 'legal.view', waiting },
        ],
    },
    {
        // The screens that answer "what should I do", rather than "what happened". They are kept
        // apart from the overview because an owner reaches for them at a different moment.
        key: 'groupPlanning',
        items: [
            { to: '/cash-flow', label: t('nav.cashFlow'), icon: 'cash', permission: 'finance.view' },
            { to: '/budgets', label: t('nav.budgets'), icon: 'budget', permission: 'targets.view' },
            { to: '/what-if', label: t('nav.whatIf'), icon: 'scenario', permission: 'finance.view' },
            { to: '/reorder', label: t('nav.reorder'), icon: 'reorder', permission: 'inventory.view' },
            { to: '/abc', label: t('nav.abc'), icon: 'abc', permission: 'dashboard.view' },
        ],
    },
    {
        key: 'groupRecords',
        items: [
            { to: '/orders', label: terminology.term('orders', t('nav.orders')), icon: 'orders', permission: 'sales.view' },
            { to: '/customers', label: t('nav.customers'), icon: 'customers', permission: 'sales.view_customers' },
            { to: '/purchase-orders', label: t('nav.purchases'), icon: 'purchases', permission: 'purchases.view' },
            { to: '/suppliers', label: t('nav.suppliers'), icon: 'suppliers', permission: 'purchases.view' },
            { to: '/invoices', label: t('nav.invoices'), icon: 'invoices', permission: 'finance.view' },
            { to: '/payments', label: t('nav.payments'), icon: 'payments', permission: 'finance.view' },
            { to: '/products', label: terminology.term('products', t('nav.products')), icon: 'products', permission: 'products.view' },
            { to: '/stock', label: t('nav.stock'), icon: 'stock', permission: 'inventory.view' },
            { to: '/deliveries', label: t('nav.deliveries'), icon: 'deliveries', permission: 'inventory.view' },
        ],
    },
    {
        key: 'groupTools',
        items: [
            { to: '/dashboards', label: t('nav.dashboards'), icon: 'display', permission: 'dashboard.view' },
            { to: '/assistant', label: t('nav.assistant'), icon: 'assistant', permission: 'ai.use' },
            { to: '/reports', label: t('nav.reports'), icon: 'reports', permission: 'reports.view' },
            { to: '/targets', label: t('nav.targets'), icon: 'targets', permission: 'targets.view' },
            { to: '/exports', label: t('nav.exports'), icon: 'exports', permission: 'reports.export' },
            { to: '/notifications', label: t('nav.notifications'), icon: 'notifications', permission: null },
            { to: '/definitions', label: t('nav.definitions'), icon: 'definitions', permission: null },
        ],
    },
    {
        key: 'admin',
        items: [
            { to: '/admin/users', label: t('nav.adminUsers'), icon: 'users', permission: 'admin.manage_users' },
            { to: '/admin/recoveries', label: t('nav.adminRecoveries'), icon: 'recover', permission: 'admin.recover_accounts' },
            { to: '/admin/files', label: t('nav.adminFiles'), icon: 'setAside', permission: 'admin.decide_files' },
            { to: '/admin/permissions', label: t('nav.adminPermissions'), icon: 'permissions', permission: 'admin.manage_users' },
            { to: '/admin/roles', label: t('nav.adminRoles'), icon: 'roles', permission: 'admin.manage_roles' },
            { to: '/admin/companies', label: t('nav.adminCompanies'), icon: 'companies', permission: 'admin.manage_companies' },
            { to: '/admin/odoo', label: t('nav.adminOdoo'), icon: 'odoo', permission: 'admin.manage_odoo' },
            { to: '/admin/sync', label: t('nav.adminSync'), icon: 'sync', permission: 'admin.view_sync_health' },
            { to: '/admin/brands', label: t('nav.adminBrands'), icon: 'brands', permission: 'products.manage_brands' },
            { to: '/admin/thresholds', label: t('nav.adminThresholds'), icon: 'thresholds', permission: 'inventory.manage_thresholds' },
            { to: '/admin/ai', label: t('nav.adminAi'), icon: 'ai', permission: 'ai.manage' },
            { to: '/admin/benchmarks', label: t('nav.adminBenchmarks'), icon: 'benchmark', permission: 'ai.manage' },
            { to: '/admin/data-quality', label: t('nav.adminQuality'), icon: 'quality', permission: 'admin.view_sync_health' },
            { to: '/admin/reconciliation', label: t('nav.adminReconciliation'), icon: 'reconcile', permission: 'admin.view_sync_health' },
            { to: '/admin/accounts', label: t('nav.adminAccounts'), icon: 'classify', permission: 'admin.manage_settings' },
            { to: '/admin/audit', label: t('nav.adminAudit'), icon: 'audit', permission: 'admin.view_audit_log' },

            /*
             * V4-OPS. Two links, two keys: reading what broke is not the same authority as deciding
             * that customer data may leave the building, and `admin.manage_integrations` is
             * deliberately not `admin.manage_settings`.
             */
            { to: '/admin/errors', label: t('nav.adminErrors'), icon: 'alert', permission: 'admin.view_errors' },
            { to: '/admin/integrations', label: t('nav.adminIntegrations'), icon: 'link', permission: 'admin.manage_integrations' },
        ],
    },
];

/**
 * Where an entry leads for this reader, or null where it is not theirs.
 *
 * Everything under `/admin` asks for the section as well as for its own permission, as the router
 * does. The legal center is one entry for whoever may open any page of it: `center` is the first of
 * those that is theirs, as `wayIntoTheCenter` says it.
 */
export const leadsTo = ({ to, permission }, can, center) => {
    if (to === '/legal') return center;

    return (!to.startsWith('/admin/') || can('admin.view')) && (!permission || can(permission)) ? to : null;
};
</script>

<script setup>
/*
 * The navigation. Every item declares the permission it needs and is simply absent without
 * it — an executive with no finance permission should not see a Finance link that 403s.
 */
import { computed } from 'vue';
import { useAuthStore } from '../stores/auth.js';
import { useUiStore } from '../stores/ui.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useI18n } from '../i18n/index.js';
import { wayIntoTheCenter } from '../lib/legalModules.js';
import UiIcon from './UiIcon.vue';

const auth = useAuthStore();
const ui = useUiStore();
const { t, tn } = useI18n();

/*
 * What this business calls an order and a product — V3 §15. The navigation is the first place
 * the word is read, so it is where the profile is fetched; every other screen that asks finds
 * it already loaded. `term()` can only replace a default label, never blank one, so a reader
 * whose profile has not arrived yet, or whose business nobody has classified, sees exactly the
 * navigation they saw before this existed.
 */
const terminology = useTerminologyStore();
if (!auth.isFromOutside) terminology.load();

const groups = computed(() => menuOf(t, terminology, auth.legalWaiting));

/** Somebody from outside comes for one thing. A figure their engagement shows them is on its own page, and not on ours. */
const OUTSIDE = ['/legal', '/notifications'];

const center = computed(() => wayIntoTheCenter(auth.canSomewhere, auth.user?.legal_parts_off, auth.user?.legal_parts_resting));
const addressOf = (item) => (auth.isFromOutside
    ? OUTSIDE.find((to) => to === item.to) ?? null
    : leadsTo(item, auth.can, center.value));

const visibleGroups = computed(() =>
    groups.value
        .map((group) => ({ ...group, items: group.items.map((item) => ({ ...item, to: addressOf(item) })).filter(({ to }) => to !== null) }))
        .filter((group) => group.items.length > 0),
);
</script>

<template>
    <nav class="nav" :class="{ 'nav--open': ui.navOpen }" :aria-label="t('nav.dashboard')">
      <!-- The column runs the height of the page; this is the part that sticks (UI-12). -->
      <div class="nav__inner">
        <div class="nav__brand">
            <span class="nav__mark" aria-hidden="true">P</span>
            <span class="nav__name">{{ t('app.name') }}</span>
        </div>

        <div class="nav__scroll">
            <div v-for="group in visibleGroups" :key="group.key" class="nav__group">
                <p class="t-overline nav__legend">{{ t(`nav.${group.key}`) }}</p>
                <router-link
                    v-for="item in group.items"
                    :key="item.to"
                    :to="item.to"
                    class="nav__item"
                    :exact-active-class="item.exact ? 'nav__item--active' : ''"
                    :active-class="item.exact ? '' : 'nav__item--active'"
                    @click="ui.toggleNav(false)"
                >
                    <UiIcon :name="item.icon" class="nav__icon" />
                    <span>{{ item.label }}</span>
                    <!-- How much waits, where anything does. A nought would only be one more thing to read. -->
                    <span v-if="item.waiting > 0" class="nav__waiting figures">
                        <bdi aria-hidden="true" dir="ltr">{{ item.waiting > 99 ? '99+' : item.waiting }}</bdi>
                        <span class="sr-only">{{ tn('nav.waiting', item.waiting) }}</span>
                    </span>
                </router-link>
            </div>
        </div>
      </div>
    </nav>
</template>

<style scoped>
.nav {
    width: 248px;
    flex-shrink: 0;
    background: var(--surface);
    border-inline-end: 1px solid var(--border);
    /*
     * The column is as tall as the page; `.nav__inner` is the viewport-height part that
     * sticks. It used to be `height: 100vh` on the column itself, which is right in a
     * browser and wrong on paper: a full-page capture of a long route showed the sidebar's
     * surface and border stopping partway down with the page background below it (UI-12).
     * A printed or exported view of a page is a real view of it.
     */
    align-self: stretch;
}
.nav__inner {
    display: flex;
    flex-direction: column;
    height: 100vh;
    position: sticky;
    inset-block-start: 0;
}
.nav__brand {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 18px 18px 14px;
}
.nav__mark {
    width: 30px;
    height: 30px;
    border-radius: 9px;
    background: var(--hero);
    color: var(--text-on-brand);
    display: grid;
    place-items: center;
    font-weight: 700;
    font-size: 15px;
}
.nav__name {
    font-weight: 700;
    font-size: 15px;
    letter-spacing: -0.01em;
}
.nav__scroll {
    overflow-y: auto;
    padding: 0 10px 20px;
    flex: 1;
}
.nav__group {
    margin-block-end: 18px;
}
.nav__legend {
    margin: 0 0 6px;
    padding-inline: 8px;
    color: var(--text-subtle);
}
.nav__item {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 10px;
    border-radius: var(--radius-sm);
    color: var(--text-muted);
    text-decoration: none;
    font-size: 14px;
    font-weight: 500;
    min-height: 36px;
}
.nav__item:hover {
    background: var(--surface-sunken);
    color: var(--text);
}
.nav__item--active {
    background: var(--brand-50);
    color: var(--brand-ink);
    font-weight: 600;
}
.nav__icon {
    color: var(--text-subtle);
}
.nav__waiting {
    margin-inline-start: auto;
    padding: 0 7px;
    border: 1px solid var(--border);
    border-radius: var(--radius-sm);
    font-size: 12.5px;
    font-weight: 600;
    line-height: 20px;
    color: var(--text);
}
.nav__item:hover .nav__icon,
.nav__item--active .nav__icon {
    color: inherit;
}

@media (max-width: 899px) {
    .nav {
        position: fixed;
        inset-block: 0;
        inset-inline-start: 0;
        z-index: 50;
        transform: translateX(-100%);
        transition: transform var(--motion-settle) var(--enter);
        box-shadow: var(--e3);
    }
    html[dir='rtl'] .nav {
        transform: translateX(100%);
    }
    /* Fixed to the viewport already: nothing inside it needs to stick as well. */
    .nav__inner {
        position: static;
        height: 100%;
    }
    .nav--open {
        transform: translateX(0) !important;
    }
}
</style>
