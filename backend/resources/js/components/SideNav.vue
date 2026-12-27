<script>
import { wayIntoTheCenter } from '../lib/legalModules.js';
import { wayIntoStrategy } from '../lib/strategy/center.js';
import { wayIntoEnterprise } from '../lib/enterprise/center.js';
import { wayIntoWorkforce } from '../lib/workforce/center.js';

/*
 * What the main menu holds, group by group. Whose a page is, the server says.
 *
 * It is handed the words it is written in, because the search finds a page by its name in either
 * language. `terminology` says what this business calls an order and a product.
 */
export const menuOf = (t, terminology, waiting = null) => [
    {
        key: 'groupAnalytics',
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
        items: [
            { to: '/legal', label: t('nav.legal'), icon: 'legal', waiting },
        ],
    },
    {
        // One entry as well: where the companies stand against the world outside, and what to do next.
        key: 'groupStrategy',
        items: [
            { to: '/strategy', label: t('nav.strategy'), icon: 'strategy' },
        ],
    },
    {
        // And one for who works on all of it: the employees that are not people, and the people beside them.
        key: 'groupWorkforce',
        items: [
            { to: '/workforce', label: t('nav.workforce'), icon: 'workforce' },
        ],
    },
    {
        // One entry for every system the companies work with, and what those tell together.
        key: 'groupEnterprise',
        items: [
            { to: '/enterprise', label: t('nav.enterprise'), icon: 'enterprise' },
        ],
    },
    {
        // The screens that answer "what should I do", rather than "what happened". They are kept
        // apart from the overview because an owner reaches for them at a different moment.
        key: 'groupPlanning',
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
</script>

<script setup>
/* The navigation. A page that is not this reader's is simply absent from it. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { useAuthStore } from '../stores/auth.js';
import { useUiStore } from '../stores/ui.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useI18n } from '../i18n/index.js';
import { useOpenable } from '../composables/useOpenable.js';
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

const opens = useOpenable();
/** An adviser is told of what waits in the notices of this menu, and finds the rest in the center's own. */
const addressOf = (item) => leadsTo(item, opens, auth.isFromOutside);

/** A centre is marked on every page of it, also for a reader whose way in is not its first page. */
const route = useRoute();
const isWithin = ({ home }) => home in WAYS_IN && (route?.path === home || route?.path.startsWith(`${home}/`));

const visibleGroups = computed(() =>
    groups.value
        .map((group) => ({ ...group, items: group.items.map((item) => ({ ...item, home: item.to, to: addressOf(item) })).filter(({ to }) => to !== null) }))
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
                    :class="{ 'nav__item--active': isWithin(item) }"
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
    gap: var(--space-2);
    padding: var(--space-4) var(--space-4) var(--space-4);
}
.nav__mark {
    width: 30px;
    height: 30px;
    border-radius: var(--corner-inner);
    background: var(--hero);
    color: var(--text-on-brand);
    display: grid;
    place-items: center;
    font-weight: 500;
    font-size: var(--type-2);
}
.nav__name {
    font-weight: 500;
    font-size: var(--type-2);
}
.nav__scroll {
    overflow-y: auto;
    padding: 0 var(--space-3) var(--space-5);
    flex: 1;
}
.nav__group {
    margin-block-end: var(--space-4);
}
.nav__legend {
    margin: 0 0 var(--space-2);
    padding-inline: var(--space-2);
    color: var(--text-subtle);
}
.nav__item {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    padding: var(--space-2) var(--space-3);
    border-radius: var(--radius-sm);
    color: var(--text-muted);
    text-decoration: none;
    font-size: var(--type-1);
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
    font-weight: 500;
}
.nav__icon {
    color: var(--text-subtle);
}
.nav__waiting {
    margin-inline-start: auto;
    padding: 0 var(--space-2);
    border: 1px solid var(--border);
    border-radius: var(--radius-sm);
    font-size: var(--type-0);
    font-weight: 500;
    line-height: var(--leading-body);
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
        transition: transform var(--time-base) var(--spring);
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
