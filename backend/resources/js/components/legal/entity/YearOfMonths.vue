<script setup>
/*
 * A year of a company's books as twelve months on one piece: how each stands is seen at once, and the one that is pressed opens
 * beneath them. A month nobody has said anything of has an open edge, for it is not nought.
 *
 *     <YearOfMonths v-slot="{ row }" :rows="rows" @opened="…"> … </YearOfMonths>
 */
import { computed, ref, useId } from 'vue';
import StatusChip from '../../StatusChip.vue';
import Stretch from '../../marks/Stretch.vue';
import { isolateFigures } from '../../figureText.js';

const props = defineProps({
    /** `{ key: 'YYYY-MM', name, about?, state, tone }`, in any order. */
    rows: { type: Array, required: true },
    /** The latest month that is not in order stands open, where what is wrong with it is what the page is asked. */
    wrongFirst: { type: Boolean, default: false },
});
const emit = defineEmits(['opened']);

const within = useId();
const chosen = ref(props.wrongFirst ? [...props.rows].sort((a, b) => b.key.localeCompare(a.key)).find(({ tone }) => ['warning', 'danger'].includes(tone))?.key ?? null : null);
if (chosen.value) emit('opened', props.rows.find(({ key }) => key === chosen.value));
const LOOKS = { positive: { look: 'full', hue: 'teal' }, neutral: { look: 'full', hue: 'sky' }, info: { look: 'open', hue: 'sky' }, warning: { look: 'empty', hue: 'amber' }, danger: { look: 'full', hue: 'coral' } };
const months = computed(() => [...props.rows].sort((a, b) => a.key.localeCompare(b.key)).map((row) => ({ ...row, ...LOOKS[row.tone] ?? LOOKS.neutral })));
const open = computed(() => props.rows.find(({ key }) => key === chosen.value) ?? null);

function press(row) {
    chosen.value = chosen.value === row.key ? null : row.key;
    if (chosen.value) emit('opened', row);
}
</script>

<template>
  <ul class="year">
    <li v-for="row in months" :key="row.key">
      <button type="button" class="month" :aria-expanded="chosen === row.key ? 'true' : 'false'" :aria-controls="within" @click="press(row)">
        <span class="month__name">{{ row.name }}</span>
        <Stretch class="month__mark" :look="row.look" :hue="row.hue" :round="4" />
        <span class="month__state">{{ row.state }}</span>
      </button>
    </li>
  </ul>
  <div :id="within" class="within">
    <template v-if="open">
      <p class="within__head"><b>{{ open.name }}</b><StatusChip :tone="open.tone" :label="open.state" /></p>
      <p v-if="open.about" class="within__about">{{ isolateFigures(open.about) }}</p>
      <slot :key="open.key" :row="open" />
    </template>
  </div>
</template>

<style scoped>
.year { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
@container (min-width: 30rem) { .year { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
@container (min-width: 52rem) { .year { grid-template-columns: repeat(6, minmax(0, 1fr)); } }
.month { display: grid; align-content: start; gap: var(--space-2); inline-size: 100%; block-size: 100%; min-block-size: 88px; padding: var(--space-3); border: 0; border-radius: var(--corner-inner); background: var(--control); color: var(--text); font: inherit; text-align: start; cursor: pointer; }
.month:hover { background: var(--up); }
.month:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; }
.month[aria-expanded='true'] { background: var(--bone); color: var(--on-bone); }
.month__name { font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-head); }
.month__mark { block-size: 10px; }
.month__state { font-size: var(--type-0); line-height: var(--leading-head); color: var(--text-2); }
.month[aria-expanded='true'] .month__state { color: inherit; }
.within:not(:empty) { margin-block-start: var(--space-4); padding-block-start: var(--space-4); border-block-start: 1px solid var(--line); }
.within__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2); margin: 0; font-size: var(--type-3); }
.within__head b { font-weight: var(--weight-name); }
.within__about { margin: var(--space-1) 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
