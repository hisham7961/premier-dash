<script setup>
/*
 * A grid of a few steps each way, such as how likely against how grave, and beside it the rows it is drawn of, the one that
 * weighs most first. A cell says how many stand in it and leaves only those among the rows. `#acts="{ row }"` as in `RowList`.
 *
 * The shade only repeats where a cell stands. A cell with nothing in it stays blank: a nought would say
 * that somebody looked and found nothing.
 */
import { computed, ref, useId } from 'vue';
import RowList from '../legal/RowList.vue';
import UiButton from '../UiButton.vue';
import { formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** Rows as `RowList` takes them, with `across` and `up`: the steps counted from nought, the lowest. One without a place stands in the rows alone. */
    entries: { type: Array, required: true },
    /** What the axes stand for. */
    across: { type: String, required: true },
    up: { type: String, required: true },
    /** What the steps are called, from the lowest. Five each way fit a phone. */
    acrossSteps: { type: Array, required: true },
    upSteps: { type: Array, required: true },
});

const { t, locale } = useI18n();
const chosen = ref(null);
const caption = useId();

const word = (key, values) => t(`strategy.parts.chart.${key}`, values);
const count = (number) => formatNumber(number, { locale: locale.value });
const placeOf = (up, across) => ({ up: props.upSteps[up], across: props.acrossSteps[across] });
const weightOf = (one) => (one.up ?? -1) + (one.across ?? -1);
const isIn = (cell) => (one) => one.up === cell.up && one.across === cell.across;

const lines = computed(() => props.upSteps.map((label, up) => ({
    label,
    up,
    cells: props.acrossSteps.map((step, across) => {
        const weight = (up + across) / Math.max(props.upSteps.length + props.acrossSteps.length - 2, 1);

        return { up, across, held: props.entries.filter(isIn({ up, across })).length, shade: weight > 0.8 ? 2 : weight > 0.6 ? 1 : 0 };
    }),
})).reverse());

const isChosen = (cell) => chosen.value !== null && isIn(chosen.value)(cell);
const choose = ({ up, across }) => { chosen.value = isChosen({ up, across }) ? null : { up, across }; };
const listed = computed(() => props.entries.filter((one) => chosen.value === null || isIn(chosen.value)(one))
    .sort((one, other) => weightOf(other) - weightOf(one)));
</script>

<template>
  <div class="steps">
    <div class="steps__drawn">
      <p :id="caption" class="steps__up">{{ up }}</p>
      <table class="steps__grid" :aria-label="word('cell', { up, across })">
        <colgroup><col class="steps__names"><col v-for="step in acrossSteps" :key="step"></colgroup>
        <thead class="sr-only">
          <tr><td /><th v-for="step in acrossSteps" :key="step" scope="col">{{ step }}</th></tr>
        </thead>
        <tbody>
          <tr v-for="line in lines" :key="line.up">
            <th scope="row">{{ line.label }}</th>
            <td v-for="cell in line.cells" :key="cell.across" :class="`shade--${cell.shade}`">
              <button v-if="cell.held > 0" type="button" class="num" :aria-pressed="isChosen(cell)" :aria-label="word('cellSays', { ...placeOf(cell.up, cell.across), count: count(cell.held) })" @click="choose(cell)">{{ count(cell.held) }}</button>
            </td>
          </tr>
        </tbody>
        <tfoot aria-hidden="true">
          <tr><td /><td v-for="step in acrossSteps" :key="step">{{ step }}</td></tr>
          <tr><td /><td :colspan="acrossSteps.length" class="steps__across">{{ across }}</td></tr>
        </tfoot>
      </table>
    </div>
    <div class="steps__rows">
      <div v-if="chosen" class="steps__chosen">
        <p role="status">{{ word('cell', placeOf(chosen.up, chosen.across)) }}</p>
        <UiButton size="sm" @click="chosen = null">{{ word('showAll') }}</UiButton>
      </div>
      <RowList :rows="listed"><template v-if="$slots.acts" #acts="{ row }"><slot name="acts" :row="row" /></template></RowList>
    </div>
  </div>
</template>

<style scoped>
.steps { container-type: inline-size; }
.steps__drawn, .steps__rows { display: grid; grid-template-columns: minmax(0, 1fr); align-content: start; gap: var(--space-2); }
.steps__rows { margin-block-start: var(--space-3); }
.steps__up { margin: 0; font-size: var(--type-1); font-weight: 500; color: var(--text-3); }
.steps__grid { width: 100%; table-layout: fixed; border-collapse: separate; border-spacing: 3px; font-size: var(--type-1); color: var(--text-3); }
.steps__grid tbody th { padding-inline-end: var(--space-2); font-weight: 500; text-align: start; color: var(--text); overflow-wrap: break-word; }
.steps__grid tbody td { height: 48px; padding: 0; border-radius: var(--corner-inner); }
.steps__grid tfoot td { padding: var(--space-1); line-height: var(--leading-head); text-align: center; vertical-align: top; }
.steps__grid tfoot .steps__across { font-weight: 500; }
.steps__names { width: 6.5rem; }
.shade--0 { background: var(--up); }
.shade--1 { background: color-mix(in srgb, var(--amber-hue) 45%, var(--control)); }
.shade--2 { background: color-mix(in srgb, var(--coral-hue) 55%, var(--control)); }
.steps__grid button { width: 100%; text-align: center; height: 100%; min-height: 48px; font: inherit; font-size: var(--type-3); font-weight: 500; color: var(--text); background: none; border: 2px solid transparent; border-radius: var(--corner-inner); cursor: pointer; }
.steps__grid button:hover { border-color: var(--text-3); }
.steps__grid button[aria-pressed='true'] { border-color: var(--text); }
.steps__grid button:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; }
.steps__chosen { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.steps__chosen p { margin: 0; font-size: var(--type-1); font-weight: 500; color: var(--text); }
@container (min-width: 52rem) {
    .steps__drawn { float: inline-start; inline-size: 26rem; margin-inline-end: var(--space-6); }
    .steps__rows { margin: 0; }
    .steps::after { content: ''; display: block; clear: both; }
}
@media (max-width: 480px) {
    .steps__grid { border-spacing: 2px; font-size: var(--type-0); }
    .steps__names { width: 4.25rem; }
    .steps__grid tbody th { padding: 0; padding-inline-end: var(--space-1); }
}
</style>
