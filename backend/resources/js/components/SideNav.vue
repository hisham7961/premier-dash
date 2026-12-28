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
 * The rail: the mark of the house, every place of the application by its mark, and at its end the map of all of them. It is black in
 * both themes. At rest it is a row of round buttons, each with its name beside it when it is pointed at or reached by the keyboard.
 * Whoever keeps it open has the names in it, and under the place being read its pages, hung on the current that runs down the rail.
 * A place that is not this reader's is simply absent.
 */
import { computed, nextTick, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { useAuthStore } from '../stores/auth.js';
import { useUiStore } from '../stores/ui.js';
import { useTerminologyStore } from '../stores/terminology.js';
import { useAreas } from '../composables/useAreas.js';
import { useI18n } from '../i18n/index.js';
import { useSlidingMark } from '../composables/useSlidingMark.js';
import { centerOf } from '../lib/centerOf.js';
import CenterLight from './frame/CenterLight.vue';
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

const { areas, here } = useAreas();
const route = useRoute();
const center = computed(() => centerOf(route?.path ?? '/'));

const list = ref(null);
const mark = ref(null);
const { place, ready } = useSlidingMark(list, mark, () => `${here.value?.key}${ui.railOpen}`, '[aria-current="true"]');
// In a low window the place being read may lie beneath the edge of the list.
watch(() => here.value?.key, async () => { await nextTick(); list.value?.querySelector?.('[aria-current="true"]')?.scrollIntoView?.({ block: 'nearest' }); });

const isOpen = computed(() => ui.navOpen);

/** What hangs under the place being read: its pages, or the groups of a center, each leading to the first page of it. */
const under = (area) => (area.groups.length > 0
    ? area.groups.map((one) => ({ key: one.key, to: one.pages[0].to, label: one.name, current: one.pages.some((page) => page.current) }))
    : area.pages.length > 1 ? area.pages.map((page) => ({ key: page.to, ...page })) : []);
</script>

<template>
  <nav class="dock ink" :class="{ 'dock--named': ui.railOpen }" :aria-label="t('nav.map')">
    <!-- The light of the center being read, at rest in the foot of the rail. -->
    <span class="dock__light" aria-hidden="true"><Transition name="fade"><CenterLight :key="center" :center="center" :strength="0.85" /></Transition></span>
    <router-link to="/" class="dock__house" :aria-label="t('nav.dashboard')"><span class="dock__sign"><HouseMark size="24px" /></span><span class="dock__called" lang="en">Premier</span></router-link>
    <ul ref="list" class="dock__list">
      <span v-show="ready" ref="mark" class="dock__mark" :style="place" aria-hidden="true" />
      <li v-for="area in areas" :key="area.key">
        <router-link :to="area.to" class="dock__place" :class="{ 'dock__place--now': area.current, 'dock__place--bare': area.current && !ready }" :aria-current="area.current ? 'true' : undefined">
          <UiIcon :name="area.icon" :size="20" />
          <span class="dock__name">{{ area.name }}
            <!-- How much waits, where anything does. A nought would only be one more thing to read. -->
            <span v-if="area.waiting > 0" class="dock__count">{{ tn('nav.waiting', area.waiting) }}</span>
          </span>
          <span v-if="area.waiting > 0" class="dock__waits" aria-hidden="true"><b>{{ area.waiting }}</b></span>
        </router-link>
        <ul v-if="ui.railOpen && area.current && under(area).length > 0" class="dock__pages">
          <li v-for="page in under(area)" :key="page.key"><router-link :to="page.to" class="dock__page" :class="{ 'dock__page--now': page.current }" :aria-current="page.current ? 'page' : undefined">{{ page.label }}</router-link></li>
        </ul>
      </li>
    </ul>
    <button type="button" class="dock__place dock__keep" :aria-expanded="ui.railOpen" @click="ui.keepRail(!ui.railOpen)">
      <span class="dock__turn" :class="{ 'dock__turn--back': ui.railOpen }"><UiIcon name="chevron" class="mirror" :size="20" /></span>
      <span class="dock__name">{{ t(ui.railOpen ? 'nav.railClose' : 'nav.railOpen') }}</span>
    </button>
    <button type="button" class="dock__place" aria-haspopup="dialog" :aria-expanded="isOpen" @click="ui.openMap()">
      <UiIcon name="menu" :size="20" />
      <span class="dock__name">{{ t('nav.map') }}</span>
    </button>
  </nav>
  <PageMap :areas="areas" :open="isOpen" :looks="ui.mapLooks" @close="ui.toggleNav(false)" />
</template>

<style scoped>
.dock {
    position: fixed;
    inset-block-start: var(--space-3);
    block-size: calc(100dvh - 2 * var(--space-3));
    inset-inline-start: max(var(--space-3), calc(50vw - 888px));
    z-index: 40;
    display: flex;
    flex-direction: column;
    gap: var(--space-2);
    inline-size: var(--frame-rail);
    padding: var(--space-4);
    border-radius: calc(var(--frame-rail) / 2);
    background: linear-gradient(var(--fill-a), var(--fill-b));
    box-shadow: inset 0 1px 0 var(--lit-a), inset 0 0 0 1px var(--lit-b);
    transition: inline-size var(--time-slow) var(--spring), border-radius var(--time-slow) var(--spring);
}
.dock > :not(.dock__light) { position: relative; z-index: 1; }
.dock__light { position: absolute; inset: 0; overflow: hidden; border-radius: inherit; pointer-events: none; }
.dock__light > * { inset-block-start: auto; block-size: 46%; }
.dock__house { display: flex; align-items: center; gap: var(--space-3); flex: none; color: var(--text); text-decoration: none; }
/* The brand is water, and nothing that is counted. */
.dock__sign { display: grid; place-items: center; flex: none; inline-size: 48px; block-size: 48px; border-radius: var(--corner-inner) var(--corner-inner) var(--corner-inner) var(--corner-mark); background: linear-gradient(150deg, var(--aqua-from), var(--teal-to) 45%, var(--petrol-from)); color: #fff; box-shadow: inset 0 1px 0 rgb(255 255 255 / 0.5); }
.dock__sign { color: var(--on-bone); }
.dock__called { display: none; font-size: var(--type-4); font-weight: var(--weight-lead); }
.dock__list { position: relative; display: flex; flex-direction: column; gap: var(--space-2); min-block-size: 0; margin: auto 0; padding: 0; list-style: none; scrollbar-width: none; }
.dock__place {
    position: relative;
    z-index: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    flex: none;
    inline-size: 48px;
    min-block-size: 48px;
    padding: 0;
    border: 0;
    border-radius: var(--corner-tile);
    background: rgb(255 255 255 / 0.06);
    color: var(--text-2);
    font: inherit;
    font-size: var(--type-1);
    line-height: var(--leading-head);
    text-align: start;
    text-decoration: none;
    cursor: pointer;
    transition: color var(--time-quick) var(--spring), background-color var(--time-quick) var(--spring);
}
.dock__place:hover { color: var(--text); background: rgb(255 255 255 / 0.15); }
.dock__place--now, .dock__place--now:hover { color: var(--on-signal); background: none; }
.dock__place--bare, .dock__place--bare:hover { background: var(--signal); }
.dock__mark { position: absolute; z-index: 0; border-radius: var(--corner-tile); background: var(--signal); transform-origin: 0 0; }
.dock__waits { position: absolute; inset-block-start: 11px; inset-inline-end: 11px; inline-size: 9px; block-size: 9px; border-radius: var(--corner-pill); background: var(--coral-hue); box-shadow: 0 0 0 3px var(--fill-a); }
.dock__waits b { display: none; }
.dock__place--now .dock__waits { background: var(--on-signal); box-shadow: 0 0 0 3px var(--signal); }

/* At rest a name stands beside its mark for as long as somebody asks for it. */
.dock:not(.dock--named) .dock__name {
    position: absolute;
    inset-block-start: 50%;
    inset-inline-start: calc(100% + var(--space-5));
    padding: var(--space-2) var(--space-4);
    border-radius: var(--corner-pill);
    background: var(--bone);
    color: var(--on-bone);
    font-weight: var(--weight-word);
    white-space: nowrap;
    box-shadow: var(--e2);
    opacity: 0;
    visibility: hidden;
    translate: 0 -50%;
    transform: translateX(-6px);
    pointer-events: none;
    transition: opacity var(--time-quick) var(--spring), transform var(--time-quick) var(--spring), visibility var(--time-quick);
}
html[dir='rtl'] .dock:not(.dock--named) .dock__name { transform: translateX(6px); }
html .dock:not(.dock--named) .dock__place:is(:hover, :focus-visible) .dock__name { opacity: 1; visibility: visible; transform: none; }
.dock__count { margin-inline-start: var(--space-2); font-weight: var(--weight-text); }
.dock__keep { margin-block-start: auto; }
.dock__turn { display: grid; transition: rotate var(--time-base) var(--spring); }
.dock__turn--back { rotate: 180deg; }

/* With its names. A name that is long has a second line. */
@media (min-width: 1240px) {
    .dock--named { inline-size: var(--frame-open); border-radius: var(--corner-tile); }
    .dock--named .dock__called { display: block; }
    .dock--named .dock__list { margin: var(--space-3) 0 0; overflow-y: auto; }
    .dock--named .dock__place { justify-content: flex-start; gap: var(--space-3); inline-size: 100%; min-block-size: 44px; padding: var(--space-1) var(--space-4); background: none; border-radius: var(--corner-tile); }
    .dock--named .dock__place:hover { background: rgb(255 255 255 / 0.1); }
    .dock--named .dock__place--now, .dock--named .dock__place--now:hover { font-weight: var(--weight-name); background: none; }
    .dock--named .dock__place--bare { background: var(--signal); }
    .dock--named .dock__name { min-inline-size: 0; }
    .dock--named .dock__name .dock__count { position: absolute; overflow: hidden; inline-size: 1px; block-size: 1px; clip-path: inset(50%); }
    .dock--named .dock__waits { position: static; display: grid; place-items: center; flex: none; inline-size: auto; min-inline-size: 22px; block-size: 22px; margin-inline-start: auto; padding-inline: var(--space-2); box-shadow: none; color: var(--coral-on); font-size: var(--type-0); }
    .dock--named .dock__waits b { display: block; }
    .dock--named .dock__place--now .dock__waits { color: var(--signal); box-shadow: none; }
    /* The pages of a place hang on the current. */
    .dock--named .dock__pages { position: relative; display: grid; margin: var(--space-2) 0 var(--space-2); padding: 0; padding-inline-start: var(--space-5); list-style: none; }
    .dock__pages::before { content: ''; position: absolute; inset-block: 0 16px; inset-inline-start: 23px; inline-size: 2px; border-radius: var(--corner-mark); background: linear-gradient(var(--aqua-hue), var(--petrol-hue)); }
    .dock__page { position: relative; display: flex; align-items: center; min-block-size: 34px; padding: var(--space-1) var(--space-4); padding-inline-end: var(--space-2); color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-head); text-decoration: none; transition: color var(--time-quick) var(--spring); }
    .dock__page:hover { color: var(--text); }
    .dock__page--now { color: var(--text); font-weight: var(--weight-name); }
    .dock__page--now::before { content: ''; position: absolute; inset-block-start: 50%; inset-inline-start: -5px; inline-size: 10px; block-size: 10px; border-radius: var(--corner-pill); background: var(--signal); box-shadow: 0 0 0 4px var(--fill-a); translate: 0 -50%; }
}
/* Beside a middle window there is no room for the names, whoever keeps them. */
@media (max-width: 1239px) { .dock__keep, .dock__pages { display: none; } .dock__list { margin-block-end: auto; } .dock--named .dock__name { position: absolute; overflow: hidden; inline-size: 1px; block-size: 1px; clip-path: inset(50%); } }
/* A window lower than the rail: the places stand closer, and go on beneath its edge. */
@media (max-height: 800px) {
    .dock { gap: var(--space-1); }
    .dock__list { gap: 0; }
    .dock:not(.dock--named) .dock__place { min-block-size: 42px; }
}
/* In a small window the map holds them all, and the command bar opens it. */
@media (max-width: 899px) { .dock { display: none; } }
@media print { .dock { display: none; } }
</style>
