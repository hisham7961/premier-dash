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
import HeatCalendar from './charts/HeatCalendar.vue';
import MoneyText from './MoneyText.vue';
import { figure } from './figureText.js';
import { intelligence } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from '../stores/filters.js';
import { isAvailable } from '../lib/metric.js';
import { formatDate } from '../lib/format.js';
import { formatDecimal } from '../lib/money.js';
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

/** The days as the drawing takes them. Its five steps are cut at the quantiles of the days that traded. */
const squares = computed(() => days.value.map((day) => ({ date: day.iso, value: day.value, day })));
/** How many weeks the period runs over. */
const weeks = computed(() => (days.value.length === 0 ? 0 : Math.ceil((days.value[0].date.getUTCDay() + days.value.length) / 7)));

/*
 * Past about half a year the calendar is as wide as the card, so the readings beside it
 * would be squeezed into a gutter. They go underneath instead, and the rule that separated
 * them goes with them — a vertical hairline left over from a row that has wrapped reads as
 * a stray mark.
 */
const wide = computed(() => weeks.value > 27);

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

/** The figure of a day as the server wrote it, with its code. */
const told = ({ day }) => figure(formatDecimal(day.metric?.value, { decimals: day.metric?.decimals ?? 2, locale: locale.value }), day.metric?.currency);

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
            <div class="heat__calendar">
              <HeatCalendar
                :days="squares" :tell="told"
                :label="t('heatmap.described', { days: traded.length, busiest: busiest ? formatDate(busiest.iso, locale) : '' })"
              />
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
    flex: 1 1 320px;
    min-width: 0;
}
.heat__layout--wide .heat__calendar {
    flex-basis: 100%;
}
.heat__layout--wide .heat__facts {
    padding-inline-start: 0;
    border-inline-start: 0;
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
    max-width: 28px;
    min-height: 2px;
    background: var(--body);
    border-block-start: 2px solid var(--text-3);
    border-radius: var(--corner-inner) var(--corner-inner) var(--corner-mark) var(--corner-mark);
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
