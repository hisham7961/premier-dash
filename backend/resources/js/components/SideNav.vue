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
</script>

<script setup>
/*
 * The dock: every place of the application by its mark, with its name beside it when it is pointed at or reached by the keyboard,
 * and at its end the map of all of them. A place that is not this reader's is simply absent.
 */
import { computed, ref } from 'vue';
import { useAuthStore } from '../stores/auth.js';
import { useUiStore } from '../stores/ui.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useAreas } from '../composables/useAreas.js';
import { useSlidingMark } from '../composables/useSlidingMark.js';
import { useI18n } from '../i18n/index.js';
import PageMap from './frame/PageMap.vue';
import UiIcon from './UiIcon.vue';

const auth = useAuthStore();
const ui = useUiStore();
const { t, tn } = useI18n();

/*
 * What this business calls an order and a product — V3 §15. The navigation is the first place the word is read, so it is
 * where the profile is fetched; every other screen that asks finds it already loaded. `term()` can only replace a default
 * label, never blank one.
 */
const terminology = useTerminologyStore();
if (!auth.isFromOutside) terminology.load();

const { areas, here } = useAreas();

const dock = ref(null);
const mark = ref(null);
const { place, ready } = useSlidingMark(dock, mark, () => here.value?.key ?? null, '[aria-current="true"]');

const isOpen = computed(() => ui.navOpen);
</script>

<template>
  <nav ref="dock" class="dock" :aria-label="t('nav.map')">
    <span v-show="ready" ref="mark" class="dock__mark" :style="place" aria-hidden="true" />
    <router-link
      v-for="area in areas" :key="area.key" :to="area.to" class="dock__place"
      :class="{ 'dock__place--now': area.current, 'dock__place--bare': area.current && !ready }" :aria-current="area.current ? 'true' : undefined"
    >
      <UiIcon :name="area.icon" :size="20" />
      <span class="dock__name">{{ area.name }}
        <!-- How much waits, where anything does. A nought would only be one more thing to read. -->
        <span v-if="area.waiting > 0" class="dock__count">{{ tn('nav.waiting', area.waiting) }}</span>
      </span>
      <span v-if="area.waiting > 0" class="dock__waits" aria-hidden="true" />
    </router-link>
    <button type="button" class="dock__place dock__place--map" aria-haspopup="dialog" :aria-expanded="isOpen" @click="ui.openMap()">
      <UiIcon name="menu" :size="20" />
      <span class="dock__name">{{ t('nav.map') }}</span>
    </button>
  </nav>
  <PageMap :areas="areas" :open="isOpen" :looks="ui.mapLooks" @close="ui.toggleNav(false)" />
</template>

<style scoped>
.dock {
    position: fixed;
    inset-block-start: 50%;
    inset-inline-start: var(--space-4);
    z-index: 40;
    display: grid;
    gap: var(--space-1);
    width: 64px;
    padding: var(--space-2);
    background: var(--tile);
    border-radius: var(--space-6);
    translate: 0 -50%;
}
.dock__place {
    position: relative;
    z-index: 1;
    display: grid;
    place-items: center;
    width: 48px;
    height: 48px;
    padding: 0;
    border: 0;
    border-radius: var(--corner-pill);
    background: none;
    color: var(--text-2);
    cursor: pointer;
    transition: color var(--time-quick) var(--spring);
}
.dock__place:hover { color: var(--text); }
.dock__place--now, .dock__place--now:hover { color: var(--on-bone); }
.dock__place--bare { background: var(--bone); }
.dock__place--map { margin-block-start: var(--space-3); }
.dock__place--map::before { content: ''; position: absolute; inset: calc(-1 * var(--space-2)) var(--space-3) auto; border-block-start: 1px solid var(--line); }
.dock__mark { position: absolute; z-index: 0; border-radius: var(--corner-pill); background: var(--bone); transform-origin: 0 0; }
.dock__waits {
    position: absolute;
    inset-block-start: var(--space-3);
    inset-inline-end: var(--space-3);
    width: 9px;
    height: 9px;
    border-radius: var(--corner-pill);
    background: var(--text);
    box-shadow: 0 0 0 3px var(--tile);
}
.dock__place--now .dock__waits { background: var(--on-bone); box-shadow: 0 0 0 3px var(--bone); }
.dock__name {
    position: absolute;
    inset-block-start: 50%;
    inset-inline-start: calc(100% + var(--space-4));
    padding: var(--space-2) var(--space-4);
    border-radius: var(--corner-pill);
    background: var(--bone);
    color: var(--on-bone);
    font-size: var(--type-1);
    font-weight: 500;
    white-space: nowrap;
    opacity: 0;
    translate: 0 -50%;
    transform: translateX(-6px);
    pointer-events: none;
    transition: opacity var(--time-quick) var(--spring), transform var(--time-quick) var(--spring);
}
html[dir='rtl'] .dock__name { transform: translateX(6px); }
.dock__place:is(:hover, :focus-visible) .dock__name { opacity: 1; transform: none; }
.dock__count { margin-inline-start: var(--space-2); font-weight: 400; }
/* A window lower than the dock: the places stand closer. */
@media (max-height: 640px) {
    .dock { gap: 0; }
    .dock__place { height: 40px; }
    .dock__place--now, .dock__mark { border-radius: var(--corner-inner); }
}
/* In a small window the map holds them all, and the command bar opens it. */
@media (max-width: 899px) { .dock { display: none; } }
@media print { .dock { display: none; } }
</style>
