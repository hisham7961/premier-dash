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
import { computed, watch, ref } from 'vue';
import { useRouter } from 'vue-router';
import DateFilterSheet from '../components/DateFilterSheet.vue';
import PageBody from '../components/PageBody.vue';
import PageHeader from '../components/PageHeader.vue';
import FreshnessLine from '../components/FreshnessLine.vue';
import FreshnessBanners from '../components/FreshnessBanners.vue';
import PageComing from '../components/layout/PageComing.vue';
import Gripping from '../components/layout/Gripping.vue';
import Later from '../components/layout/Later.vue';
import Piece from '../components/layout/Piece.vue';
import Tile from '../components/layout/Tile.vue';
import TileGrid from '../components/layout/TileGrid.vue';
import FigureText from '../components/ui/FigureText.vue';
import Untold from '../components/ui/Untold.vue';
import ChangeBadge from '../components/ChangeBadge.vue';
import AskButton from '../components/AskButton.vue';
import MetricNotes from '../components/MetricNotes.vue';
import OpenableLink from '../components/legal/OpenableLink.vue';
import Posts from '../components/marks/Posts.vue';
import ChartFrame from '../components/charts/ChartFrame.vue';
import Blocks from '../components/marks/Blocks.vue';
import DotField from '../components/marks/DotField.vue';
import Hills from '../components/marks/Hills.vue';
import River from '../components/current/River.vue';
import { useRiver } from '../composables/useRiver.js';
import Hundred from '../components/marks/Hundred.vue';
import Legend from '../components/marks/Legend.vue';
import Pair from '../components/marks/Pair.vue';
import Ring from '../components/marks/Ring.vue';
import Tiny from '../components/marks/Tiny.vue';
import Twin from '../components/marks/Twin.vue';
import Units from '../components/marks/Units.vue';
import UiIcon from '../components/UiIcon.vue';
import { fillOf } from '../components/charts/looks.js';
import StateBlock from '../components/StateBlock.vue';
import UiButton from '../components/UiButton.vue';
import StatusChip from '../components/StatusChip.vue';
import { analytics, insights as insightsApi } from '../api/endpoints.js';
import { nameOf, shortOf, usePanel } from '../composables/usePanel.js';
import { useResource } from '../composables/useResource.js';
import { useOpenable } from '../composables/useOpenable.js';
import { useNarrow } from '../composables/useNarrow.js';
import { groupName } from '../lib/analysis.js';
import { scopeNaming } from '../lib/scope.js';
import { useFilterStore } from '../stores/filters.js';
import { useAuthStore } from '../stores/auth.js';
import { useI18n } from '../i18n/index.js';
import { drawnOf, lengthOf } from '../lib/findings.js';
import { isolateFigures } from '../components/figureText.js';
import { formatDate, formatNumber } from '../lib/format.js';
import { formatPercent } from '../lib/money.js';
import { formatDecimal } from '../lib/money.js';
import { isAvailable, unavailableText } from '../lib/metric.js';
import { basesOf, untoldOf } from '../lib/untold.js';

const filters = useFilterStore();
const auth = useAuthStore();
const router = useRouter();
const opens = useOpenable();
const { t, tn, locale } = useI18n();

const filterOpen = ref(false);
// The figure that leads is the first question of the page: nothing it waits for is asked before it.
const { data, state, load, blocked } = useResource((signal) => analytics.dashboard(filters.query, signal), { immediate: true });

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
const found = useResource((signal) => insightsApi.list(filters.query, signal), { immediate: seesInsights.value });
const foundRows = computed(() => found.data.value?.data ?? []);

/** Two figures the engine set against each other, where it did: what was and what is, what was spent and what was planned. */
const dayOf = (at) => (/^\d{4}-\d{2}-\d{2}$/.test(at ?? '') ? formatDate(at, locale.value) : null);
function sidesOf(figures) {
    const drawn = drawnOf(figures);
    if (!drawn?.now) return null;
    const part = (one, other, at) => ({ key: one.key, said: writtenShort(one), of: dayOf(at) ?? t(`insights.figure.${one.key}`, {}, one.key), wide: `${lengthOf(one.value, other.value)}%` });

    return [part(drawn.now, drawn.before, figures.as_at), part(drawn.before, drawn.now, figures.previously_as_at)];
}
/** An amount in short; a share and a number of days as the server wrote them. */
const writtenShort = ({ said, value }) => (/[A-Z]{3}$/.test(String(said).replace(/[\u2066-\u2069]/g, '')) ? formatDecimal(value, { decimals: 0, compact: true, locale: locale.value }) : String(said));
/** A sentence of the server in an Arabic page: its figures and its Latin names stay whole. */
const prose = (text) => (locale.value === 'ar' ? isolateFigures(text) : text);

/** Whose it is where the matter is of a company or a part of one: it stands with how grave it is, and the title is left to what was found. */
const inTwo = ({ title, figures }) => { const at = figures?.scope ? title.indexOf(': ') : -1; return at > 0 ? { whose: title.slice(0, at), what: title.slice(at + 2) } : { whose: null, what: title }; };
const waiting = computed(() => foundRows.value.slice(0, 5).map((one, index) => ({
    whose: index === 0 ? inTwo(one).whose : null,
    key: `${one.kind}:${one.subject ?? index}`,
    kind: t(`insights.severity.${one.severity}`, {}, one.severity),
    title: prose(index === 0 ? inTwo(one).what : one.title),
    note: index === 0 ? prose(one.body) : null,
    isLate: one.severity === 'urgent',
    icon: { urgent: 'grave', notable: 'watch' }[one.severity] ?? 'info',
    sides: sidesOf(one.figures),
    to: one.where?.route ? { path: one.where.route, query: { ...filters.query, ...(one.where.query ?? {}) } } : null,
})));
const foundIs = computed(() => (found.state.value === 'idle' ? 'loading' : found.state.value));
/** Whether every check could be made: one that could not says nothing about what it is for. */
const notMade = computed(() => Object.keys(found.data.value?.meta?.unavailable ?? {}).length);
const allChecked = computed(() => notMade.value === 0 && (found.data.value?.meta?.withheld ?? []).length === 0);
/** And whether any of them came to its end: where none did, nothing is said to be quiet. */
const noneMade = computed(() => !allChecked.value && (found.data.value?.meta?.ran ?? []).length - notMade.value <= 0);
/** What else waits. How grave they are is said once where all of them are the same. */
const others = computed(() => waiting.value.slice(1));
const allAlike = computed(() => (new Set(others.value.map(({ kind }) => kind)).size === 1 ? others.value[0].kind : null));

/*
 * The course of the figure that leads. `TrendChart` drew one thin line through daily sums, which joins days that have
 * nothing to do with each other; a day is a sum and a sum is a column.
 */
const course = computed(() => (payload.value?.trend?.points ?? []).map((point) => ({
    key: point.bucket,
    name: nameOf(point.bucket, payload.value.trend.granularity, locale.value),
    short: shortOf(point.bucket, payload.value.trend.granularity, locale.value),
    value: point.state === 'ok' ? point.value : null,
})));

/*
 * The same days as a table, for whoever cannot see the columns: every day with its exact sum, and a day that was not
 * measured in the words for a figure nobody has.
 */
const courseMoney = computed(() => ({ currency: payload.value?.trend?.total?.currency ?? money.value.currency, decimals: payload.value?.trend?.total?.decimals ?? money.value.decimals }));
const courseTable = computed(() => ({
    head: [t('chart.table.period'), t('chart.table.value')],
    rows: course.value.map((one) => ({ key: one.key, cells: [one.name, one.value === null ? t('metric.unavailable') : [formatDecimal(one.value, { decimals: courseMoney.value.decimals, locale: locale.value }), courseMoney.value.currency].filter(Boolean).join(' ')] })),
}));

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

const standing = computed(() => POSITION.map((one) => ({ ...one, label: t(`dashboard.${one.key}`), value: position.value[one.key] ?? null })));

/*
 * What was reached against what was planned, drawn so that the plan has a mark of its own: a target reached four
 * times over used to be a full bar and no more, which says the same as one reached exactly.
 */
const paceOf = (pace) => (isAvailable(pace) ? `${formatPercent(String(pace.value).replace('-', ''), { locale: locale.value, decimals: 1 })} ${t(Number(pace.value) < 0 ? 'targets.paceBehind' : 'targets.paceAhead')}` : null);
const targets = computed(() => {
    const each = payload.value?.target?.by_metric?.length ? payload.value.target.by_metric : [payload.value?.target];

    return each
        .filter((one) => one && (one.metric_key || isAvailable(one.target)))
        .map((one) => ({
            key: one.metric_key ?? 'target',
            name: (locale.value === 'ar' ? one.metric_label_ar : one.metric_label) || t('targets.target'),
            achieved: one.achieved, target: one.target, pace: paceOf(one.pace), others: (one.without_target ?? []).map(({ name }) => name), why: isAvailable(one.percent) ? null : unavailableText(one.percent, t, locale.value) || t('targets.achievementUnknown'), percent: isAvailable(one.percent) ? one.percent.value : null,
            note: one.period?.days_total
                ? tn('targets.daysElapsed', one.period.days_total, { elapsed: formatNumber(one.period.days_elapsed, { locale: locale.value, decimals: 0 }), total: formatNumber(one.period.days_total, { locale: locale.value, decimals: 0 }) })
                : null,
        }));
});

const withoutOne = (one) => t('targets.withoutTarget', { names: one.others.join(locale.value === 'ar' ? '، ' : ', ') });

const maySetTargets = computed(() => auth.can('targets.manage') && auth.pageOf('targets') !== null);

const customers = computed(() => ['new', 'returning', 'total'].map((key) => ({
    key,
    label: t(`dashboard.${key === 'new' ? 'newCustomers' : key === 'returning' ? 'returningCustomers' : 'totalCustomers'}`),
    metric: payload.value?.customers?.[key] ?? null,
})));

/* What else these same days hold, each from the panel of the statistics that has it. */
const trend = usePanel('company_trend');
const taken = usePanel('collection_trend', { byDay: true });
/* What stands under the first screen is asked for right behind it: the server begins with what the page leads with. */
const after = computed(() => state.value !== 'idle');
const active = usePanel('customer_activity', { after });
const lines = usePanel('category_ranking', { after });
const lands = usePanel('revenue_by_country', { after });
const people = usePanel('sales_by_salesperson', { after });
const houses = usePanel('company_comparison', { after });

const HUES = ['violet', 'azure', 'orchid', 'aqua', 'amber', 'coral'];
/** The first few of a ranking with their share of the whole, and the rest as one quiet part. */
function partsOf(panel, dimension, first) {
    const all = Number(panel.known(panel.totals.value.revenue) ?? 0);
    const rows = panel.rows.value.map((row) => ({ key: String(row.keys?.[dimension] ?? 'none'), name: groupName(row, dimension, locale.value), value: panel.known(row.metrics.revenue) })).filter(({ value }) => value !== null && Number(value) > 0);
    const named = rows.filter(({ name }) => name).slice(0, first).map((one, i) => ({ ...one, hue: HUES[i] }));
    const rest = rows.filter((one) => !named.some(({ key }) => key === one.key));
    const left = rest.reduce((sum, { value }) => sum + Number(value), 0);

    return [...named, ...(left > 0 ? [{ key: 'rest', name: rest.length === 1 ? rest[0].name ?? t('look.noName') : t('look.others'), value: String(left), hue: null, open: false, isRest: true }] : [])]
        .map((one) => ({ ...one, share: all > 0 ? (Number(one.value) / all) * 100 : null }));
}
const byLine = computed(() => partsOf(lines, 'category', 5));
const byLand = computed(() => partsOf(lands, 'country', 5));
const byPerson = computed(() => partsOf(people, 'salesperson', 5));
const nearLine = ref(null);
/*
 * What differs between the companies: what each sold and what of it was left, on one scale. It is asked of the panel that
 * compares them, so each stands in the reporting currency as the server converted it; with one company in view there is
 * nothing to compare and the piece is not there.
 */
const byHouse = computed(() => (houses.rows.value.length > 1 ? houses.rows.value.map((row) => ({
    key: String(row.keys?.company), name: row.labels?.company ?? t('look.noName'),
    first: houses.known(row.metrics.revenue), second: houses.known(row.metrics.gross_profit),
    share: isAvailable(row.metrics.margin_percent) ? formatPercent(row.metrics.margin_percent.value, { locale: locale.value, decimals: 1 }) : null,
})) : []));
/** The two figures by the names the panel itself gives them, so that the basis is the server's word. */
const houseNames = computed(() => ['revenue', 'gross_profit'].map((id) => { const one = (houses.answer.value?.meta?.definitions ?? []).find((each) => each.id === id); return (locale.value === 'ar' ? one?.label_ar : one?.label) ?? t(`dashboard.ordered.${id}`); }));
const housesEstimated = computed(() => houses.rows.value.some((row) => row.metrics.gross_profit?.state === 'estimated'));
/* In a small window what else waits follows the matter on the signal, and is not four screens further down. */
const narrow = useNarrow();

const orders = computed(() => trend.course('order_count').map(({ value }) => value));
const receipts = computed(() => taken.course('collections').map(({ value }) => value));
const buyers = computed(() => active.course('customer_count'));
const shown = (metric) => (isAvailable(metric) ? metric.value : null);
/* What the reader may not see, or nobody knows, is said once with its names, and no drawing has a place that is empty without a word. */
const words = computed(() => ({ t, locale: locale.value }));
const stands = computed(() => untoldOf(standing.value.map((one) => ({ name: one.label, metric: one.value })), { ...words.value, least: 1 }));
const bought = computed(() => untoldOf(customers.value.map((one) => ({ ...one, name: one.label })), words.value));
const headlines = computed(() => untoldOf(figures.value.map((one) => ({ ...one, name: one.label })), words.value));
/* What an estimate rests on stands in the piece the figure is in, once for all it holds for. */
const standsOn = computed(() => basesOf(standing.value.map((one) => ({ name: one.label, metric: one.value })), words.value));
const headlinesOn = computed(() => basesOf([{ name: t('dashboard.heroLabel'), metric: hero.value?.current }, ...figures.value.map((one) => ({ name: one.label, metric: one.metric }))], words.value));
/** Why there is no course where there is none, unless the figure over it has said so. */
const courseWhy = computed(() => {
    const total = payload.value?.trend?.total;
    if (course.value.length || total?.state !== 'unavailable') return null;
    const why = unavailableText(total, t, locale.value);

    return why === unavailableText(hero.value?.current, t, locale.value) ? null : why;
});
/** No target is set, or this reader may not see the one that is: the two are not the same news. */
const noTarget = computed(() => (payload.value?.target?.target?.reason === 'not_permitted' ? unavailableText(payload.value.target.target, t, locale.value) : t('targets.empty')));
const standsAs = computed(() => [
    { key: 'stock_value', hue: 'amber' }, { key: 'cash', hue: 'azure' }, { key: 'receivables', hue: 'violet' }, { key: 'payables', hue: 'coral', down: true },
].map((one) => ({ ...one, name: t(`dashboard.${one.key}`), value: shown(position.value[one.key]) })).filter(({ value }) => value !== null));
const FIGURE_HUES = { order_count: 'violet', average_order_value: 'violet', net_invoiced_sales: 'violet', gross_profit: 'violet', net_profit: 'violet', collections: 'azure', active_customers: 'orchid', gross_margin_percent: 'violet' };
/* The current of the money, from the countries it was invoiced in to what is left. */
const { flow, isComing: flowComes } = useRiver(() => ({ invoiced: headline.value.net_invoiced_sales?.current, gross: headline.value.gross_profit?.current, net: headline.value.net_profit?.current }), { after });
/** Its place is kept while the countries are asked for: what stands under it does not move when it is drawn. */
const hasFlow = computed(() => flow.value !== null || flowComes.value);
const nearFlow = ref(null);
const margin = computed(() => payload.value?.margin?.gross_margin_percent ?? null);

watch(() => filters.query, () => {
    load();
    if (seesInsights.value) found.load();
}, { deep: true });
</script>

<template>
    <PageBody>
        <PageHeader :title="t('nav.dashboard')" show-range @open-filters="filterOpen = true">
            <template #actions>
                <FreshnessLine :freshness="freshness" />
            </template>
        </PageHeader>

        <PageComing v-if="blocked || (state === 'loading' && !payload)" :state="state" :rows="[196, 206]" @retry="load" />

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

            <Gripping form="step" :rows="[196, 206]">
              <template #lead="{ grips }">
              <!-- What was sold in these days: each month or day a column, the one that runs now in lime. -->
              <Piece as="section" hue="ink" class="lead" :grips="seesInsights ? grips : {}" aria-labelledby="lead-name">
                <h2 id="lead-name" class="lead__name">{{ t('dashboard.heroLabel') }} <span v-if="period"><bdi>{{ period }}</bdi></span></h2>
                <p class="lead__figure big"><FigureText :metric="hero?.current" reason /></p>
                <div class="lead__under">
                  <span v-if="hero" class="moved"><ChangeBadge :percent="hero.percent" :points="hero.points" :direction="hero.direction" :favourable="hero.favourable" /></span>
                  <span v-if="hero?.previous" class="lead__before">{{ t('metric.previous') }}: <FigureText :metric="hero.previous" :show-currency="false" :reason="unavailableText(hero.previous, t, locale) !== unavailableText(hero.current, t, locale)" /></span>
                  <span v-if="companyLabel" class="lead__before"><bdi>{{ companyLabel }}</bdi></span>
                  <AskButton kind="dashboard" :label="t('nav.dashboard')" class="lead__ask" />
                </div>
                <ChartFrame v-if="course.length" class="lead__chart" quiet :label="t('dashboard.trend')" :table="courseTable" :height="240">
                  <Posts :items="course" hue="violet" :height="240" :label="t('dashboard.trend')" :currency="courseMoney.currency" :decimals="courseMoney.decimals" />
                </ChartFrame>
                <p v-else-if="courseWhy" class="lead__before">{{ t('dashboard.trend') }}: {{ courseWhy }}</p>
              </Piece>
              </template>

              <!-- What the engine found, the gravest first: it is the one thing here that asks for a decision. -->
              <template v-if="seesInsights" #beside="{ grips }">
              <Piece as="section" :hue="waiting.length ? 'lime' : null" class="needs" :grips="grips" :aria-label="waiting.length ? waiting[0].title : t('insights.title')">
                <template v-if="waiting.length">
                  <div class="needs__top">
                    <p class="needs__kind"><UiIcon :name="waiting[0].icon" :size="16" /><span>{{ waiting[0].kind }}</span><bdi v-if="waiting[0].whose" class="needs__whose">{{ waiting[0].whose }}</bdi><span v-if="foundRows.length > 1" class="needs__of">{{ formatNumber(foundRows.length, { locale, decimals: 0 }) }} {{ tn('insights.found', foundRows.length) }}</span></p>
                    <h2 class="needs__title" :class="{ 'is-long': waiting[0].title.length > 44 }" :title="waiting[0].title"><router-link v-if="opens(waiting[0].to)" :to="opens(waiting[0].to)">{{ waiting[0].title }}</router-link><template v-else>{{ waiting[0].title }}</template></h2>
                  </div>
                  <div class="needs__more">
                    <div v-if="waiting[0].sides" class="needs__sides">
                      <span v-for="(one, n) in waiting[0].sides" :key="one.key" class="needs__side" :class="{ 'needs__side--was': n === 1 }"><span><b class="num" dir="ltr">{{ one.said }}</b><small>{{ one.of }}</small></span><i :style="{ inlineSize: one.wide }" /></span>
                    </div>
                    <p v-else class="needs__note">{{ waiting[0].note }}</p>
                    <router-link v-if="opens('/insights')" :to="opens('/insights')" class="round" :aria-label="t('insights.title')"><UiIcon name="opens" class="mirror" :size="20" /></router-link>
                  </div>
                </template>
                <!-- That nothing waits is said when the checks have answered, and of those that did. -->
                <div v-else-if="foundIs !== 'ready'" class="needs__quiet needs__quiet--not">
                  <StateBlock class="needs__state" :state="foundIs" depth="line" :rows="2" :body="`${t('insights.title')}: ${t(`states.${foundIs}Title`, {}, '')}`">
                    <UiButton v-if="['error', 'offline'].includes(foundIs)" size="sm" @click="found.load()">{{ t('app.retry') }}</UiButton>
                  </StateBlock>
                </div>
                <p v-else class="needs__quiet"><UiIcon :name="allChecked ? 'done' : 'definitions'" :size="20" />{{ t(allChecked ? 'insights.quietTitle' : noneMade ? 'insights.notCheckedTitle' : 'insights.quietPartialTitle') }}</p>
              </Piece>
              </template>

              <!-- In a small window what else waits follows the matter on the signal at once. -->
              <Tile v-if="waiting.length > 1 && narrow" :title="t('insights.title')" :period="allAlike" to="/insights">
                <ul class="found">
                  <li v-for="one in others" :key="one.key"><component :is="opens(one.to) ? 'router-link' : 'span'" :to="opens(one.to) ?? undefined">
                    <i :class="one.isLate ? 'hue-coral' : 'hue-amber'"><UiIcon :name="one.icon" :size="16" /></i><span><span>{{ one.title }}</span><small v-if="!allAlike">{{ one.kind }}</small></span>
                  </component></li>
                </ul>
              </Tile>

              <!-- What was earned, and how much of a hundred stays: an estimate is hatched. -->
              <Tile :hue="isAvailable(headline.net_profit?.current) ? 'violet' : null" :title="t('dashboard.net_profit')" to="/finance">
                <p class="mid big"><FigureText :metric="headline.net_profit?.current" :show-currency="false" reason /></p>
                <ChangeBadge v-if="headline.net_profit" :percent="headline.net_profit.percent" :direction="headline.net_profit.direction" :favourable="headline.net_profit.favourable" show-label />
                <template v-if="isAvailable(margin)">
                  <Hundred class="push" :across="25" :value="margin.value" :open="margin.state === 'estimated'" :label="`${t('dashboard.gross_margin_percent')}: ${margin.value}%`" />
                  <p class="profit__under"><span>{{ t('dashboard.gross_margin_percent') }}</span><FigureText :metric="margin" kind="percent" /></p>
                </template>
              </Tile>

              <!-- Money that came in. -->
              <Tile class="at-taken" :hue="isAvailable(headline.collections?.current) ? 'azure' : null" :title="t('look.collected')">
                <p class="small big"><FigureText :metric="headline.collections?.current" :show-currency="false" reason /></p>
                <ChangeBadge v-if="headline.collections" :percent="headline.collections.percent" :direction="headline.collections.direction" :favourable="headline.collections.favourable" />
                <Tiny v-if="receipts.length > 1" class="push" :values="receipts" :height="62" />
              </Tile>

            </Gripping>

            <Later>
            <TileGrid>
              <!-- The current of the money: in by country, out by cost, and what arrives. -->
              <Tile v-if="hasFlow" rank="lead" :loading="flow ? false : 308" :wide="byHouse.length ? 8 : 12" :title="t('current.flow')" :period="[period, t('current.byInvoices')].filter(Boolean).join(locale === 'ar' ? '، ' : ', ')" to="/finance">
                <River v-model:near="nearFlow" v-bind="flow" :label="t('current.flowLabel')" :height="300" />
              </Tile>

              <!-- What differs between the companies: what each sold and what of it was left, on one scale. -->
              <Tile v-if="byHouse.length" :wide="hasFlow ? 4 : 12" :title="t('look.betweenCompanies')" :period="housesEstimated ? t('metric.estimate') : null" to="/statistics">
                <Twin inner="violet" :class="{ push: hasFlow }" :items="byHouse" :names="houseNames" :label="t('look.betweenCompanies')" :height="232" :lying="!hasFlow" :currency="houses.currency.value ?? money.currency" />
              </Tile>

              <!-- Where the money stands: ours stands up, what is owed hangs under the line. -->
              <Tile :tall="2" :title="t('dashboard.position')">
                <Blocks v-if="standsAs.length" :items="standsAs" :label="t('dashboard.position')" :height="350" :currency="money.currency" :decimals="money.decimals" />
                <Untold :class="{ gap: standsAs.length }" :groups="[...stands.untold, ...standsOn]" />
              </Tile>

              <!-- Who bought: one dot, one customer. -->
              <Tile :wide="5" :title="t('look.activeByMonth')" to="/customers">
                <dl v-if="bought.told.length" class="people">
                  <div v-for="one in bought.told" :key="one.key"><dd><FigureText :metric="one.metric" kind="count" reason /></dd><dt>{{ one.label }}</dt></div>
                </dl>
                <Untold :groups="bought.untold" />
                <DotField v-if="buyers.length > 1" class="push" :items="buyers" :label="t('look.activeByMonth')" :height="150" />
              </Tile>

              <!-- What was reached against what was planned: every capsule is the target once. -->
              <Tile :wide="3" :tall="2" :title="targets[0]?.name ?? t('targets.title')" :period="t('targets.title')" :to="maySetTargets ? '/targets' : null">
                <template v-if="targets[0]?.percent">
                  <div class="target"><p class="mid big"><FigureText :value="targets[0].percent" kind="percent" /></p><span class="quiet">{{ targets[0].note }}</span></div>
                  <dl class="target__facts">
                    <div><dt>{{ t('targets.achieved') }}</dt><dd><FigureText :metric="targets[0].achieved" /></dd></div>
                    <div><dt>{{ t('targets.target') }}</dt><dd><FigureText :metric="targets[0].target" /></dd></div>
                  </dl>
                  <p v-if="targets[0].pace" class="quiet target__pace">{{ targets[0].pace }}</p>
                  <Units class="target__units" hue="teal" :percent="targets[0].percent" :label="`${t('look.times')}: ${targets[0].percent}%`" />
                </template>
                <template v-else-if="targets[0]"><p class="mid big"><FigureText :metric="targets[0].target" /></p><p v-if="targets[0].note" class="quiet">{{ targets[0].note }}</p><p class="quiet">{{ targets[0].why }}</p></template>
                <StateBlock v-else state="empty" depth="line" :body="noTarget" :retryable="false"><OpenableLink v-if="maySetTargets" to="/targets">{{ t('targets.setTarget') }}</OpenableLink></StateBlock>
                <p v-if="targets[0]?.others.length" class="quiet target__pace">{{ withoutOne(targets[0]) }}</p>
                <!-- A target for sales and one for profit are two answers: each says what was reached of what, and how it runs, or why nobody can say. -->
                <ul v-if="targets.length > 1" class="target__others">
                  <li v-for="one in targets.slice(1)" :key="one.key">
                    <p><span>{{ one.name }}</span><FigureText v-if="one.percent" :value="one.percent" kind="percent" /></p>
                    <dl class="target__facts">
                      <div v-if="one.percent"><dt>{{ t('targets.achieved') }}</dt><dd><FigureText :metric="one.achieved" /></dd></div>
                      <div><dt>{{ t('targets.target') }}</dt><dd><FigureText :metric="one.target" /></dd></div>
                    </dl>
                    <p v-if="one.pace ?? one.why" class="quiet">{{ one.pace ?? one.why }}</p>
                    <p v-if="one.others.length" class="quiet">{{ withoutOne(one) }}</p>
                  </li>
                </ul>
              </Tile>

              <Tile :wide="5" :title="t('dashboard.order_count')" to="/orders">
                <div class="target"><p class="mid big"><FigureText :metric="headline.order_count?.current" kind="count" reason /></p><ChangeBadge v-if="headline.order_count" :percent="headline.order_count.percent" :direction="headline.order_count.direction" :favourable="headline.order_count.favourable" /></div>
                <Tiny v-if="orders.length > 1" class="push" :values="orders" :height="50" />
              </Tile>
            </TileGrid>

            <TileGrid>
              <Tile v-if="byLine.length" :title="t('look.byLine')" :period="t('current.byOrders')" :wide="byLand.length || waiting.length > 1 ? 5 : 12">
                <div class="parts">
                  <Ring v-model:near="nearLine" :parts="byLine" :label="t('look.byLine')" :size="232"><b>{{ lines.answer.value?.total_groups }}</b><span>{{ t('look.lines') }}</span></Ring>
                  <Legend v-model:near="nearLine" class="parts__names" :items="byLine" :currency="money.currency" />
                </div>
              </Tile>
              <Tile v-if="byLand.length" :title="t('look.byCountry')" :period="t('current.byOrders')" :wide="4">
                <Hills :items="byLand" :label="t('look.byCountry')" :height="168" :currency="money.currency" :decimals="money.decimals" />
                <Legend class="gap" :items="byLand" />
              </Tile>
              <Tile v-if="waiting.length > 1 && !narrow" :title="t('insights.title')" :period="allAlike" :wide="byLine.length && byLand.length ? 3 : byLine.length ? 7 : byLand.length ? 8 : 12" to="/insights">
                <ul class="found">
                  <li v-for="one in others" :key="one.key"><component :is="opens(one.to) ? 'router-link' : 'span'" :to="opens(one.to) ?? undefined">
                    <i :class="one.isLate ? 'hue-coral' : 'hue-amber'"><UiIcon :name="one.icon" :size="16" /></i><span><span>{{ one.title }}</span><small v-if="!allAlike">{{ one.kind }}</small></span>
                  </component></li>
                </ul>
              </Tile>

              <Tile :title="t('dashboard.headline')" :period="period" :wide="byPerson.length ? 8 : 12">
                <dl class="of-office">
                  <div v-for="one in headlines.told" :key="one.key" :class="`hue-${FIGURE_HUES[one.key]}`">
                    <dt><component :is="one.to && opens(one.to) ? 'router-link' : 'span'" :to="one.to && opens(one.to) ? opens(one.to) : undefined">{{ one.label }}</component></dt>
                    <dd class="big"><FigureText :metric="one.metric" :kind="one.kind" :show-currency="false" reason /></dd>
                    <dd v-if="one.change || isAvailable(one.metric)" class="figures__beside">
                      <Pair v-if="one.change" :now="shown(one.change.current)" :before="shown(one.change.previous)" :hue="FIGURE_HUES[one.key]" :open="one.change.current?.state === 'estimated'" />
                      <span v-else-if="isAvailable(one.metric)" class="share"><svg width="100%" height="10" aria-hidden="true"><rect width="100%" height="10" rx="5" class="share__all" /><rect :width="`${Math.min(100, one.metric.value)}%`" height="10" rx="5" :fill="fillOf('hatch', 'violet')" /></svg></span>
                      <ChangeBadge v-if="one.change" :percent="one.change.percent" :points="one.change.points" :direction="one.change.direction" :favourable="one.change.favourable" />
                    </dd>
                  </div>
                </dl>
                <Untold class="gap" :groups="[...headlines.untold, ...headlinesOn]" />
              </Tile>
              <Tile v-if="byPerson.length" class="single" :title="t('look.byPerson')" :period="t('current.byOrders')" :wide="4">
                <ol class="ranks">
                  <li v-for="(one, i) in byPerson.filter(({ isRest }) => !isRest)" :key="one.key">
                    <span class="ranks__no">{{ i + 1 }}</span><span class="ranks__name" dir="auto">{{ one.name }}</span><b class="num">{{ formatDecimal(one.value, { decimals: 0, compact: true, locale }) }}</b>
                    <span class="ranks__bar"><i :style="{ inlineSize: `${(one.value / byPerson[0].value) * 100}%`, '--i': i }" /></span>
                  </li>
                </ol>
              </Tile>
            </TileGrid>

            <MetricNotes source="kpis" :metrics="['confirmed_orders', ...HEADLINE.map((one) => one.key), 'gross_margin_percent', 'new_vs_returning', ...POSITION.map((one) => one.metric)]" />

            <p v-if="meta" class="t-body-sm page__footnote">
                <StatusChip tone="neutral" :label="meta.reporting_currency" />
                <StatusChip
                    tone="neutral"
                    :label="meta.tax_basis === 'including_tax' ? t('filters.includingTax') : t('filters.excludingTax')"
                />
                <router-link to="/definitions" class="page__link">{{ t('metric.howCalculated') }}</router-link>
            </p>
            </Later>
        </template>

        <DateFilterSheet :open="filterOpen" @close="filterOpen = false" />
    </PageBody>
</template>

<style scoped>
.quiet { font-size: var(--type-0); line-height: var(--leading-head); color: var(--text-3); }
.push { margin-block-start: auto; padding-block-start: var(--space-3); }
.gap { margin-block-start: var(--space-3); }
.mid { margin: 0; font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-name); }
.small { margin: 0 0 var(--space-1); font-size: var(--type-4); line-height: var(--leading-tight); font-weight: var(--weight-name); }

.lead { display: flex; flex-direction: column; padding: var(--space-5) var(--space-5) var(--space-4); }
.lead__name { margin: 0; font-size: var(--type-2); font-weight: 500; line-height: var(--leading-head); }
.lead__name span { color: var(--text-3); font-weight: 400; }
.lead__figure { margin: var(--space-2) 0 0; font-size: clamp(36px, 4.6vw, 66px); line-height: var(--leading-tight); font-weight: var(--weight-name); }
.lead__under { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin-block-start: var(--space-2); }
.lead__before { font-size: var(--type-1); color: var(--text-3); }
.lead__ask { margin-inline-start: auto; }
.lead__chart { margin-block-start: auto; }
.moved { display: inline-flex; padding: var(--space-1) var(--space-3); border-radius: var(--corner-pill); background: var(--control); }

.needs { display: flex; flex-direction: column; }
/* Its box lies over the corner of the lead that it leaves free: there a press goes to what is seen. */
.is-gripping .needs { pointer-events: none; }
.is-gripping .needs > :is(.needs__top, .needs__more, .needs__quiet) { pointer-events: auto; }
.needs__top { display: grid; align-content: center; gap: var(--space-1); min-block-size: 82px; padding-inline: var(--space-5); }
.is-gripping .needs__top { block-size: 82px; }
.gripping:not(.is-gripping) .needs__top { padding-block: var(--space-4) var(--space-2); }
.needs__kind { display: flex; align-items: center; gap: var(--space-2); margin: 0; font-size: var(--type-1); font-weight: 500; }
.needs__whose { flex: 0 1 auto; min-inline-size: 0; font-weight: 400; overflow-wrap: anywhere; }
.needs__of { flex: none; margin-inline-start: auto; font-weight: 400; }
.needs__title { margin: 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
/* Over the shoulder of the lead there is room for two lines, and a long name takes them a size smaller. */
.is-gripping .needs__title { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; line-clamp: 2; overflow: hidden; }
.is-gripping .needs__title.is-long { font-size: var(--type-3); }
.needs__title a { color: inherit; text-decoration: none; }
.needs__more { display: flex; flex: 1; align-items: end; gap: var(--space-4); padding: 0 var(--space-5) var(--space-4); }
.needs__sides { display: grid; grid-template-columns: auto minmax(0, 1fr); flex: 1; gap: var(--space-2); }
.needs__side { display: grid; grid-column: 1 / -1; grid-template-columns: subgrid; align-items: center; gap: var(--space-2); }
.needs__side b { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.needs__side small { display: block; font-size: var(--type-0); font-weight: 400; white-space: nowrap; }
.needs__side i { block-size: 32px; border-radius: var(--corner-inner); background: var(--on); }
.needs__side--was b { font-weight: 400; }
.needs__side--was i { background: var(--rest); }
.needs__note { flex: 1; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.needs__quiet { display: flex; align-items: center; gap: var(--space-2); margin: auto; font-weight: 500; }
.needs__quiet--not { inline-size: 100%; padding: var(--space-5); font-weight: 400; }
.needs__quiet--not > * { flex: 1; }
.needs__quiet--not > .needs__state { padding: 0; background: none; }
.is-gripping .needs__quiet--not { margin-block-end: 0; padding-inline-start: calc(var(--reach) + var(--space-5)); }
.round { display: grid; place-items: center; flex: none; inline-size: 52px; block-size: 52px; border-radius: var(--corner-pill); background: var(--on); color: var(--off); transition: scale var(--time-quick) var(--spring); }
.round:hover { scale: 1.06; }

.profit__under { display: flex; justify-content: space-between; margin: var(--space-2) 0 0; font-size: var(--type-0); line-height: var(--leading-head); }

.people { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-5); margin: 0 0 var(--space-2); }
.people div { display: flex; align-items: baseline; gap: var(--space-2); }
.people dd { margin: 0; font-size: var(--type-6); font-weight: var(--weight-name); line-height: var(--leading-tight); }
.people dt { font-size: var(--type-1); color: var(--text-3); }
.target { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); }
.target .quiet { text-align: end; }
.target__facts { display: grid; gap: var(--space-1); margin: var(--space-2) 0 0; font-size: var(--type-1); }
.target__facts > div { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 var(--space-3); }
.target__facts dt { color: var(--text-2); }
.target__facts dd { margin: 0; }
.target__pace { margin: var(--space-1) 0 0; }
/* The capsules take the room the piece has: a share of the goal is read from how far one is filled. */
.target__units { flex: 1; --units: auto; min-block-size: 72px; max-block-size: 240px; margin-block: var(--space-4) var(--space-2); }
.target__others { display: grid; gap: var(--space-4); margin: var(--space-3) 0 0; padding: 0; list-style: none; font-size: var(--type-1); }
.target__others p { display: flex; justify-content: space-between; gap: var(--space-3); margin: var(--space-1) 0 0; }

.parts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-5); margin-block: auto; }
.parts__names { flex: 1 1 210px; }
.found { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 230px), 1fr)); flex: 1 !important; align-content: space-evenly; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.found :is(a, li > span) { display: flex; gap: var(--space-3); align-items: center; min-height: 56px; color: var(--text); text-decoration: none; font-size: var(--type-1); line-height: var(--leading-head); }
.found i { display: grid; place-items: center; flex: none; inline-size: 38px; block-size: 38px; border-radius: var(--corner-inner); background: color-mix(in srgb, var(--hue) 20%, transparent); color: var(--hue); }
.found span > span { display: block; text-align: -webkit-match-parent; text-align: match-parent; }
.found small { display: block; font-size: var(--type-0); color: var(--text-3); }
.found a:hover span { text-decoration: underline; }

.of-office { display: grid; grid-template-columns: repeat(auto-fill, minmax(178px, 1fr)); gap: var(--space-5) var(--space-5); margin: 0; }
.of-office > div { display: flex; flex-direction: column; gap: var(--space-2); min-width: 0; }
.of-office dt { font-size: var(--type-1); color: var(--text-2); }
.of-office dt a { color: inherit; text-decoration: none; }
.of-office dt a:hover { text-decoration: underline; }
.of-office dd { margin: 0; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-tight); }
.share svg { display: block; }
.share__all { fill: var(--ring-rest); }
.ranks { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.ranks li { display: grid; grid-template-columns: 24px minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-1) var(--space-2); font-size: var(--type-1); }
.ranks__no { color: var(--text-3); }
.ranks__name { text-align: -webkit-match-parent !important; text-align: match-parent !important; }
.ranks b { font-size: var(--type-2); font-weight: var(--weight-name); }
.ranks__bar { grid-column: 2 / -1; block-size: 12px; border-radius: var(--corner-mark); background: var(--ring-rest); }
.ranks__bar i { display: block; block-size: 100%; border-radius: var(--corner-mark); background: var(--violet-fill); opacity: calc(1 - var(--i) * 0.13); }

.page__footnote { display: flex; align-items: center; gap: var(--space-2); flex-wrap: wrap; margin: 0; color: var(--text-2); }
.page__link { color: var(--text); font-weight: 500; text-decoration-line: underline; }

.is-gripping .lead__name { max-inline-size: calc(100% - var(--reach)); }
.is-gripping .needs__more { margin-inline-start: var(--reach); }
@media (max-width: 640px) { :is(.lead, .needs__top, .needs__more) { padding-inline: var(--space-4); } .needs__kind { flex-wrap: wrap; } .needs__whose { order: 1; flex-basis: 100%; } }
/* On a phone a headline figure is one row: its name and the figure, and under them now against before with how it moved. */
@media (max-width: 640px) {
    .of-office { grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
    .of-office > div { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: var(--space-1) var(--space-3); }
    .of-office dd { font-size: var(--type-3); text-align: end; }
}
/* Three counts of three digits have no room beside their names on a phone: each name goes under its count. */
@media (max-width: 640px) { .people { justify-content: space-between; } .people div { flex-direction: column; gap: 0; } .people dd { font-size: var(--type-5); } }
/* In two columns a tile with nothing beside it takes the row. */
@media (min-width: 720px) and (max-width: 1099px) { .single { grid-column: 1 / -1; } }
</style>
