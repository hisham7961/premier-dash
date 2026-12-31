<script setup>
/*
 * The last days of the adviser beside each other: a column a day, a light in it for each piece of work, by how it ended. A day is
 * pressed and opens below. Time runs from left to right, and the lights are told under them with the counts of the open day.
 */
import { computed } from 'vue';
import { countsOf, WORK_HUES } from '../../../lib/strategy/officer.js';
import { formatDate, formatMonthOfYear, formatNumber } from '../../../lib/format.js';
import { calledBy, inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The days as the server lists them, the last one first. */
    runs: { type: Array, required: true },
    /** The address a day opens at: `(id) => address`. */
    at: { type: Function, required: true },
    chosen: { type: Number, default: null },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.cso.officer.days.${key}`, values);
const n = (value) => formatNumber(value, { locale: locale.value });

const days = computed(() => props.runs.map((run) => {
    const counts = countsOf(run.steps_by_state), day = formatDate(run.on_day, locale.value);
    const lights = [...counts].reverse().flatMap(({ state, many }) => Array.from({ length: many }, () => WORK_HUES[state]));

    return {
        id: run.id, counts, lights, day, short: n(Number(run.on_day.slice(8, 10))), month: run.on_day.slice(0, 7), on: run.on_day,
        says: `${day}: ${inOneLine(counts.map(({ state, many }) => word(`counts.${state}`, { n: n(many) })), locale.value)}`,
    };
}).reverse().map((one, place, all) => ({ ...one, month: place === 0 || all[place - 1].month !== one.month ? formatMonthOfYear(one.on, locale.value) : null })));
/** The most of one day, so that the tallest column fills the drawing and a light has one size in all of them. */
const most = computed(() => Math.max(8, ...days.value.map(({ lights }) => lights.length)));
const open = computed(() => days.value.find(({ id }) => id === props.chosen) ?? days.value.at(-1) ?? null);
</script>

<template>
  <figure v-if="open" class="lights" :style="{ '--most': most }">
    <ol class="lights__days" dir="ltr">
      <li v-for="one in days" :key="one.id">
        <router-link class="lights__day" :to="at(one.id)" :aria-current="one.id === open.id ? 'true' : null" :aria-label="calledBy([one.short, one.month].filter(Boolean).join(' '), one.says)" :title="one.says">
          <span class="lights__pile" aria-hidden="true"><i v-for="(hue, place) in one.lights" :key="place" :class="`is-${hue}`" /></span>
          <b class="num">{{ one.short }}</b>{{ ' ' }}<small>{{ one.month ?? '\u00a0' }}</small>
        </router-link>
      </li>
    </ol>
    <figcaption>
      <strong>{{ open.day }}</strong>
      <span v-for="one in open.counts" :key="one.state"><i :class="`is-${WORK_HUES[one.state]}`" aria-hidden="true" />{{ isolateFigures(word(`counts.${one.state}`, { n: n(one.many) })) }}</span>
    </figcaption>
  </figure>
</template>

<style scoped>
.lights { display: grid; grid-template-rows: minmax(0, 1fr) auto; gap: var(--space-3); min-width: 0; margin: 0; }
.lights__days { display: grid; grid-auto-flow: column; grid-auto-columns: minmax(0, 3.5rem); justify-content: space-between; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.lights__day { display: grid; grid-template-rows: minmax(0, 1fr) auto auto; justify-items: center; gap: var(--space-1); block-size: 100%; min-block-size: 200px; padding: var(--space-2) var(--space-1) var(--space-1); border-radius: var(--corner-inner); color: var(--text-3); font-size: var(--type-1); text-decoration: none; }
.lights__day:hover { background: var(--control); color: var(--text); }
.lights__day[aria-current] { background: var(--control); color: var(--text); }
.lights__day small { font-size: var(--type-0); white-space: nowrap; }
@media (max-width: 640px) { .lights__day small { display: none; } }
.lights__day b { font-weight: var(--weight-name); }
.lights__pile { display: flex; flex-direction: column; justify-content: flex-end; gap: var(--space-1); inline-size: 100%; max-inline-size: 2.25rem; }
.lights__pile i { flex: 0 1 calc(100% / var(--most)); min-block-size: 3px; max-block-size: 14px; border-radius: var(--corner-mark); }
.lights figcaption { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.lights figcaption strong { color: var(--text); font-weight: var(--weight-name); }
.lights figcaption span { display: inline-flex; align-items: center; gap: var(--space-2); }
.lights figcaption i { flex: none; inline-size: 12px; block-size: 12px; border-radius: var(--corner-mark); }
.is-lime { background: var(--lime-hue); }
.is-teal { background: linear-gradient(180deg, var(--teal-a), var(--teal-b)); }
.is-coral { background: linear-gradient(180deg, var(--coral-a), var(--coral-b)); }
.is-amber { background: linear-gradient(180deg, var(--amber-a), var(--amber-b)); }
.is-azure { background: linear-gradient(180deg, var(--azure-a), var(--azure-b)); }
.is-rest { background: var(--rest-lit); }
.is-hollow { box-shadow: inset 0 0 0 1.5px var(--rest-lit); }
.is-none { background: repeating-linear-gradient(135deg, var(--hatch) 0 1.5px, transparent 1.5px 4px); box-shadow: inset 0 0 0 1px var(--hatch); }
</style>
