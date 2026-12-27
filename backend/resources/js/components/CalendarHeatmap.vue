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
import UiCard from './UiCard.vue';
import StateBlock from './StateBlock.vue';
import MoneyText from './MoneyText.vue';
import { intelligence } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { isAvailable } from '../lib/metric.js';
import { formatDate } from '../lib/format.js';
import { useI18n } from '../i18n/index.js';

const props = defineProps({
    metric: { type: String, default: 'revenue' },
    title: { type: String, default: null },
    /** Beyond this many days a calendar stops being readable as one. */
    maximumDays: { type: Number, default: 400 },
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

/*
 * Five steps, cut at quantiles of the days that traded rather than at fifths of the
 * largest. A single exceptional day would otherwise push every ordinary one into the
 * palest step and the calendar would read as a business that trades once a year.
 */
const steps = computed(() => {
    const traded = days.value
        .map((day) => day.value)
        .filter((value) => value !== null && value > 0)
        .sort((a, b) => a - b);

    if (traded.length === 0) return [];

    return [0.2, 0.4, 0.6, 0.8].map((q) => traded[Math.min(traded.length - 1, Math.floor(q * traded.length))]);
});

function level(day) {
    if (day.value === null) return 'unknown';
    if (day.value <= 0) return 0;
    const cuts = steps.value;
    if (cuts.length === 0) return 1;
    return cuts.filter((cut) => day.value > cut).length + 1;
}

/** Columns of seven, Sunday first, with the first week padded to its weekday. */
const weeks = computed(() => {
    if (days.value.length === 0 || tooLong.value) return [];
    const out = [];
    let column = new Array(days.value[0].date.getUTCDay()).fill(null);

    days.value.forEach((day) => {
        column.push(day);
        if (column.length === 7) {
            out.push(column);
            column = [];
        }
    });

    if (column.length) out.push([...column, ...new Array(7 - column.length).fill(null)]);

    return out;
});

/*
 * How big a square should be.
 *
 * A year needs 53 columns and the cell has to stay small for them to fit; a month needs
 * five and at the same size it reads as a postage stamp pinned to the corner of a wide
 * card. The size is chosen from the number of columns actually drawn, so both periods fill
 * their panel and the squares stay square.
 */
const cell = computed(() => {
    const columns = weeks.value.length;
    if (columns <= 7) return 34;
    if (columns <= 14) return 26;
    if (columns <= 27) return 19;
    if (columns <= 40) return 15;
    return 13;
});

const gap = computed(() => (cell.value >= 26 ? 5 : cell.value >= 19 ? 4 : 3));

/*
 * Past about half a year the calendar is as wide as the card, so the readings beside it
 * would be squeezed into a gutter. They go underneath instead, and the rule that separated
 * them goes with them — a vertical hairline left over from a row that has wrapped reads as
 * a stray mark.
 */
const wide = computed(() => weeks.value.length > 27);

const sizing = computed(() => ({
    '--cell': `${cell.value}px`,
    '--gap': `${gap.value}px`,
    '--track': `${cell.value + gap.value}px`,
}));

const weekdays = computed(() => {
    const formatter = new Intl.DateTimeFormat(locale.value === 'ar' ? 'ar' : 'en', { weekday: 'short' });
    // 4 Jan 1970 was a Sunday, which is where the business week starts here.
    return [0, 1, 2, 3, 4, 5, 6].map((index) => formatter.format(new Date(Date.UTC(1970, 0, 4 + index))));
});

/** The month a column belongs to, printed once where the month changes. */
const months = computed(() => {
    const formatter = new Intl.DateTimeFormat(locale.value === 'ar' ? 'ar' : 'en', { month: 'short' });
    let last = null;
    return weeks.value.map((column) => {
        const first = column.find(Boolean);
        if (!first) return '';
        const month = first.date.getUTCMonth();
        if (month === last) return '';
        last = month;
        return formatter.format(first.date);
    });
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

    const largest = Math.max(...totals);
    return totals.map((total, index) => ({
        index,
        label: weekdays.value[index],
        share: total / whole,
        // Drawn against the busiest weekday, so the quiet ones stay visible.
        height: largest > 0 ? Math.max(0.03, total / largest) : 0,
    }));
});

const traded = computed(() => days.value.filter((day) => day.value !== null && day.value > 0));
const busiest = computed(() => traded.value.reduce((best, day) => (!best || day.value > best.value ? day : best), null));
const quietest = computed(() => traded.value.reduce((worst, day) => (!worst || day.value < worst.value ? day : worst), null));
const silent = computed(() => days.value.filter((day) => day.value !== null && day.value <= 0).length);

function sharePercent(fraction) {
    return new Intl.NumberFormat(locale.value === 'ar' ? 'ar' : 'en', {
        style: 'percent',
        maximumFractionDigits: 0,
    }).format(fraction);
}

function cellLabel(day) {
    if (!day) return '';
    const date = formatDate(day.iso, locale.value);
    if (day.value === null) return `${date}: ${t('metric.unavailable')}`;
    return `${date}: ${day.metric?.value ?? ''} ${day.metric?.currency ?? ''}`.trim();
}

function run() {
    ask(question.value);
}

watch(question, run, { deep: true });
onMounted(run);
</script>

<template>
    <UiCard :title="title ?? t('heatmap.title')">
        <StateBlock v-if="blocked" :state="state" @retry="run" />
        <StateBlock v-else-if="state === 'loading' && !result" state="loading" :rows="4" />
        <StateBlock
            v-else-if="tooLong"
            state="empty"
            :retryable="false"
            :body="t('heatmap.tooLong', { days: days.length })"
        />
        <StateBlock v-else-if="!days.length" state="empty" :retryable="false" :body="t('table.noResults')" />

        <template v-else>
          <div class="heat__layout" :class="{ 'heat__layout--wide': wide }">
            <!--
                Time runs left to right in both languages, as it does on every axis in the
                application: a calendar is read as a calendar, not mirrored with the interface.
            -->
            <div class="heat__calendar">
            <div class="heat" dir="ltr" :style="sizing">
                <div class="heat__months" aria-hidden="true">
                    <span v-for="(month, index) in months" :key="`m-${index}`" class="heat__month">{{ month }}</span>
                </div>
                <div class="heat__body">
                    <div class="heat__weekdays" aria-hidden="true">
                        <span v-for="(day, index) in weekdays" :key="`w-${index}`" class="heat__weekday">
                            {{ index % 2 === 1 ? day : '' }}
                        </span>
                    </div>
                    <div
                        class="heat__grid"
                        role="img"
                        :aria-label="t('heatmap.described', {
                            days: traded.length,
                            busiest: busiest ? formatDate(busiest.iso, locale) : '',
                        })"
                    >
                        <div v-for="(column, index) in weeks" :key="`c-${index}`" class="heat__week">
                            <span
                                v-for="(day, row) in column"
                                :key="`d-${index}-${row}`"
                                class="heat__cell"
                                :class="day ? `heat__cell--${level(day)}` : 'heat__cell--blank'"
                                :title="cellLabel(day)"
                            />
                        </div>
                    </div>
                </div>
            </div>

            <div class="heat__legend" dir="ltr" :style="sizing">
                <span class="t-body-sm heat__legend-text">{{ t('heatmap.less') }}</span>
                <span v-for="n in 5" :key="`l-${n}`" class="heat__cell" :class="`heat__cell--${n - 1}`" />
                <span class="t-body-sm heat__legend-text">{{ t('heatmap.more') }}</span>
            </div>
            </div>

            <!--
                The three facts stand beside the calendar rather than under it: a month of
                squares is a narrow drawing, and a card left two-thirds empty beside it says
                the panel has nothing more to offer, which is untrue.
            -->
            <dl class="heat__facts">
                <div v-if="busiest">
                    <dt class="t-body-sm">{{ t('heatmap.busiest') }}</dt>
                    <dd>
                        <bdi>{{ formatDate(busiest.iso, locale) }}</bdi>
                        <span class="num heat__amount">
                            <MoneyText
                                :value="busiest.metric?.value"
                                :currency="busiest.metric?.currency"
                                :decimals="busiest.metric?.decimals ?? 2"
                            />
                        </span>
                    </dd>
                </div>
                <div v-if="quietest && traded.length > 1">
                    <dt class="t-body-sm">{{ t('heatmap.quietest') }}</dt>
                    <dd>
                        <bdi>{{ formatDate(quietest.iso, locale) }}</bdi>
                        <span class="num heat__amount">
                            <MoneyText
                                :value="quietest.metric?.value"
                                :currency="quietest.metric?.currency"
                                :decimals="quietest.metric?.decimals ?? 2"
                            />
                        </span>
                    </dd>
                </div>
                <div>
                    <dt class="t-body-sm">{{ t('heatmap.silent') }}</dt>
                    <dd class="num">{{ silent }}</dd>
                </div>
            </dl>

            <div v-if="weekdayProfile.length" class="heat__week-profile">
                <p class="t-body-sm heat__profile-title">{{ t('heatmap.byWeekday') }}</p>
                <!--
                    Seven columns, one per weekday, drawn against the busiest. The share is
                    written beside each so the drawing is never the only way to read it.
                -->
                <ol class="heat__profile" dir="ltr">
                    <li v-for="day in weekdayProfile" :key="`p-${day.index}`" class="heat__profile-day">
                        <!--
                            The bar gets a track of its own. Its height is a percentage, and a
                            percentage resolves against the parent: with the bar as a direct
                            sibling of the two labels inside the fixed-height column, 100% asked
                            for the whole 132px and flex-shrink cut it down to the 82px the labels
                            left over — so every share above 62% drew the same length. The track
                            owns exactly the space the bar may use, so the percentage means what
                            it says.
                        -->
                        <span class="heat__profile-track">
                            <span class="heat__profile-bar" :style="{ height: `${Math.round(day.height * 100)}%` }" />
                        </span>
                        <span class="heat__profile-share num">{{ sharePercent(day.share) }}</span>
                        <span class="t-body-sm heat__profile-label">{{ day.label }}</span>
                    </li>
                </ol>
            </div>

          </div>

            <p v-if="meta?.currency" class="t-body-sm heat__note">
                {{ t('heatmap.note', { currency: meta.currency }) }}
            </p>
        </template>
    </UiCard>
</template>

<style scoped>
.heat__layout {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    gap: var(--space-4) var(--space-6);
}
.heat__calendar {
    min-width: 0;
}
.heat__layout--wide .heat__calendar {
    flex-basis: 100%;
}
.heat__layout--wide .heat__facts {
    padding-inline-start: 0;
    border-inline-start: 0;
}
.heat {
    overflow-x: auto;
    padding-bottom: var(--space-1);
}
.heat__months {
    display: flex;
    gap: var(--gap);
    margin-inline-start: calc(var(--space-6) + var(--space-2));
    margin-bottom: var(--space-1);
}
.heat__month {
    width: var(--cell);
    flex-shrink: 0;
    font-size: var(--type-0);
    color: var(--text-subtle);
    white-space: nowrap;
}
.heat__body {
    display: flex;
    gap: var(--space-2);
}
.heat__weekdays {
    display: flex;
    flex-direction: column;
    gap: var(--gap);
    width: var(--space-6);
    flex-shrink: 0;
}
.heat__weekday {
    height: var(--cell);
    font-size: var(--type-0);
    line-height: var(--cell);
    color: var(--text-subtle);
    text-align: end;
}
.heat__grid {
    display: flex;
    gap: var(--gap);
}
.heat__week {
    display: flex;
    flex-direction: column;
    gap: var(--gap);
}
.heat__cell {
    width: var(--cell);
    height: var(--cell);
    border-radius: var(--corner-mark);
    flex-shrink: 0;
    background: transparent;
}
.heat__cell--blank {
    background: transparent;
}
.heat__cell--unknown {
    background: repeating-linear-gradient(
        45deg,
        var(--surface-sunken),
        var(--surface-sunken) 2px,
        var(--surface) 2px,
        var(--surface) 4px
    );
}
/*
 * A day with no trade is an empty outline, not a filled square. Any fill has to read as
 * quieter than the quietest step of the scale in both themes, and a grey that manages it on
 * white is lighter than a dark indigo on black — which would say a day of no trade was
 * busier than a day of some.
 */
.heat__cell--0 {
    background: transparent;
    box-shadow: inset 0 0 0 1px var(--border);
}
.heat__cell--1 { background: var(--heat-1); }
.heat__cell--2 { background: var(--heat-2); }
.heat__cell--3 { background: var(--heat-3); }
.heat__cell--4,
.heat__cell--5 { background: var(--heat-4); }
.heat__legend {
    display: flex;
    align-items: center;
    gap: var(--gap);
    margin-top: var(--space-3);
}
/* The legend reads at a steady size whatever the period it stands under. */
.heat__legend .heat__cell {
    width: 13px;
    height: 13px;
}
.heat__legend-text {
    color: var(--text-subtle);
    margin-inline: var(--space-1);
}
.heat__facts {
    display: flex;
    flex-direction: column;
    gap: var(--space-3);
    margin: 0;
    align-self: stretch;
    padding-inline-start: var(--space-5);
    border-inline-start: 1px solid var(--border);
}
@media (max-width: 760px) {
    .heat__facts {
        flex-direction: row;
        flex-wrap: wrap;
        gap: var(--space-4) var(--space-5);
        padding-inline-start: 0;
        border-inline-start: 0;
    }
}
.heat__facts dt {
    color: var(--text-muted);
    margin-bottom: var(--space-1);
}
.heat__facts dd {
    margin: 0;
    display: flex;
    align-items: baseline;
    gap: var(--space-2);
    font-size: var(--type-1);
    font-weight: 500;
    color: var(--text);
}
.heat__amount {
    font-weight: 500;
}
.heat__week-profile {
    align-self: stretch;
    padding-inline-start: var(--space-5);
    border-inline-start: 1px solid var(--border);
    min-width: 230px;
}
.heat__profile-title {
    margin: 0 0 var(--space-2);
    color: var(--text-muted);
}
.heat__profile {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    align-items: flex-end;
    gap: var(--space-2);
    height: 132px;
}
.heat__profile-day {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: flex-end;
    gap: var(--space-1);
    height: 100%;
    flex: 1;
}
.heat__profile-track {
    order: 1;
    /* The only child of the column that may take the leftover space, so the bar's percentage
       height is measured against the room the bar actually has. `min-height: 0` is required:
       without it the track cannot shrink below its content and the clamp comes straight back. */
    flex: 1 1 auto;
    min-height: 0;
    width: 100%;
    display: flex;
    align-items: flex-end;
    justify-content: center;
}
.heat__profile-bar {
    width: 100%;
    max-width: 22px;
    min-height: 2px;
    background: var(--heat-3);
    border-radius: var(--corner-mark) var(--corner-mark) 0 0;
}
.heat__profile-share {
    order: 0;
    font-size: var(--type-0);
    font-weight: 500;
    color: var(--text-muted);
}
.heat__profile-label {
    order: 2;
    color: var(--text-subtle);
    font-size: var(--type-0);
}
.heat__note {
    margin: var(--space-3) 0 0;
    color: var(--text-subtle);
}
@media (max-width: 760px) {
    .heat__week-profile {
        padding-inline-start: 0;
        border-inline-start: 0;
    }
}
</style>
