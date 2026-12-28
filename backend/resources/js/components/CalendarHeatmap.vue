<script setup>
/*
 * When the business trades — every day of the period as one square, weeks across, weekdays
 * down.
 *
 * A trend line says the shape of a year. It cannot say that Thursdays carry a fifth of the
 * week, or that the last three days of a month carry a third of it, because at a monthly
 * grain those days are inside a point. That is what this answers, and it is the one chart
 * on the page where the reader is looking for a pattern rather than a figure — so every
 * square still states its date and its amount on hover and in the summary beneath, and the
 * busiest and quietest trading days are named in words.
 *
 * The series is its own question at a daily grain, asked of the same engine as everything
 * else. Beyond a period the eye can read as a calendar it is not drawn at all, and the
 * panel says why rather than squeezing four years into a strip.
 */
import { computed, onMounted, watch } from 'vue';
import Tile from './layout/Tile.vue';
import Bars from './charts/Bars.vue';
import StateBlock from './StateBlock.vue';
import HeatCalendar from './charts/HeatCalendar.vue';
import MoneyText from './MoneyText.vue';
import { figure } from './figureText.js';
import { intelligence } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { isAvailable } from '../lib/metric.js';
import { formatDate, formatNumber } from '../lib/format.js';
import { formatDecimal } from '../lib/money.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    metric: { type: String, default: 'revenue' },
    title: { type: String, default: null },
    /** Beyond this many days a calendar stops being readable as one. */
    maximumDays: { type: Number, default: 400 },
    /** Of twelve columns: a month of squares is a narrow drawing, half a year of them takes the row. */
    wide: { type: Number, default: 12 },
});

const { t, locale } = useI18n();
const filters = useFilterStore();

/** Days of history before a weekday share is worth drawing. */
const MINIMUM_FOR_WEEKDAYS = 28;

const { data: answer, state, load: ask, blocked } = useResource(
    (signal, payload) => intelligence.query(payload, signal),
);

const result = computed(() => answer.value?.data ?? null);
const meta = computed(() => answer.value?.meta ?? null);

const question = computed(() => ({
    // `analyticsQuery`, not `query`: this endpoint reads `tax`, and `query` carries only the
    // dashboard's `tax_basis`, which it ignores — so every heatmap drew net takings whatever
    // the reader had chosen, and a move between two presentations that share a `tax_basis`
    // redrew nothing at all (BIA-02).
    ...filters.analyticsQuery,
    metrics: [props.metric],
    dimensions: [],
    grain: 'day',
    limit: 500,
    totals: false,
    sort: 'time',
    direction: 'asc',
}));

/** Every day of the period, in order, with its figure where there was one. */
const days = computed(() => {
    const rows = result.value?.rows ?? [];
    return rows
        .filter((row) => Boolean(row.bucket))
        .map((row) => {
            const figure = row.metrics?.[props.metric] ?? null;
            const value = isAvailable(figure) ? Number(figure.value) : null;
            return {
                iso: String(row.bucket).slice(0, 10),
                date: new Date(`${String(row.bucket).slice(0, 10)}T00:00:00Z`),
                value: Number.isFinite(value) ? value : null,
                metric: figure,
            };
        });
});

const tooLong = computed(() => days.value.length > props.maximumDays);

/** The days as the drawing takes them. Its five steps are cut at the quantiles of the days that traded. */
const squares = computed(() => days.value.map((day) => ({ date: day.iso, value: day.value, day })));

const weekdays = computed(() => {
    const formatter = new Intl.DateTimeFormat(locale.value === 'ar' ? 'ar' : 'en', { weekday: 'short' });
    // 4 Jan 1970 was a Sunday, which is where the business week starts here.
    return [0, 1, 2, 3, 4, 5, 6].map((index) => formatter.format(new Date(Date.UTC(1970, 0, 4 + index))));
});

/*
 * What each weekday carries across the period.
 *
 * This is the question the calendar exists for and could not answer on its own: a reader
 * can see that some squares are darker, not that Thursday takes a fifth of the week. The
 * shares are read off the same daily answer the squares are drawn from.
 *
 * Only the share is printed, never a total. These are JavaScript numbers added together
 * for a proportion; the engine remains the authority on every amount, and a figure the
 * browser arrived at by summing floats is not put in front of the owner as money.
 */
const weekdayProfile = computed(() => {
    // Four turns of the week before a weekday share means anything. Below that each
    // column rests on one or two days and the drawing would dress noise up as a pattern.
    if (days.value.length < MINIMUM_FOR_WEEKDAYS) return [];

    const totals = new Array(7).fill(0);
    let whole = 0;

    days.value.forEach((day) => {
        if (day.value === null || day.value <= 0) return;
        totals[day.date.getUTCDay()] += day.value;
        whole += day.value;
    });

    if (whole <= 0) return [];

    return totals.map((total, index) => ({ key: `p-${index}`, name: weekdays.value[index], value: String((total / whole) * 100) }));
});
/** The weekday that carries most is the one the eye is led to. */
const mostOfTheWeek = computed(() => weekdayProfile.value.reduce((best, day) => (best === null || Number(day.value) > Number(best.value) ? day : best), null)?.key ?? null);

const traded = computed(() => days.value.filter((day) => day.value !== null && day.value > 0));
const busiest = computed(() => traded.value.reduce((best, day) => (!best || day.value > best.value ? day : best), null));
const quietest = computed(() => traded.value.reduce((worst, day) => (!worst || day.value < worst.value ? day : worst), null));
const silent = computed(() => days.value.filter((day) => day.value !== null && day.value <= 0).length);

/** A share in whole per cent: beyond that a weekday's share is measured by the calendar and not by the trade. */
const sharePercent = (share) => new Intl.NumberFormat(locale.value === 'ar' ? 'ar' : 'en', { style: 'percent', maximumFractionDigits: 0 }).format(Number(share) / 100);

/** What the squares say in words, each a day with its amount as the server wrote it. */
const facts = computed(() => [
    { key: 'busiest', label: t('heatmap.busiest'), day: busiest.value },
    { key: 'quietest', label: t('heatmap.quietest'), day: traded.value.length > 1 ? quietest.value : null },
].filter(({ day }) => day));

/** The figure of a day as the server wrote it, with its code. */
const told = ({ day }) => figure(formatDecimal(day.metric?.value, { decimals: day.metric?.decimals ?? 2, locale: locale.value }), day.metric?.currency);

function run() {
    ask(question.value);
}

watch(question, run, { deep: true });
onMounted(run);
</script>

<template>
    <Tile class="heat" :title="title ?? t('heatmap.title')" :wide="wide">
        <StateBlock v-if="blocked" :state="state" @retry="run" />
        <StateBlock v-else-if="state === 'loading' && !result" state="loading" :rows="4" />
        <StateBlock
            v-else-if="tooLong"
            state="empty"
            :retryable="false"
            :body="t('heatmap.tooLong', { days: days.length })"
        />
        <StateBlock v-else-if="!days.length" state="empty" :retryable="false" :body="t('table.noResults')" />

        <!--
            The weekday first: it is the one thing here the columns of the days above cannot say. Then the squares, a day
            each, and under them the days worth naming.
        -->
        <div v-else class="heat__open">
            <section v-if="weekdayProfile.length" class="heat__week" :aria-label="t('heatmap.byWeekday')">
                <h3 class="heat__name">{{ t('heatmap.byWeekday') }}</h3>
                <Bars :at="mostOfTheWeek" :items="weekdayProfile" :label="t('heatmap.byWeekday')" kind="percent" :write="sharePercent" bare />
            </section>

            <section class="heat__days">
                <HeatCalendar
                    :days="squares" :tell="told"
                    :label="t('heatmap.described', { days: traded.length, busiest: busiest ? formatDate(busiest.iso, locale) : '' })"
                />
                <p v-if="meta?.currency" class="heat__note">{{ t('heatmap.note', { currency: meta.currency }) }}</p>
            </section>

            <dl class="heat__facts">
                <div v-for="fact in facts" :key="fact.key">
                    <dt>{{ fact.label }}<bdi class="heat__when">{{ formatDate(fact.day.iso, locale) }}</bdi></dt>
                    <dd class="figure-column">
                        <MoneyText
                            :value="fact.day.metric?.value"
                            :currency="fact.day.metric?.currency"
                            :decimals="fact.day.metric?.decimals ?? 2"
                        />
                    </dd>
                </div>
                <div>
                    <dt>{{ t('heatmap.silent') }}</dt>
                    <dd class="figures">{{ formatNumber(silent, { locale, decimals: 0 }) }}</dd>
                </div>
            </dl>
        </div>
    </Tile>
</template>

<style scoped>
.heat { container-type: inline-size; }
.heat__open { display: grid; gap: var(--space-5) var(--space-6); }
/* A weekday is one word: its bar takes the room a long name would want. */
.heat__week :deep(.bars__list) { grid-template-columns: [name] auto [track] minmax(0, 1fr) [figure] auto; column-gap: var(--space-3); }
.heat__week :deep(.bars__row) { min-block-size: 32px; padding-block: 0; }
.heat__week :deep(.bars__track) { grid-column: track; grid-row: 1; block-size: 14px; }
.heat__open > * { min-width: 0; }
.heat__name { margin: 0; color: var(--text-3); font-size: var(--type-1); font-weight: 400; }
.heat__note { margin: var(--space-2) 0 0; color: var(--text-3); font-size: var(--type-0); }
.heat__facts { display: grid; align-content: start; gap: var(--space-3); margin: 0; font-size: var(--type-1); }
.heat__facts > div { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-4); }
.heat__facts dt { color: var(--text-2); }
.heat__when { display: block; color: var(--text-3); font-size: var(--type-0); }
.heat__facts dd { margin: 0; font-weight: 500; }
/* With the row to itself the week and the days worth naming stand under the squares, side by side. */
@container (min-width: 720px) {
    .heat__open { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
    .heat__days { grid-column: 1 / -1; grid-row: 1; }
}
</style>
