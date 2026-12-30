<script setup>
/*
 * The lines of a log as dots over their days: over the middle what the adviser did, on orchid, under it what the business did about them, on
 * sky. A dot is a line, or up to as many as the words under the drawing say. A press on a day leads to its lines; where the days stand closer than
 * a finger is wide, a few that follow each other share one press, which leads to the latest of them. Time runs from left to right. One day alone
 * lies along its line, a dot for each, where a single column would stand in an empty piece.
 */
import { computed, ref } from 'vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useRoomFor } from '../../../composables/useRoomFor.js';

const props = defineProps({
    /** `{ day, mine, theirs }`, the counts of the days that hold a line, the latest first. */
    days: { type: Array, required: true },
    label: { type: String, required: true },
});
defineEmits(['choose']);
const { t, tn, locale } = useI18n();

const HIGHEST = 12;
const MOST_DAYS = 62;
/** In rem: what a press is wide at least, where the drawing changes from narrow to wide, and what is there for the days of each. */
const [PRESS, WIDE, NARROWEST] = [2, 40, 17];
const DAY = 86_400_000;
const n = (value) => formatNumber(value, { locale: locale.value });
/** Every day between the first and the last, so that a quiet week is seen as one. Over two months the days with a line alone. */
const columns = computed(() => {
    const held = new Map(props.days.map((one) => [one.day, one]));
    const [last, first] = [props.days[0].day, props.days.at(-1).day].map((day) => Date.parse(`${day}T00:00:00Z`));
    const span = (last - first) / DAY + 1;
    if (span > MOST_DAYS) return [...props.days].reverse();

    return Array.from({ length: span }, (_, at) => { const day = new Date(first + at * DAY).toISOString().slice(0, 10); return held.get(day) ?? { day, mine: 0, theirs: 0 }; });
});
const host = ref(null);
const isNarrow = useRoomFor(host, WIDE);
/** The days that share a press, all of nearly one number, each with those of them that hold a line. */
const presses = computed(() => {
    const all = columns.value, most = Math.max(1, Math.min(all.length, Math.floor((isNarrow.value ? NARROWEST : WIDE) / PRESS)));

    return Array.from({ length: most }, (_, at) => all.slice(Math.round((at * all.length) / most), Math.round(((at + 1) * all.length) / most)))
        .map((days) => ({ key: days[0].day, days, held: days.filter(({ mine, theirs }) => mine + theirs > 0) }));
});
const isOne = computed(() => columns.value.length === 1);
const each = computed(() => isOne.value ? 1 : Math.max(1, Math.ceil(Math.max(...props.days.flatMap(({ mine, theirs }) => [mine, theirs])) / HIGHEST)));
const dots = (count) => Math.ceil(count / each.value);
const high = (side) => Math.max(1, ...columns.value.map((one) => dots(one[side])));
const called = ({ day, mine, theirs }) => inOneLine([
    formatDate(day, locale.value),
    mine > 0 && `${t('legal.portal.sides.mine')}: ${tn('legal.portal.logged.lines', mine, { n: n(mine) })}`,
    theirs > 0 && `${t('legal.portal.sides.theirs')}: ${tn('legal.portal.logged.lines', theirs, { n: n(theirs) })}`,
], locale.value);
</script>

<template>
  <div ref="host" class="logged" :class="{ 'logged--one': isOne }" role="group" :aria-label="label" :style="{ '--n': columns.length, '--up-to': high('mine'), '--down-to': high('theirs') }">
    <div class="logged__days">
      <component
        :is="held.length > 0 ? 'button' : 'span'" v-for="{ key, days: within, held } in presses" :key="key" class="press" :style="{ '--within': within.length }"
        v-bind="held.length > 0 ? { type: 'button', 'aria-label': held.map(called).join('. '), title: held.map(called).join('. ') } : { 'aria-hidden': 'true' }"
        @click="held.length > 0 && $emit('choose', held.at(-1).day)"
      >
        <span v-for="one in within" :key="one.day" class="day">
          <span class="day__mine"><i v-for="k in dots(one.mine)" :key="k" /></span>
          <span class="day__theirs"><i v-for="k in dots(one.theirs)" :key="k" /></span>
        </span>
      </component>
    </div>
    <p class="logged__ends"><bdi>{{ formatDate(columns[0].day, locale) }}</bdi><span>{{ tn('legal.portal.logged.dot', each, { n: n(each) }) }}</span><bdi v-if="columns.length > 1">{{ formatDate(columns.at(-1).day, locale) }}</bdi></p>
  </div>
</template>

<style scoped>
.logged { container-type: inline-size; direction: ltr; }
.logged__days { --dot: min(var(--space-4), calc(100cqi / var(--n) - var(--space-1))); --pitch: calc(var(--dot) + var(--space-1)); display: grid; grid-template-columns: repeat(var(--n), minmax(0, 1fr)); }
.press { grid-column: span var(--within); display: grid; grid-template-columns: repeat(var(--within), minmax(0, 1fr)); min-width: 0; padding: 0; border: 0; border-radius: var(--corner-mark); background: none; font: inherit; color: inherit; }
.day { display: grid; grid-template-rows: calc(var(--up-to) * var(--pitch) + var(--space-2)) calc(var(--down-to) * var(--pitch) + var(--space-2)); min-width: 0; }
button.press { cursor: pointer; }
button.press:hover { background: color-mix(in srgb, var(--text) 10%, transparent); }
.day > span { display: flex; flex-direction: column; align-items: center; gap: var(--space-1); padding-block-start: var(--space-2); }
.day .day__mine { flex-direction: column-reverse; padding-block: 0 var(--space-2); border-block-end: 2px solid var(--edge); }
.day i { flex: none; inline-size: var(--dot); block-size: var(--dot); border-radius: var(--corner-pill); background: var(--orchid-hue); }
.day .day__theirs i { background: var(--sky-hue); }
.logged--one .logged__days { --dot: var(--space-5); }
.logged--one .day { grid-template-rows: auto auto; }
.logged--one .day > span { flex-flow: row wrap; gap: var(--space-2); }
.logged--one .day .day__mine { flex-flow: row wrap-reverse; padding-block-end: var(--space-3); }
.logged--one .day .day__theirs { padding-block-start: var(--space-3); }
.logged--one .day span:empty { min-block-size: var(--space-4); }
.logged .logged__ends { display: flex; justify-content: space-between; gap: var(--space-3); margin: var(--space-2) 0 0; font-size: var(--type-0); color: var(--text-3); }
</style>
