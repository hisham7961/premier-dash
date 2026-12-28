<script setup>
/*
 * The main dashboard: what needs the owner now, and then how the business stands.
 *
 * Template T1. The first screen holds the figure of the day on the course it took, and beside it the matters the
 * engine itself found — the ones that were a page away on `/insights` and are the reason anybody opens a dashboard.
 * Under them the state: what was reached against what was planned, the headline figures as one dense list rather than
 * eight equal boxes, where the money stands, and who bought. `docs/design/pages/finance.md` says where each went.
 *
 * Nothing here works a figure out. Every amount, word and reason is the server's own.
 */
import { computed, onMounted, watch, ref } from 'vue';
import { useRouter } from 'vue-router';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import FreshnessLine from '../components/FreshnessLine.vue';
import FreshnessBanners from '../components/FreshnessBanners.vue';
import River from '../components/current/River.vue';
import Pillars from '../components/current/Pillars.vue';
import Ring from '../components/current/Ring.vue';
import Laps from '../components/current/Laps.vue';
import WaterLine from '../components/current/WaterLine.vue';
import Strata from '../components/current/Strata.vue';
import NeedsYou from '../components/layout/NeedsYou.vue';
import TileGrid from '../components/layout/TileGrid.vue';
import Tile from '../components/layout/Tile.vue';
import FigureText from '../components/ui/FigureText.vue';
import ChangeBadge from '../components/ChangeBadge.vue';
import AskButton from '../components/AskButton.vue';
import MetricNotes from '../components/MetricNotes.vue';
import OpenableLink from '../components/legal/OpenableLink.vue';
import StateBlock from '../components/StateBlock.vue';
import StatusChip from '../components/StatusChip.vue';
import { analytics, cashFlow, insights as insightsApi } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useQuestion } from '../composables/useQuestion.js';
import { useOpenable } from '../composables/useOpenable.js';
import { scopeNaming } from '../lib/scope.js';
import { useFilterStore } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { useI18n } from '../i18n/index.js';
import { countryName } from '../lib/countries.js';
import { formatBucket, formatDate, formatNumber } from '../lib/format.js';
import { formatDecimal, formatPercent } from '../lib/money.js';
import { isAvailable } from '../lib/metric.js';

const filters = useFilterStore();
const auth = useAuthStore();
const router = useRouter();
const opens = useOpenable();
const { t, tn, locale } = useI18n();

const filterOpen = ref(false);
const { data, state, load, blocked } = useResource((signal) => analytics.dashboard(filters.query, signal));

const payload = computed(() => data.value?.data ?? null);
const headline = computed(() => payload.value?.headline ?? {});
const position = computed(() => payload.value?.position ?? {});
const meta = computed(() => payload.value?.meta ?? null);
const freshness = computed(() => meta.value?.freshness ?? null);
const hero = computed(() => headline.value.confirmed_orders ?? null);
const money = computed(() => ({ currency: meta.value?.reporting_currency ?? null, decimals: meta.value?.reporting_currency_decimals ?? 2 }));

/** The days the answer covers, in the words the period control uses, so the two never disagree. */
const period = computed(() => {
    const range = meta.value?.range ?? null;
    if (range === null) return null;
    if (range.preset && range.preset !== 'custom') return t(`range.${range.preset}`);

    return range.start && range.end ? `${formatDate(range.start, locale.value)} \u2013 ${formatDate(range.end, locale.value)}` : null;
});

/*
 * The scope of the answer, named.
 *
 * `!scope.length || scope.length === auth.companies.length` was one condition for two cases
 * and it is true when both sides are empty, so "no company is selected" was labelled "All
 * companies" — on the landing page, in the largest words on it, with "—" and "Nothing here
 * yet" underneath. `lib/scope.js` keeps them apart and is tested on its own.
 */
const naming = computed(() => scopeNaming(meta.value?.companies, auth.companies));

/** True where the scope is empty, which is a question nobody asked rather than an answer. */
const noCompanySelected = computed(() => payload.value !== null && naming.value.kind === 'none');

const companyLabel = computed(() => {
    // Whom it covers is for the answer to say, and until then its line stays empty.
    if (payload.value === null) return null;

    const { kind, count, id } = naming.value;
    if (kind === 'none') return t('filters.noCompanySelected');
    if (kind === 'all') return t('filters.allCompanies');
    if (kind === 'one') {
        return auth.companies.find((company) => company.id === id)?.name ?? tn('filters.nCompanies', 1);
    }

    return tn('filters.nCompanies', count);
});

/*
 * What the engine found in these same figures. It is the one thing on a dashboard that asks for a decision, and it
 * stood a page away on `/insights`. The same address answers both, with the same words, the same method and the same
 * way to the records: this page shows the first few and leads to the rest.
 */
const seesInsights = computed(() => auth.pageOf('insights') !== null);
const found = useResource((signal) => insightsApi.list(filters.query, signal));
const foundRows = computed(() => found.data.value?.data ?? []);

const waiting = computed(() => foundRows.value.slice(0, 5).map((one, index) => ({
    key: `${one.kind}:${one.subject ?? index}`,
    kind: t(`insights.severity.${one.severity}`, {}, one.severity),
    title: one.title,
    note: index === 0 ? one.body : null,
    isLate: one.severity === 'urgent',
    to: one.where?.route ? { path: one.where.route, query: { ...filters.query, ...(one.where.query ?? {}) } } : null,
})));

/* The two amounts an insight compares, where it compares two of one currency: they are drawn beside each other. */
const pair = computed(() => {
    const figures = foundRows.value[0]?.figures ?? {};
    const amount = (text) => { const found = /^(-?[\d,]+(?:\.\d+)?) [A-Z]{3}$/.exec(String(text ?? '')); return found ? Number(found[1].replaceAll(',', '')) : null; };
    const [before, after] = [amount(figures.previous), amount(figures.current)];

    return before > 0 && after > 0 ? { before, after, top: Math.max(before, after) } : null;
});

/* Short figures stand in the drawings; the whole ones are in the table under them and in what a reader without eyes hears. */
const short = (value) => (value === null || value === undefined ? t('metric.unavailable') : formatDecimal(String(value), { compact: true, decimals: 0, locale: locale.value }));

/* The orders by the days or months the server put them in. The last of them may still be running. */
const course = computed(() => {
    const grain = payload.value?.trend?.granularity ?? 'day';
    const points = payload.value?.trend?.points ?? [];
    const every = Math.ceil(points.length / 12);

    return points.map((point, n) => ({
        key: point.bucket,
        name: formatBucket(point.bucket, grain, locale.value, { long: true }),
        short: n % every === 0 ? (grain === 'month' ? formatNumber(Number(point.bucket.slice(5, 7)), { locale: locale.value }) : formatNumber(Number(point.bucket.slice(8, 10)), { locale: locale.value })) : '',
        value: point.state === 'ok' ? point.value : null,
        isOpen: n === points.length - 1 && grain === 'month' && meta.value?.range?.preset?.startsWith('this_'),
    }));
});
const best = computed(() => course.value.reduce((found, one) => (one.value !== null && Number(one.value) > Number(found?.value ?? 0) ? one : found), null)?.key ?? null);

/*
 * The current of the money. What was invoiced comes in by country, the cost and the expenses leave it, and the net profit arrives. All of it is
 * the server's: the cost, the expenses and what has no kind yet stand beside the profit they were taken from. Where the invoices and the ledger
 * differ, the difference is hatched and named, and no figure is made up for it.
 */
const HUES = ['petrol', 'teal', 'sky', 'aqua', 'mute'];
const byCountry = useQuestion(() => ({ metrics: ['invoiced_total'], dimensions: ['country'], limit: 6 }));
const flow = computed(() => {
    const invoiced = headline.value.net_invoiced_sales?.current;
    const gross = headline.value.gross_profit?.current;
    const net = headline.value.net_profit?.current;
    if (![invoiced, gross, net].every((one) => one?.value) || Number(net.value) <= 0) return null;
    const total = Number(invoiced.value);
    const [cost, opex, open] = [gross.meta?.cost_of_sales, net.meta?.operating_expenses, net.meta?.unclassified_expenses];
    const sources = byCountry.rows.value.filter((row) => Number(row.metrics.invoiced_total?.value) > 0).map((row, n) => ({
        key: `from-${row.keys.country ?? 'none'}`, name: row.keys.country ? countryName(row.keys.country, locale.value) : t('current.noCountry'),
        value: row.metrics.invoiced_total.value, hue: HUES[Math.min(n, 4)], say: short(row.metrics.invoiced_total.value), isUnsure: !row.keys.country,
    }));
    const whole = sources.reduce((sum, { value }) => sum + Number(value), 0);
    const gap = total - Number(gross.meta?.revenue ?? total);
    if (Math.abs(whole - total) > 1 || gap < -1) return null;

    return {
        sources, total,
        branches: [
            ...(gap > 1 ? [{ key: 'gap', name: t('current.gap'), value: gap, hue: 'mute', say: t('current.gapSay'), isUnsure: true }] : []),
            { key: 'cost', name: t('current.cost'), value: cost, hue: 'gold', say: short(cost) },
            { key: 'opex', name: t('current.operating'), value: opex, hue: 'coral', say: short(opex) },
            ...(Number(open) > 0 ? [{ key: 'open', name: t('current.unclassified'), value: open, hue: 'ember', say: short(open), isUnsure: true }] : []),
        ],
        goal: { key: 'net', name: t('dashboard.net_profit'), value: net.value, say: short(net.value), share: formatPercent((Number(net.value) / total) * 100, { locale: locale.value, decimals: 1 }), nameIn: t('current.left') },
        gates: [{ key: 'in', name: t('current.invoiced'), say: short(invoiced.value) }],
        reading: t('finance.leftOfHundred', { share: formatNumber((Number(net.value) / total) * 100, { locale: locale.value, decimals: 1 }) }),
    };
});
const near = ref(null);

const sold = useQuestion(() => ({ metrics: ['revenue'], dimensions: ['category'], limit: 12 }));
const CATEGORY = ['teal', 'gold', 'sky', 'coral', 'petrol', 'sand'];
const categories = computed(() => {
    const rows = sold.rows.value.filter((row) => Number(row.metrics.revenue?.value) > 0);
    const each = rows.slice(0, 5).map((row, n) => ({ key: String(row.keys.category ?? n), name: row.labels.category?.split(' / ').pop() ?? t('current.noCategory'), value: row.metrics.revenue.value, hue: CATEGORY[n] }));
    const rest = rows.slice(5).reduce((sum, row) => sum + Number(row.metrics.revenue.value), 0);

    return rest > 0 ? [...each, { key: 'rest', name: t('current.others'), value: rest, hue: 'mute' }] : each;
});
const nearCategory = ref(null);
const shownCategory = computed(() => categories.value.find(({ key }) => key === nearCategory.value) ?? categories.value[0] ?? null);

const maySeeFinance = computed(() => auth.pageOf('finance') !== null);
const books = useResource((signal) => analytics.finance(filters.query, signal));
const AGES = [['current', 'ageingCurrent', 'aqua'], ['overdue_1_30', 'overdue_1_30', 'sand'], ['overdue_31_60', 'overdue_31_60', 'gold'], ['overdue_61_90', 'overdue_61_90', 'coral'], ['overdue_90_plus', 'overdue_90_plus', 'ember']];
const ages = computed(() => {
    const ageing = books.data.value?.data?.working_capital?.receivables_ageing;

    return ageing ? AGES.map(([key, word, hue]) => ({ key, name: t(`finance.${word}`), value: ageing[key]?.value ?? null, hue })) : [];
});

const ahead = useResource((signal) => cashFlow.statement({ companies: filters.query.companies, days: 30 }, signal));
const cash = computed(() => {
    const answer = ahead.data.value?.data;
    if (!answer?.buckets?.length || !isAvailable(answer.opening_cash)) return null;

    return {
        lowest: answer.minimum_cash, on: answer.minimum_on,
        points: [
            { key: 'now', name: t('current.opening'), value: answer.opening_cash.value },
            ...answer.buckets.map((one) => ({ key: one.bucket, name: formatDate(one.bucket.slice(0, 10), locale.value), value: isAvailable(one.closing) ? one.closing.value : null, isAhead: true })),
        ],
    };
});

const months = useQuestion(() => ({ metrics: ['invoiced_total', 'collections'], grain: meta.value?.range?.granularity ?? 'month', limit: 60 }));
const pairs = computed(() => months.course.value.map((row) => ({
    key: row.bucket, name: formatBucket(row.bucket, 'month', locale.value, { long: true }), short: formatNumber(Number(row.bucket.slice(5, 7)), { locale: locale.value }),
    value: row.metrics.invoiced_total?.value ?? null, under: row.metrics.collections?.value ?? null,
})));

const shelf = useQuestion(() => ({ metrics: ['inventory_value'], dimensions: ['expiry_window'], limit: 10 }));
const SHELF = [['within_30', 'ember'], ['within_90', 'gold'], ['within_180', 'sand'], ['later', 'teal'], ['not_tracked', 'mute']];
const windows = computed(() => SHELF.map(([key, hue]) => ({ key, hue, name: t(`current.expiry.${key}`), isUnsure: key === 'not_tracked', value: shelf.rows.value.find((row) => row.keys.expiry_window === key)?.metrics.inventory_value?.value ?? null })).filter(({ value }) => value !== null));

/* Everybody who bought, one dot each, those who came for the first time in the accent. */
const dots = computed(() => {
    const [fresh, back] = [payload.value?.customers?.new?.value, payload.value?.customers?.returning?.value];
    if (fresh === null || fresh === undefined || back === null || back === undefined || fresh + back > 240) return [];

    return [...Array(fresh).fill('new'), ...Array(back).fill('back')];
});

/**
 * The headline figures as one list: name, figure, how it moved. Eight tiles of equal weight said that none of them
 * mattered more than another; a list says the same figures and takes a third of the room.
 */
const HEADLINE = [
    { key: 'order_count', kind: 'count', to: '/orders' },
    { key: 'average_order_value', kind: 'money' },
    { key: 'net_invoiced_sales', kind: 'money', to: '/invoices' },
    { key: 'gross_profit', kind: 'money' },
    { key: 'net_profit', kind: 'money' },
    { key: 'collections', kind: 'money' },
    { key: 'active_customers', kind: 'count', to: '/customers' },
];

const figures = computed(() => [
    ...HEADLINE.map((one) => ({ ...one, label: t(`dashboard.${one.key}`), change: headline.value[one.key] ?? null, metric: headline.value[one.key]?.current ?? null })),
    { key: 'gross_margin_percent', kind: 'percent', label: t('dashboard.gross_margin_percent'), change: null, metric: payload.value?.margin?.gross_margin_percent ?? null },
]);

const POSITION = [
    { key: 'receivables', metric: 'receivables', to: '/invoices' },
    { key: 'payables', metric: 'payables' },
    { key: 'cash', metric: 'cash_position' },
    { key: 'stock_value', metric: 'stock_value', to: '/stock' },
];

const OWN = { stock_value: 'teal', receivables: 'sky', payables: 'coral', cash: 'lime' };
const standing = computed(() => {
    const top = Math.max(1, ...POSITION.map(({ key }) => Number(position.value[key]?.value ?? 0)));

    return POSITION.map((one) => ({ ...one, hue: OWN[one.key], label: t(`dashboard.${one.key}`), value: position.value[one.key] ?? null, share: Math.max(0, Number(position.value[one.key]?.value ?? 0)) / top }));
});

/*
 * What was reached against what was planned, drawn so that the plan has a mark of its own: a target reached four
 * times over used to be a full bar and no more, which says the same as one reached exactly.
 */
const targets = computed(() => {
    const each = payload.value?.target?.by_metric?.length ? payload.value.target.by_metric : [payload.value?.target];

    return each
        .filter((one) => one && (one.metric_key || isAvailable(one.target)))
        .map((one) => ({
            key: one.metric_key ?? 'target',
            name: (locale.value === 'ar' ? one.metric_label_ar : one.metric_label) || t('targets.target'),
            value: one.achieved?.value ?? null,
            plan: one.target?.value ?? null,
            percent: one.percent ?? null,
            note: one.period?.days_total
                ? tn('targets.daysElapsed', one.period.days_total, { elapsed: formatNumber(one.period.days_elapsed, { locale: locale.value, decimals: 0 }), total: formatNumber(one.period.days_total, { locale: locale.value, decimals: 0 }) })
                : null,
        }));
});

const maySetTargets = computed(() => auth.can('targets.manage') && auth.pageOf('targets') !== null);

const customers = computed(() => ['new', 'returning', 'total'].map((key) => ({
    key,
    label: t(`dashboard.${key === 'new' ? 'newCustomers' : key === 'returning' ? 'returningCustomers' : 'totalCustomers'}`),
    metric: payload.value?.customers?.[key] ?? null,
})));

const loadAll = () => {
    load();
    if (seesInsights.value) found.load();
    if (maySeeFinance.value) { books.load(); ahead.load(); }
};
onMounted(loadAll);
watch(() => filters.query, loadAll, { deep: true });
</script>

<template>
    <PageBody>
        <PageHeader :title="t('nav.dashboard')" show-range @open-filters="filterOpen = true">
            <template #actions>
                <FreshnessLine :freshness="freshness" />
            </template>
        </PageHeader>

        <StateBlock v-if="blocked" :state="state" @retry="load" />
        <StateBlock v-else-if="state === 'loading' && !payload" state="loading" :rows="6" />

        <!--
            An empty scope is not an empty result. Every metric in this payload is unavailable for the reason
            `no_company_in_scope`, and a generic empty state said "No results" about a question that was never put,
            which reads as a measured nought across every company.
        -->
        <StateBlock
            v-else-if="noCompanySelected"
            state="empty"
            :title="t('filters.noCompanySelected')"
            :body="t('dashboard.noCompanySelectedBody')"
            :retryable="false"
        />

        <template v-else>
            <FreshnessBanners :freshness="freshness" :demo-mode="auth.demoMode" />

            <TileGrid class="first">
                <Tile class="great" rank="lead" :title="t('current.flow')" :period="[period, companyLabel].filter(Boolean).join(locale === 'ar' ? '، ' : ', ')" :wide="9">
                    <template #acts><AskButton kind="dashboard" :label="t('nav.dashboard')" /></template>
                    <div class="great__top">
                        <p class="great__figure"><FigureText :metric="headline.net_profit?.current" reason /></p>
                        <div class="great__beside">
                            <b>{{ t('dashboard.net_profit') }}</b>
                            <ChangeBadge v-if="headline.net_profit" :percent="headline.net_profit.percent" :points="headline.net_profit.points" :direction="headline.net_profit.direction" :favourable="headline.net_profit.favourable" show-label />
                        </div>
                        <p class="great__reading"><span v-if="payload?.margin?.gross_margin_percent" class="great__margin"><small>{{ t('dashboard.gross_margin_percent') }}</small><FigureText :metric="payload.margin.gross_margin_percent" kind="percent" /></span></p>
                    </div>
                    <River v-if="flow" v-model:near="near" :label="t('current.flowLabel')" :sources="flow.sources" :branches="flow.branches" :goal="flow.goal" :gates="flow.gates" :total="flow.total" :height="262" />
                </Tile>
                <NeedsYou
                    v-if="seesInsights" class="great__beside-it"
                    :title="t('insights.title')"
                    :items="waiting.slice(0, 3)"
                    :nothing="t('insights.quietTitle')"
                    :more="{ label: t('insights.title'), to: '/insights' }"
                >
                    <template v-if="pair" #first>
                        <div class="grew" aria-hidden="true">
                            <span><i :style="{ blockSize: `${(pair.before / pair.top) * 100}%` }" /><em>{{ t('current.was') }}</em><b class="num">{{ short(pair.before) }}</b></span>
                            <span class="grew__now"><i :style="{ blockSize: `${(pair.after / pair.top) * 100}%` }" /><em>{{ t('current.now') }}</em><b class="num">{{ short(pair.after) }}</b></span>
                        </div>
                    </template>
                </NeedsYou>
            </TileGrid>

            <TileGrid>
                <Tile :title="t('dashboard.heroLabel')" :wide="3" hue="teal" to="/orders">
                    <p class="say"><strong><FigureText :metric="hero?.current" :show-currency="false" reason /></strong><ChangeBadge v-if="hero" :percent="hero.percent" :points="hero.points" :direction="hero.direction" :favourable="hero.favourable" /></p>
                    <Pillars v-if="course.length" :label="t('dashboard.trend')" :items="course" :lit="best" hue="teal" :say="short" :height="74" :gap="course.length > 14 ? 2 : 4" />
                </Tile>

                <!-- What was reached against what was planned: a lap is the plan, and four times the plan goes round four times. -->
                <Tile :title="t('targets.title')" :wide="3" hue="lime" :to="maySetTargets ? '/targets' : null">
                    <div v-if="targets.length" class="goal">
                        <Laps :label="`${targets[0].name}: ${targets[0].percent?.value ?? ''}%`" :share="targets[0].percent?.value ? Number(targets[0].percent.value) / 100 : null" :size="136" :thick="10" />
                        <div class="goal__say">
                            <strong class="num">{{ isAvailable(targets[0].percent) ? formatPercent(targets[0].percent.value, { locale, decimals: 0 }) : t('metric.unavailable') }}</strong>
                            <span>{{ t('current.ofGoal') }}</span>
                            <span class="num"><b>{{ short(targets[0].value) }}</b> / {{ short(targets[0].plan) }}</span>
                            <span>{{ targets[0].note }}</span>
                        </div>
                    </div>
                    <StateBlock v-else state="empty" depth="line" :body="t('targets.empty')" :retryable="false">
                        <OpenableLink v-if="maySetTargets" to="/targets">{{ t('targets.setTarget') }}</OpenableLink>
                    </StateBlock>
                </Tile>

                <Tile v-if="categories.length" :title="t('current.categories')" :wide="3" hue="gold">
                    <div class="ringed">
                        <Ring v-model:near="nearCategory" :label="t('current.categories')" :parts="categories" :size="136" :thick="26"><b v-if="shownCategory" class="num ringed__mid">{{ short(nearCategory === null ? sold.totals.value.revenue?.value : shownCategory.value) }}</b></Ring>
                        <ul class="keys"><li v-for="one in categories.slice(0, 6)" :key="one.key" :class="{ 'is-quiet': nearCategory !== null && nearCategory !== one.key }" @pointerenter="nearCategory = one.key" @pointerleave="nearCategory = null"><i :style="{ '--a': `var(--${one.hue}-a)`, '--b': `var(--${one.hue}-b)` }" /><span dir="auto">{{ one.name }}</span></li></ul>
                    </div>
                </Tile>

                <Tile v-if="ages.length" :title="t('dashboard.receivables')" :wide="3" hue="coral" to="/finance">
                    <p class="say"><strong><FigureText :metric="position.receivables" :show-currency="false" reason /></strong></p>
                    <Strata class="ages" :label="t('finance.ageing')" :parts="ages" :say="short" :height="38" :columns="3" stacked />
                </Tile>
            </TileGrid>

            <TileGrid>
                <Tile v-if="cash" :title="t('current.cashAhead')" :wide="4" hue="aqua">
                    <p class="say"><strong><FigureText :metric="position.cash" :show-currency="false" reason /></strong><span class="say__low">{{ t('current.lowest') }} <b class="num">{{ short(cash.lowest?.value) }}</b></span></p>
                    <WaterLine :label="t('current.cashAhead')" :points="cash.points" :say="short" :height="118" />
                </Tile>
                <Tile v-if="pairs.length > 1" :title="t('current.came')" :wide="3" hue="sky">
                    <Pillars :label="t('current.came')" :items="pairs" hue="sky" under-hue="gold" :say="short" :height="106" :lit="pairs[pairs.length - 1].key" :gap="4" />
                </Tile>
                <Tile :title="t('current.bought')" :wide="2" hue="teal" to="/customers">
                    <p class="say"><strong class="say__big"><FigureText :metric="payload?.customers?.total" kind="count" reason /></strong></p>
                    <div v-if="dots.length" class="dots" aria-hidden="true"><i v-for="(dot, n) in dots" :key="n" :class="`dot--${dot}`" :style="{ '--n': n }" /></div>
                    <p class="split"><span v-for="one in customers.slice(0, 2)" :key="one.key" :class="`split--${one.key}`">{{ one.label }} <b><FigureText :metric="one.metric" kind="count" /></b></span></p>
                </Tile>
                <Tile v-if="windows.length" :title="t('current.shelf')" :wide="3" hue="sand" to="/stock">
                    <p class="say"><strong><FigureText :metric="position.stock_value" :show-currency="false" reason /></strong></p>
                    <Strata :label="t('current.shelf')" :parts="windows" :say="short" :height="38" :columns="3" stacked />
                </Tile>
            </TileGrid>

            <TileGrid>
                <Tile :title="t('dashboard.headline')" :period="period" :wide="8">
                    <dl class="figures">
                        <div v-for="one in figures" :key="one.key">
                            <dt><component :is="one.to && opens(one.to) ? 'router-link' : 'span'" :to="one.to && opens(one.to) ? opens(one.to) : undefined">{{ one.label }}</component></dt>
                            <dd><FigureText :metric="one.metric" :kind="one.kind" reason /></dd>
                            <dd class="figures__move"><ChangeBadge v-if="one.change" :percent="one.change.percent" :points="one.change.points" :direction="one.change.direction" :favourable="one.change.favourable" /></dd>
                        </div>
                    </dl>
                    <template #foot>
                        <MetricNotes source="kpis" :metrics="['confirmed_orders', ...HEADLINE.map((one) => one.key), 'gross_margin_percent', ...POSITION.map((one) => one.metric), 'new_vs_returning']" />
                        <span v-if="hero?.previous" class="figures__before">{{ t('dashboard.heroLabel') }}, {{ t('metric.previous') }}: <FigureText :metric="hero.previous" /></span>
                    </template>
                </Tile>
                <Tile :title="t('current.standing')" :wide="4">
                    <dl class="bars">
                        <div v-for="one in standing" :key="one.key">
                            <dt><component :is="one.to && opens(one.to) ? 'router-link' : 'span'" :to="one.to && opens(one.to) ? opens(one.to) : undefined">{{ one.label }}</component></dt>
                            <dd><FigureText :metric="one.value" :show-currency="false" reason /></dd>
                            <i aria-hidden="true"><i :style="{ inlineSize: `${one.share * 100}%`, '--a': `var(--${one.hue}-a)`, '--b': `var(--${one.hue}-b)` }" /></i>
                        </div>
                    </dl>
                </Tile>
            </TileGrid>

            <p v-if="meta" class="t-body-sm page__footnote">
                <StatusChip tone="neutral" :label="meta.reporting_currency" />
                <StatusChip
                    tone="neutral"
                    :label="meta.tax_basis === 'including_tax' ? t('filters.includingTax') : t('filters.excludingTax')"
                />
                <router-link to="/definitions" class="page__link">{{ t('metric.howCalculated') }}</router-link>
            </p>
        </template>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
.great :deep(.tile__head) { margin-block-end: 0; }
.great :deep(.tile__body) { display: flex; flex-direction: column; }
.great__top { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 4px 18px; margin-block-end: 6px; }
.great__figure { margin: 0; font-size: 54px; line-height: 1.05; font-weight: 700; letter-spacing: -0.035em; }
.great__figure :deep(.fig__code) { font-size: 17px; letter-spacing: 0; }
.great__figure :deep(.fig__after) { font-size: 0.55em; }
.great__beside { display: grid; padding-block-end: 5px; font-size: var(--type-1); line-height: 1.35; }
.great__beside b { font-size: 15px; font-weight: 600; }
.great__reading { display: grid; white-space: nowrap; margin: 0; margin-inline-start: auto; padding-block-end: 5px; text-align: end; font-size: 15px; font-weight: 600; line-height: 1.35; color: var(--accent-ink); }
.great__margin { display: grid; font-size: 20px; line-height: 1.2; }
.great__margin small, .great__reading bdi { font-size: var(--type-0); font-weight: 400; color: var(--text-3); }

.grew { flex: 1 1 auto; display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-block-start: 8px; }
.grew span { display: grid; grid-template-rows: minmax(48px, 1fr) auto auto; align-items: end; line-height: 1.25; font-size: var(--type-0); }
.grew i { display: block; border-radius: 12px 12px 4px 4px; background: repeating-linear-gradient(135deg, rgb(38 10 2 / 0.42) 0 1.5px, transparent 1.5px 7px), rgb(38 10 2 / 0.08); }
.grew .grew__now i { background: linear-gradient(180deg, #4a1508, #260a02); box-shadow: inset 0 3px 0 -1px rgb(255 255 255 / 0.35); }
.grew em { margin-block-start: 5px; font-style: normal; }
.grew b { font-size: 19px; font-weight: 700; }

.say { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 8px; margin: -6px 0 4px; font-size: var(--type-0); }
.say strong { font-size: 23px; line-height: 1.3; font-weight: 680; letter-spacing: -0.025em; }
.say strong :deep(.fig__after) { font-size: 0.66em; }
.say .say__big { font-size: 44px; line-height: 1.05; }
.say__low { margin-inline-start: auto; color: var(--text-3); }
.say__low b { color: var(--out); }

.goal, .ringed { display: flex; align-items: center; gap: 16px; }
.goal__say { display: grid; min-width: 0; font-size: var(--type-0); line-height: 1.5; color: var(--text-2); }
.goal__say strong { font-size: 32px; line-height: 1.1; font-weight: 750; letter-spacing: -0.03em; color: var(--text); }
.goal__say b { color: var(--text); }
.ringed__mid { font-size: 18px; }
.keys { display: grid; gap: 3px; min-width: 0; margin: 0; padding: 0; list-style: none; font-size: var(--type-0); color: var(--text-2); }
.keys li { display: flex; align-items: center; gap: 7px; min-width: 0; }
.keys i { flex: none; inline-size: 10px; block-size: 10px; border-radius: 3.5px; background: linear-gradient(180deg, var(--a), var(--b)); }
.keys span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.is-quiet { opacity: 0.35; }

.dots { display: flex; flex-wrap: wrap; gap: 3px; }
.dots i { inline-size: 10px; block-size: 10px; border-radius: 99px; background: linear-gradient(160deg, var(--teal-a), var(--teal-b)); }
.dots .dot--new { background: linear-gradient(160deg, var(--lime-a), var(--lime-b)); }
.split { display: flex; gap: 12px; margin: 7px 0 0; font-size: var(--type-0); color: var(--text-2); }
.split > span::before { content: ''; display: inline-block; inline-size: 9px; block-size: 9px; margin-inline-end: 5px; border-radius: 99px; background: var(--teal-b); }
.split .split--new::before { background: var(--lime-b); }
.split b { color: var(--text); }

.figures { display: grid; grid-template-columns: repeat(auto-fit, minmax(165px, 1fr)); gap: 18px 20px; margin: 0; }
.figures > div { min-width: 0; }
.figures dt { font-size: var(--type-0); color: var(--text-2); }
.figures dd { margin: 0; font-size: 20px; font-weight: 650; letter-spacing: -0.02em; }
.figures .figures__move { font-size: var(--type-0); font-weight: 400; letter-spacing: 0; }
.figures__before { margin-inline-start: 16px; font-size: var(--type-0); color: var(--text-3); }
.bars { display: grid; gap: 10px; margin: 0; block-size: 100%; }
.bars > div { display: grid; grid-template-columns: 1fr auto; grid-template-rows: auto 1fr; gap: 4px 12px; font-size: var(--type-1); }
.bars dt { color: var(--text-2); }
.bars dd { margin: 0; font-weight: 650; }
.bars i { grid-column: 1 / -1; align-self: stretch; min-block-size: 20px; border-radius: 10px; background: color-mix(in srgb, var(--text) 7%, transparent); }
.bars i i { display: block; min-block-size: 0; block-size: 100%; background: linear-gradient(180deg, var(--a), var(--b)); box-shadow: inset 0 2px 0 -0.5px var(--shine); }
:is(.bars, .figures) dt a { color: inherit; text-underline-offset: 3px; }
@media (prefers-reduced-motion: no-preference) {
    .dots i { animation: mark-appear 0.3s calc(var(--n) * 12ms + 200ms) both; }
    .bars i i { animation: mark-run 0.7s var(--spring) both; transform-origin: 100% 50%; }
    .grew i { animation: mark-rise 0.6s var(--spring) 0.2s both; transform-origin: bottom; }
}
.page__footnote {
    display: flex;
    align-items: center;
    gap: var(--space-2);
    flex-wrap: wrap;
    margin: 0;
    color: var(--text-2);
}
.page__link { color: var(--text); font-weight: 500; text-decoration-line: underline; }
</style>
