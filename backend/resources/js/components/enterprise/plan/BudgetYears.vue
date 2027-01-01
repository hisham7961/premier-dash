<script setup>
/*
 * The budgets of a company over the years they are for, a lane each on one line of months. A lane is cut into the periods its budget is said
 * in, twelve, four or one. What holds is full, violet for what comes in and coral for what goes out; what nobody approved yet is hatched. The
 * days that are over lie to the left of today, in both languages.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import Stretch from '../../marks/Stretch.vue';
import { formatBucket } from '../../../lib/format.js';
import { today } from '../../../lib/legalRisk.js';
import { usePlanningWords } from '../../../lib/enterprise/planning.js';

const props = defineProps({
    /** `[{ key, name, to, says, isEarned, holds, from: 'YYYY-MM', until: 'YYYY-MM', cells }]`; what it amounts to is the slot `amount`. */
    budgets: { type: Array, required: true },
});
const { word, locale } = usePlanningWords();
const monthOf = (day) => { const [year, month] = day.split('-').map(Number); return year * 12 + month - 1; };
const first = computed(() => Math.min(...props.budgets.map(({ from }) => monthOf(from))));
const last = computed(() => Math.max(...props.budgets.map(({ until }) => monthOf(until))) + 1);
const placeOf = (month) => ((month - first.value) / (last.value - first.value)) * 100;
const now = computed(() => { const day = Number(today().slice(8, 10)); const at = placeOf(monthOf(today()) + (day - 1) / 31); return at >= 0 && at <= 100 ? at : null; });
const lanes = computed(() => props.budgets.map((one) => ({ ...one, start: placeOf(monthOf(one.from)), wide: placeOf(monthOf(one.until) + 1) - placeOf(monthOf(one.from)) })));
/** Where the line begins, where each year does and with which month it ends, unless a name would stand on another one's. */
const LEAST = 14;
const named = (month) => `${Math.floor(month / 12)}-${String((month % 12) + 1).padStart(2, '0')}-01`;
const marks = computed(() => {
    const starts = [first.value, ...Array.from({ length: last.value - first.value }, (_, n) => first.value + n).filter((month) => month % 12 === 0 && month !== first.value)];

    return [
        ...starts.map((month) => ({ at: placeOf(month), day: named(month) })).filter(({ at }, n) => n === 0 || (at >= LEAST && at <= 100 - 2 * LEAST)),
        { at: 100, day: named(last.value - 1) },
    ].filter(({ at }) => now.value === null || Math.abs(at - now.value) > (at === 100 ? 2 * LEAST : LEAST / 2));
});
/** The month a budget begins with and the line has no room to name, today being too close: under it, each where it begins. */
const begins = computed(() => {
    const told = [...marks.value.map(({ day }) => day)], own = [];
    for (const month of [...new Set(props.budgets.map(({ from }) => monthOf(from)))].sort((a, b) => a - b)) {
        const at = placeOf(month), before = own.at(-1);
        if (!told.includes(named(month)) && at <= 100 - LEAST && (!before || at - before.at >= 2 * LEAST)) own.push({ at, day: named(month) });
    }

    return own;
});
</script>

<template>
  <div class="years">
    <ul>
      <li v-for="one in lanes" :key="one.key">
        <div>
          <p class="years__name"><OpenableName v-if="one.to" :to="one.to"><bdi>{{ one.name }}</bdi></OpenableName><bdi v-else>{{ one.name }}</bdi></p>
          <p v-if="one.says" class="years__says">{{ one.says }}</p>
        </div>
        <p class="years__amount"><slot name="amount" :budget="one" /></p>
        <div class="years__line" dir="ltr" aria-hidden="true">
          <i v-if="now !== null" class="years__now" :style="{ insetInlineStart: `${now}%` }" />
          <span :style="{ marginInlineStart: `${one.start}%`, inlineSize: `${one.wide}%` }"><Stretch v-for="n in one.cells" :key="n" :look="one.holds ? 'full' : 'open'" :hue="one.isEarned ? 'violet' : 'coral'" :round="6" /></span>
        </div>
      </li>
    </ul>
    <div class="years__days" dir="ltr" aria-hidden="true">
      <span v-for="mark in marks" :key="mark.day" :class="{ 'is-first': mark.at === 0, 'is-last': mark.at === 100 }" :style="{ insetInlineStart: `${mark.at}%` }"><bdi>{{ formatBucket(mark.day, 'month', locale) }}</bdi></span>
      <strong v-if="now !== null" :class="{ 'is-first': now < 6, 'is-last': now > 94 }" :style="{ insetInlineStart: `${now}%` }">{{ word('today') }}</strong>
    </div>
    <div v-if="begins.length > 0" class="years__days years__begins" dir="ltr" aria-hidden="true">
      <span v-for="mark in begins" :key="mark.day" :class="{ 'is-first': mark.at < 6 }" :style="{ insetInlineStart: `${mark.at}%` }"><bdi>{{ formatBucket(mark.day, 'month', locale) }}</bdi></span>
    </div>
  </div>
</template>

<style scoped>
.years { margin-block-start: var(--space-4); }
.years p { margin: 0; overflow-wrap: anywhere; }
.years ul { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.years li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: end; gap: var(--space-2) var(--space-4); }
.years__name { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.years .years__says { margin-block-start: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.years__amount { font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-tight); text-align: end; }
.years__line { position: relative; grid-column: 1 / -1; background: var(--up); border-radius: var(--corner-mark); }
.years__line > span { display: flex; gap: var(--space-1); block-size: 20px; }
.years__now { position: absolute; z-index: 1; inset-block: calc(-1 * var(--space-1)); inline-size: 2px; margin-inline-start: -1px; background: var(--text); }
.years__days { position: relative; block-size: 20px; margin-block-start: var(--space-3); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-2); }
.years .years__begins { margin-block-start: 0; }
.years__days > * { position: absolute; transform: translateX(-50%); white-space: nowrap; }
.years__days strong { color: var(--text); }
.years__days .is-first { transform: none; }
.years__days .is-last { transform: translateX(-100%); }
@media (max-width: 640px) {
    .years li { grid-template-columns: minmax(0, 1fr); }
    .years__amount { text-align: start; }
}
</style>
