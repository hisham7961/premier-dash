<script setup>
/*
 * The calls of a month on its days: each stands on the day it was made, as high as what it came to, hatched while nobody has billed it. Time
 * runs from left to right in both languages. A day that is pointed at or pressed is told under the drawing, and its rows light in the list.
 */
import { computed } from 'vue';
import Stretch from '../../marks/Stretch.vue';
import { daysIn } from '../../../lib/intl.js';
import { digitsFor, written } from '../../../lib/workforce/cost.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { todayIn } from '../../../lib/workforce/ops.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Lines of `GET costs/entries` that are in view. */
    rows: { type: Array, required: true },
    /** `period` of the same answer. */
    period: { type: Object, required: true },
    /** What a call was for. */
    named: { type: Function, required: true },
    now: { type: Date, default: () => new Date() },
});
/** The calls that are pointed at, by their numbers. */
const near = defineModel('near', { type: Array, default: () => [] });
const { t, tn, locale } = useI18n();

const dayOf = (at) => Number(todayIn(props.period.zone, new Date(at)).slice(8));
const last = computed(() => Number(props.period.to.slice(8)));
const today = computed(() => (props.period.month === props.period.now ? Number(todayIn(props.period.zone, props.now).slice(8)) : null));
const days = computed(() => Array.from({ length: last.value }, (_, i) => {
    const calls = props.rows.filter(({ at }) => dayOf(at) === i + 1);

    return { n: i + 1, calls, sum: calls.reduce((sum, { amount }) => sum + Number(amount), 0) };
}));
const most = computed(() => Math.max(0, ...days.value.map(({ sum }) => sum)));
const digits = computed(() => digitsFor(props.rows.map(({ amount }) => amount)));
const count = (value) => formatNumber(value, { locale: locale.value });
const on = (n) => `${props.period.month}-${String(n).padStart(2, '0')}`;
/** A day of one call names it with its amount; a day of several says how many, for their sum is no figure of the server. */
const says = ({ n, calls }) => `${formatDate(on(n), locale.value)}: ${calls.length === 1 ? inOneLine([written(calls[0].amount, 'USD', locale.value, digits.value), props.named(calls[0])], locale.value) : tn('workforce.cost.lines.calls', calls.length, { n: count(calls.length) })}`;
const isNear = ({ calls }) => calls.some(({ id }) => near.value.includes(id));
const told = computed(() => days.value.find((day) => day.calls.length > 0 && isNear(day)) ?? null);
const weekday = (n) => daysIn(locale.value, { weekday: 'short', timeZone: 'UTC' }).format(new Date(`${on(n)}T00:00:00Z`));
const isMarked = (n) => n === today.value || [1, 8, 15, 22, 29].includes(n) && Math.abs(n - (today.value ?? -9)) > 2;
const point = (day) => { near.value = day.calls.map(({ id }) => id); };
</script>

<template>
  <div class="calls" :class="{ 'is-pointed': told }" @mouseleave="near = []">
    <ol class="calls__days" :style="{ '--days': last }" :aria-label="t('workforce.cost.lines.days')">
      <li v-for="day in days" :key="day.n" :class="{ 'is-now': day.n === today, 'is-on': day.calls.length > 0 && isNear(day), 'is-ahead': today !== null && day.n > today }" @mouseenter="point(day)">
        <button v-if="day.calls.length > 0" type="button" :aria-label="says(day)" @focus="point(day)" @blur="near = []" @click="point(day)">
          <Stretch v-for="call in day.calls" :key="call.id" :look="call.state === 'charged' ? 'full' : 'open'" hue="coral" :round="6" :style="{ blockSize: `${most > 0 ? (Number(call.amount) / most) * 100 : 0}%` }" />
        </button>
        <span class="calls__foot" aria-hidden="true"><i /></span>
        <small v-if="isMarked(day.n)" aria-hidden="true"><bdi>{{ day.n === today ? t('workforce.cost.limits.today') : `${weekday(day.n)} ${count(day.n)}` }}</bdi></small>
      </li>
    </ol>
    <p class="calls__told">{{ told ? isolateFigures(says(told)) : t('workforce.cost.lines.hatched') }}</p>
  </div>
</template>

<style scoped>
.calls { display: grid; gap: var(--space-3); min-inline-size: 0; }
.calls__days { direction: ltr; display: grid; grid-template-columns: repeat(var(--days), minmax(0, 1fr)); gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.calls__days li { position: relative; display: grid; grid-template-rows: 116px auto 20px; align-items: end; justify-items: stretch; min-inline-size: 0; }
.calls button { grid-row: 1; display: flex; flex-direction: column; justify-content: end; gap: calc(var(--space-1) / 2); block-size: 100%; padding: 0; border: 0; background: none; cursor: pointer; }
.calls button > * { flex: none; min-block-size: 4px; }
.calls__foot { grid-row: 2; display: block; block-size: var(--space-2); padding-block-start: var(--space-1); }
.calls__foot i { display: block; block-size: 4px; border-radius: var(--corner-pill); background: var(--up); }
.is-ahead .calls__foot i { opacity: 0.4; }
.is-now .calls__foot i { background: var(--text); }
.calls small { position: absolute; inset-block-end: 0; inset-inline-start: 50%; translate: -50% 0; direction: inherit; font-size: var(--type-0); white-space: nowrap; color: var(--text-3); }
.calls .is-now small { font-weight: var(--weight-name); color: var(--text); }
.calls li:first-child small { inset-inline-start: 0; translate: none; }
.is-pointed li:not(.is-on) button { opacity: 0.35; }
.calls__told { min-block-size: 1.6em; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
@media (max-width: 640px) { .calls__days { gap: calc(var(--space-1) / 2); } .calls__days li { grid-template-rows: 112px auto 20px; } }
</style>
