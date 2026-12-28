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
 * The rail: the mark of the house, every place of the application by its mark and its name, and under the one being read its pages,
 * hung on the current that runs down the rail. In a middle window it is a dock of marks alone: every place of the application by its mark, with its name beside it when it is pointed at or reached by the keyboard,
 * and at its end the map of all of them. A place that is not this reader's is simply absent.
 */
import { computed } from 'vue';
import { useAuthStore } from '../stores/auth.js';
import { useUiStore } from '../stores/ui.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useAreas } from '../composables/useAreas.js';
import { useI18n } from '../i18n/index.js';
import HouseMark from './frame/HouseMark.vue';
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

const { areas } = useAreas();


const isOpen = computed(() => ui.navOpen);

/** What hangs under the place being read: its pages, or the groups of a center, each leading to the first page of it. */
const under = (area) => (area.groups.length > 0
    ? area.groups.map((one) => ({ key: one.key, to: one.pages[0].to, label: one.name, current: one.pages.some((page) => page.current) }))
    : area.pages.length > 1 ? area.pages.map((page) => ({ key: page.to, ...page })) : []);
</script>

<template>
  <nav class="dock ink" :aria-label="t('nav.map')">
    <!-- The current of the house, at rest in the foot of the rail. -->
    <svg class="dock__water" viewBox="0 0 216 260" preserveAspectRatio="none" aria-hidden="true">
      <path v-for="n in 9" :key="n" :d="`M-10 ${60 + n * 19}C50 ${20 + n * 21} 90 ${130 + n * 13} 226 ${28 + n * 20}`" :style="{ opacity: 0.05 + n * 0.035 }" />
    </svg>
    <router-link to="/" class="dock__house" :aria-label="t('nav.dashboard')"><span class="dock__sign"><HouseMark size="21px" /></span><span class="dock__called" lang="en">Premier</span></router-link>
    <ul class="dock__list">
      <li v-for="area in areas" :key="area.key" :class="{ 'dock__area--now': area.current }">
        <router-link :to="area.to" class="dock__place" :class="{ 'dock__place--now': area.current }" :aria-current="area.current ? 'true' : undefined">
          <UiIcon :name="area.icon" :size="19" />
          <span class="dock__name">{{ area.name }}
            <!-- How much waits, where anything does. A nought would only be one more thing to read. -->
            <span v-if="area.waiting > 0" class="sr-only">{{ tn('nav.waiting', area.waiting) }}</span>
          </span>
          <span v-if="area.waiting > 0" class="dock__waits" aria-hidden="true" />
        </router-link>
        <ul v-if="area.current && under(area).length > 0" class="dock__pages">
          <li v-for="page in under(area)" :key="page.key"><router-link :to="page.to" class="dock__page" :class="{ 'dock__page--now': page.current }" :aria-current="page.current ? 'page' : undefined"><span>{{ page.label }}</span></router-link></li>
        </ul>
      </li>
    </ul>
    <button type="button" class="dock__place dock__place--map" aria-haspopup="dialog" :aria-expanded="isOpen" @click="ui.openMap()">
      <UiIcon name="map" :size="19" />
      <span class="dock__name">{{ t('nav.map') }}</span>
    </button>
  </nav>
  <PageMap :areas="areas" :open="isOpen" :looks="ui.mapLooks" @close="ui.toggleNav(false)" />
</template>

<style scoped>
.dock {
    position: fixed;
    inset-block: 12px;
    inset-inline-start: 12px;
    z-index: 40;
    display: flex;
    flex-direction: column;
    gap: 2px;
    inline-size: 222px;
    padding: 14px 10px 10px;
    overflow: hidden;
    border-radius: 24px;
    background:
        radial-gradient(340px 260px at 100% 0, rgb(47 208 189 / 0.34), transparent 70%),
        radial-gradient(300px 260px at 0 100%, rgb(255 108 73 / 0.20), transparent 70%),
        linear-gradient(180deg, #0c3a48, #052029 62%, #041a22);
    box-shadow: inset 0 1px 0 rgb(190 250 245 / 0.35), inset 0 0 0 1px rgb(150 225 230 / 0.10), 0 20px 40px rgb(0 20 30 / 0.28);
}
.dock > :not(.dock__water) { position: relative; z-index: 1; }
.dock__water { position: absolute; inset-inline: 0; inset-block-end: 0; inline-size: 100%; block-size: 260px; pointer-events: none; }
.dock__water path { fill: none; stroke: #7ff0e0; stroke-width: 1.2; vector-effect: non-scaling-stroke; }
.dock__house { display: flex; align-items: center; gap: 10px; min-height: 40px; margin: 0 4px 12px; color: var(--text); text-decoration: none; }
.dock__sign { display: grid; place-items: center; inline-size: 38px; block-size: 38px; border-radius: 12px; background: linear-gradient(150deg, var(--lime-a), var(--lime-b)); color: #06212a; box-shadow: inset 0 1px 0 rgb(255 255 255 / 0.7), 0 6px 16px rgb(190 235 40 / 0.22); }
.dock__called { font-size: 19px; font-weight: 700; letter-spacing: -0.02em; }
.dock__list { display: flex; flex-direction: column; gap: 2px; min-block-size: 0; margin: 0; padding: 0; overflow-y: auto; list-style: none; scrollbar-width: none; }
.dock__place {
    position: relative;
    display: flex;
    align-items: center;
    gap: 9px;
    inline-size: 100%;
    min-height: 38px;
    padding: 0 10px;
    border: 0;
    border-radius: 12px;
    background: none;
    color: var(--text-2);
    font: inherit;
    font-size: var(--type-1);
    text-align: start;
    text-decoration: none;
    cursor: pointer;
    transition: color var(--time-quick) var(--spring), background-color var(--time-quick) var(--spring);
}
.dock__place:hover { color: var(--text); background: rgb(160 240 240 / 0.08); }
.dock__place--now, .dock__place--now:hover { color: #0a2a10; background: linear-gradient(100deg, var(--lime-b), var(--lime-a)); font-weight: 600; box-shadow: inset 0 1px 0 rgb(255 255 255 / 0.6); }
.dock__name { min-inline-size: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.dock__place--map { margin-block-start: auto; color: var(--text); background: rgb(160 240 240 / 0.09); }
.dock__waits { flex: none; inline-size: 9px; block-size: 9px; margin-inline-start: auto; border-radius: 99px; background: var(--signal); box-shadow: 0 0 0 4px rgb(255 144 104 / 0.2); }
/* The pages of a place hang on the current. */
.dock__pages { position: relative; display: grid; margin: 4px 0 8px; padding: 0; padding-inline-start: 20px; list-style: none; }
.dock__pages::before { content: ''; position: absolute; inset-block: 2px 12px; inset-inline-start: 20px; inline-size: 2px; border-radius: 2px; background: linear-gradient(180deg, var(--lime-b), #2fd0bd 40%, rgb(47 208 189 / 0.12)); }
.dock__page { position: relative; display: flex; align-items: center; min-height: 31px; padding-inline: 16px 8px; color: var(--text-3); font-size: var(--type-1); text-decoration: none; white-space: nowrap; transition: color var(--time-quick); }
.dock__page span { overflow: hidden; text-overflow: ellipsis; }
.dock__page:hover { color: var(--text); }
.dock__page--now { color: var(--text); font-weight: 600; }
.dock__page--now::before { content: ''; position: absolute; inset-block-start: 50%; inset-inline-start: -4px; inline-size: 10px; block-size: 10px; border-radius: 99px; background: var(--lime-a); box-shadow: 0 0 0 4px rgb(210 248 67 / 0.2); translate: 0 -50%; }
@media (max-height: 760px) { .dock__place { min-height: 34px; } .dock__page { min-height: 27px; } }
/* In a middle window the names step aside. */
@media (max-width: 1239px) {
    .dock { inline-size: 68px; padding-inline: 10px; }
    .dock__pages, .dock__called { display: none; }
    .dock__place { justify-content: center; padding: 0; min-height: 44px; }
    .dock__name { position: absolute; overflow: hidden; inline-size: 1px; block-size: 1px; clip-path: inset(50%); }
    .dock__waits { position: absolute; inset-block-start: 8px; inset-inline-end: 8px; }
    .dock__house { justify-content: center; margin-inline: 0; }
}
/* In a small window the map holds them all, and the command bar opens it. */
@media (max-width: 899px) { .dock { display: none; } }
@media print { .dock { display: none; } }
</style>
