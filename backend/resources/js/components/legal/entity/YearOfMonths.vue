<script setup>
/*
 * A year of a company's books as twelve months on one strip: how each stands is seen at once, what that means and how many stand so
 * is said once under them, and the one that is pressed opens beneath. A month nobody has said anything of has an open edge, for it is not nought.
 *
 *     <YearOfMonths v-slot="{ row }" :rows="rows" @opened="…"> … </YearOfMonths>
 */
import { computed, ref, useId } from 'vue';
import StatusChip from '../../StatusChip.vue';
import Stretch from '../../marks/Stretch.vue';
import { formatMonthOfYear, formatNumber } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ key: 'YYYY-MM', name, about?, state, tone, mark? }`, in any order. `mark` is `{ look, hue }` where two states of one tone are two things. */
    rows: { type: Array, required: true },
    /** The latest month that is not in order stands open, where what is wrong with it is what the page is asked. */
    wrongFirst: { type: Boolean, default: false },
});
const emit = defineEmits(['opened']);

const { locale } = useI18n();
const within = useId();
const chosen = ref(props.wrongFirst ? [...props.rows].sort((a, b) => b.key.localeCompare(a.key)).find(({ tone }) => ['warning', 'danger'].includes(tone))?.key ?? null : null);
if (chosen.value) emit('opened', props.rows.find(({ key }) => key === chosen.value));
const LOOKS = { positive: { look: 'full', hue: 'teal' }, neutral: { look: 'full', hue: 'sky' }, info: { look: 'open', hue: 'sky' }, warning: { look: 'empty', hue: 'amber' }, danger: { look: 'full', hue: 'coral' } };
const months = computed(() => [...props.rows].sort((a, b) => a.key.localeCompare(b.key)).map((row) => ({ ...row, ...row.mark ?? LOOKS[row.tone] ?? LOOKS.neutral })));
/** What the marks mean, each once with how many months stand so, in the order in which they come. */
const told = computed(() => [...new Set(months.value.map(({ state }) => state))].map((state) => {
    const some = months.value.filter((row) => row.state === state);

    return { state, look: some[0].look, hue: some[0].hue, n: formatNumber(some.length, { locale: locale.value }) };
}));
const open = computed(() => props.rows.find(({ key }) => key === chosen.value) ?? null);

function press(row) {
    chosen.value = chosen.value === row.key ? null : row.key;
    if (chosen.value) emit('opened', row);
}
</script>

<template>
  <ul class="year">
    <li v-for="row in months" :key="row.key">
      <button type="button" class="month" :aria-expanded="chosen === row.key ? 'true' : 'false'" :aria-controls="within" :aria-label="inOneLine([`${formatMonthOfYear(`${row.key}-01`, locale)} ${row.key.slice(0, 4)}`, row.state], locale)" @click="press(row)">
        <Stretch class="month__mark" :look="row.look" :hue="row.hue" :round="6" />
        <span class="month__name">{{ formatMonthOfYear(`${row.key}-01`, locale) }}</span>
      </button>
    </li>
  </ul>
  <p class="told"><span v-for="one in told" :key="one.state"><Stretch class="told__mark" :look="one.look" :hue="one.hue" :round="4" />{{ one.state }} <b>{{ one.n }}</b></span></p>
  <div :id="within" class="within">
    <template v-if="open">
      <p class="within__head"><b>{{ open.name }}</b><StatusChip :tone="open.tone" :label="open.state" /></p>
      <p v-if="open.about" class="within__about">{{ isolateFigures(open.about) }}</p>
      <slot :key="open.key" :row="open" />
    </template>
  </div>
</template>

<style scoped>
/* Time runs from left to right in both languages. */
.year { direction: ltr; display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
@container (min-width: 30rem) { .year { grid-template-columns: repeat(12, minmax(0, 1fr)); } }
.month { display: grid; gap: var(--space-1); justify-items: center; inline-size: 100%; padding: 0; border: 0; background: none; color: var(--text-2); font: inherit; cursor: pointer; }
.month__mark { block-size: 36px; }
.month__name { padding-inline: var(--space-1); border-radius: var(--corner-pill); font-size: var(--type-0); line-height: var(--leading-body); white-space: nowrap; }
.month:hover .month__name { background: var(--up); color: var(--text); }
.month:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; border-radius: var(--corner-mark); }
.month[aria-expanded='true'] .month__name { background: var(--bone); color: var(--on-bone); font-weight: var(--weight-word); }
.told { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.told span { display: inline-flex; align-items: center; gap: var(--space-2); }
.told__mark { flex: none; inline-size: 20px; block-size: 12px; }
.told b { font-weight: var(--weight-name); color: var(--text); }
.within:not(:empty) { margin-block-start: var(--space-4); padding-block-start: var(--space-4); border-block-start: 1px solid var(--line); }
.within__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2); margin: 0; font-size: var(--type-3); }
.within__head b { font-weight: var(--weight-name); }
.within__about { margin: var(--space-1) 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
