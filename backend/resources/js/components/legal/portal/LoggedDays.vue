<script setup>
/*
 * The lines of a log as dots over their days: over the middle what the adviser did, on orchid, under it what the business did about them, on
 * sky. A dot is a line, or up to as many as the words under the drawing say. A press on a day leads to its lines. Time runs from left to right.
 */
import { computed } from 'vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ day, mine, theirs }`, the counts of the days that hold a line, the latest first. */
    days: { type: Array, required: true },
    label: { type: String, required: true },
});
defineEmits(['choose']);
const { t, tn, locale } = useI18n();

const HIGHEST = 12;
const MOST_DAYS = 62;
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
const each = computed(() => Math.max(1, Math.ceil(Math.max(...props.days.flatMap(({ mine, theirs }) => [mine, theirs])) / HIGHEST)));
const dots = (count) => Math.ceil(count / each.value);
const high = (side) => Math.max(1, ...columns.value.map((one) => dots(one[side])));
const called = ({ day, mine, theirs }) => inOneLine([
    formatDate(day, locale.value),
    mine > 0 && `${t('legal.portal.sides.mine')}: ${tn('legal.portal.logged.lines', mine, { n: n(mine) })}`,
    theirs > 0 && `${t('legal.portal.sides.theirs')}: ${tn('legal.portal.logged.lines', theirs, { n: n(theirs) })}`,
], locale.value);
</script>

<template>
  <div class="logged" role="group" :aria-label="label" :style="{ '--n': columns.length, '--up-to': high('mine'), '--down-to': high('theirs') }">
    <div class="logged__days">
      <template v-for="one in columns" :key="one.day">
        <button v-if="one.mine + one.theirs > 0" type="button" class="day" :aria-label="called(one)" :title="called(one)" @click="$emit('choose', one.day)">
          <span class="day__mine"><i v-for="k in dots(one.mine)" :key="k" /></span>
          <span class="day__theirs"><i v-for="k in dots(one.theirs)" :key="k" /></span>
        </button>
        <span v-else class="day" aria-hidden="true"><span class="day__mine" /><span class="day__theirs" /></span>
      </template>
    </div>
    <p class="logged__ends"><bdi>{{ formatDate(columns[0].day, locale) }}</bdi><span>{{ tn('legal.portal.logged.dot', each, { n: n(each) }) }}</span><bdi v-if="columns.length > 1">{{ formatDate(columns.at(-1).day, locale) }}</bdi></p>
  </div>
</template>

<style scoped>
.logged { container-type: inline-size; direction: ltr; }
.logged__days { --dot: min(var(--space-4), calc(100cqi / var(--n) - var(--space-1))); --pitch: calc(var(--dot) + var(--space-1)); display: grid; grid-template-columns: repeat(var(--n), minmax(0, 1fr)); }
.day { display: grid; grid-template-rows: calc(var(--up-to) * var(--pitch) + var(--space-2)) calc(var(--down-to) * var(--pitch) + var(--space-2)); min-width: 0; padding: 0; border: 0; border-radius: var(--space-2); background: none; font: inherit; color: inherit; }
button.day { cursor: pointer; }
button.day:hover { background: color-mix(in srgb, var(--text) 10%, transparent); }
.day > span { display: flex; flex-direction: column; align-items: center; gap: var(--space-1); padding-block-start: var(--space-2); }
.day .day__mine { flex-direction: column-reverse; padding-block: 0 var(--space-2); border-block-end: 2px solid var(--edge); }
.day i { flex: none; inline-size: var(--dot); block-size: var(--dot); border-radius: var(--corner-pill); background: var(--orchid-hue); }
.day .day__theirs i { background: var(--sky-hue); }
.logged .logged__ends { display: flex; justify-content: space-between; gap: var(--space-3); margin: var(--space-2) 0 0; font-size: var(--type-0); color: var(--text-3); }
</style>
