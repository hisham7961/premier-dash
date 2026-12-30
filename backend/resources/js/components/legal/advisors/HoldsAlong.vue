<script setup>
/*
 * What holds between two days, a row each along the same days: an engagement, or a licence. What of it is behind stands back, what is left
 * of it is whole, what has not begun is hatched, and what is over is an outline. Today is one stem through all of them, with the months over
 * it; time runs from left to right in both languages.
 *
 * `items`: { key, name, to, under, underTo, from, until, looks: standing|not_begun|over, says, days, note, hue, group }. `until` may be missing: it runs
 * to the edge. Without `from` nothing is drawn. `isOpen` marks the one the page has open. `says` stands over the days where the state wants a word, and `days` in
 * their place where what was drawn is not what was agreed. The slot `act` holds what can be done about one. Where
 * `group` is another than in the row before, its name stands over the row: an engagement and the licence it rests on are read on one measure.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import Stretch from '../../marks/Stretch.vue';
import { daysText } from '../../../lib/legalProducts.js';
import { formatDate, formatDateRange, formatMonthOfYear } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    items: { type: Array, required: true },
    /** The day of the server. */
    today: { type: String, required: true },
    label: { type: String, required: true },
    /** Of all of them, where an item has none of its own. */
    hue: { type: String, default: 'orchid' },
    /** The names are a year or a number: they need less room beside the days. */
    brief: Boolean,
});
const near = defineModel('near', { type: [String, Number], default: null });
const { t, tn, locale } = useI18n();

const dayOf = (value) => Math.round(Date.parse(`${value}T00:00:00Z`) / 86_400_000);
const now = computed(() => dayOf(props.today));
/** At the most a half year is told of what is behind: how long somebody has been here already says less than what is left. */
const BEHIND = 180;
const first = computed(() => Math.max(now.value - BEHIND, Math.min(now.value - 14, ...props.items.filter(({ from }) => from).map(({ from }) => dayOf(from)))));
const last = computed(() => Math.max(now.value + 60, ...props.items.filter(({ until }) => until).map(({ until }) => dayOf(until))) + 4);
const at = (day) => ((Math.min(last.value, Math.max(first.value, day)) - first.value) / (last.value - first.value)) * 100;
const stem = computed(() => at(now.value));

/** The first of each month, or of every other one, where it keeps clear of today. */
const months = computed(() => {
    const all = [];
    const day = new Date(first.value * 86_400_000);
    day.setUTCDate(1);
    while (day.setUTCMonth(day.getUTCMonth() + 1) / 86_400_000 < last.value) all.push(day.toISOString().slice(0, 10));
    const step = Math.ceil(all.length / 6);

    return all.filter((_, n) => n % step === 0).map((on) => ({ on, x: at(dayOf(on)), name: formatMonthOfYear(on, locale.value) })).filter(({ x }) => Math.abs(x - stem.value) > 10 && x < 94)
        .map((month) => ({ ...month, isNear: Math.abs(month.x - stem.value) < 17 }));
});

const rows = computed(() => props.items.map((one, n) => {
    const [from, until] = [one.from ? dayOf(one.from) : NaN, one.until ? dayOf(one.until) : last.value];
    const parts = one.looks === 'standing'
        ? [{ key: 'gone', x: at(from), to: stem.value }, { key: 'left', x: stem.value, to: at(until) }]
        : [{ key: one.looks === 'not_begun' ? 'ahead' : 'over', x: at(from), to: at(until) }];

    return {
        ...one,
        hue: one.hue ?? props.hue,
        heads: one.group && one.group !== props.items[n - 1]?.group ? one.group : null,
        parts: parts.filter(({ x, to }) => to > x),
        far: one.looks === 'standing' && one.until ? isolateFigures(daysText(until - now.value, { t, tn })) : one.says,
        days: one.days ?? (one.looks === 'standing' && one.until ? formatDate(one.until, locale.value) : one.until ? formatDateRange(one.from, one.until, locale.value) : formatDate(one.from, locale.value)),
    };
}));
</script>

<template>
  <div class="holds" :class="[`hue-${hue}`, { 'holds--acts': $slots.act, 'holds--brief': brief }]">
    <p class="holds__measure" aria-hidden="true">
      <span class="holds__days" dir="ltr">
        <b :style="{ insetInlineStart: `${stem}%` }"><bdi>{{ t('legal.shared.today') }}</bdi></b>
        <i v-for="month in months" :key="month.on" :class="{ 'is-near': month.isNear }" :style="{ insetInlineStart: `${month.x}%` }"><bdi>{{ month.name }}</bdi></i>
      </span>
    </p>
    <ol :aria-label="label">
      <li
        v-for="row in rows" :key="row.key" :class="{ 'holds--heads': row.heads, 'is-open': row.isOpen, 'is-quiet': near !== null && near !== row.key }"
        @pointerenter="near = row.key" @pointerleave="near = null" @focusin="near = row.key" @focusout="near = null"
      >
        <p v-if="row.heads" class="holds__group">{{ row.heads }}</p>
        <div class="holds__name">
          <OpenableName :to="row.to" class="holds__to" :aria-current="row.isOpen ? 'true' : undefined"><bdi>{{ row.name }}</bdi></OpenableName>
          <OpenableName v-if="row.underTo" :to="row.underTo" class="holds__under holds__under--to">{{ row.under }}</OpenableName>
          <span v-else-if="row.under" class="holds__under">{{ row.under }}</span>
          <span v-if="row.note" class="holds__under holds__note">{{ row.note }}</span>
        </div>
        <span class="holds__lane" dir="ltr" aria-hidden="true">
          <Stretch
            v-for="part in row.parts" :key="part.key" :hue="row.hue" :round="8" :class="`holds__bar holds__bar--${part.key}`"
            :look="part.key === 'ahead' ? 'open' : part.key === 'over' ? 'empty' : 'full'" :style="{ insetInlineStart: `${part.x}%`, inlineSize: `max(var(--space-2), ${part.to - part.x}%)` }"
          />
          <i class="holds__today" :style="{ insetInlineStart: `${stem}%` }" />
        </span>
        <p class="holds__on"><b v-if="row.far">{{ row.far }}</b><span class="holds__under">{{ isolateFigures(row.days) }}</span></p>
        <div v-if="$slots.act" class="holds__act"><slot name="act" :row="row" /></div>
      </li>
    </ol>
  </div>
</template>

<style scoped>
.holds { container-type: inline-size; }
.holds ol { margin: 0; padding: 0; list-style: none; }
.holds p { margin: 0; }
.holds li, .holds__measure { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0 var(--space-4); align-items: center; }
.holds li { padding-block: var(--space-3); transition: opacity var(--time-quick); }
.is-open .holds__to { text-decoration: underline; text-decoration-thickness: 2px; text-underline-offset: 5px; }
.holds li.is-quiet { opacity: 0.5; }
.holds p.holds__group { grid-column: 1 / -1; margin-block: var(--space-2) var(--space-1); font-size: var(--type-1); color: var(--text-2); }
.holds--heads .holds__lane { grid-row: 3; }
.holds__name, .holds__on { display: grid; justify-items: start; line-height: var(--leading-body); }
/* Two ways over each other stand far enough apart for a finger. */
.holds__name:has(.holds__under--to) { gap: var(--space-2); }
.holds__to { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); text-decoration: none; overflow-wrap: anywhere; }
.holds__to:hover { text-decoration: underline; text-underline-offset: 3px; }
.holds__under { font-size: var(--type-0); color: var(--text-2); }
.holds__under--to { text-underline-offset: 3px; }
.holds__on { justify-items: end; text-align: end; font-size: var(--type-1); }
.holds__on b { font-weight: var(--weight-name); }
.holds__on .holds__under { max-inline-size: 9rem; text-wrap: balance; }
.holds__lane { position: relative; grid-area: 2 / 1 / auto / -1; block-size: var(--space-6); }
.holds__lane::before { content: ''; position: absolute; inset-inline: 0; inset-block-start: 50%; border-block-start: 1px solid var(--edge); }
.holds__bar { position: absolute; inset-block-start: calc(50% - var(--space-2)); block-size: var(--space-4); }
.holds__bar--gone { opacity: 0.4; }
.holds__today { position: absolute; inset-block: 0; inline-size: 2px; margin-inline-start: -1px; background: var(--text); }
.holds__measure { font-size: var(--type-0); color: var(--text-3); }
.holds__days { position: relative; grid-column: 1 / -1; block-size: var(--space-5); }
.holds__days > * { position: absolute; transform: translateX(-50%); font-style: normal; white-space: nowrap; }
.holds__days b { font-weight: var(--weight-name); color: var(--text); }
.holds__act { grid-column: 1 / -1; justify-self: start; margin-block-start: var(--space-1); }
/* Where the days have little room, the month beside today gives way to the word over the stem. */
@container (max-width: 899px) { .holds__days .is-near { display: none; } }
@container (min-width: 600px) {
    .holds li, .holds__measure { grid-template-columns: minmax(0, 15rem) minmax(0, 1fr) 9rem; }
    .holds--brief li, .holds--brief .holds__measure { grid-template-columns: minmax(0, 9rem) minmax(0, 1fr) 9rem; }
    .holds li { padding-block: var(--space-2); }
    .holds__name:has(.holds__under--to) { gap: 0; }
    .holds__days { grid-column: 2; }
    .holds__lane { grid-area: 1 / 2; block-size: 100%; min-block-size: var(--space-7); }
    .holds__today { inset-block: calc(var(--space-2) * -1); }
    .holds__on { grid-area: 1 / 3; }
    .holds--heads :is(.holds__lane, .holds__on, .holds__name) { grid-row: 2; }
    .holds__act { grid-column: 1; }
}
</style>
