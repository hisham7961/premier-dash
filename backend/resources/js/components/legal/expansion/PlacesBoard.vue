<script setup>
/*
 * The places side by side in one look: how much of what the study asks has an answer in each, whether it can be done there, and what
 * it costs. Teal is allowed, amber hangs on something, coral is refused, and a hatched cell is what nobody has looked up. Costs stand as
 * figures without a scale, because they may hold under different conditions. A pressed answer opens its reasons in the table under it;
 * a pressed gap asks for what is missing where this reader may write it down.
 */
import { computed } from 'vue';
import FigureValue from '../../FigureValue.vue';
import Stretch from '../../marks/Stretch.vue';
import { isolateFigures } from '../../figureText.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { isAnswered, outcomeTone } from '../../../lib/legalExpansion.js';
import { inLanguage } from '../../../lib/legalRisk.js';
import { isAvailable, isRange } from '../../../lib/metric.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `data` of a comparison. */
    comparison: { type: Object, required: true },
    /** `(row) => boolean`: whether this reader may write down an answer on it. */
    writable: { type: Function, default: () => false },
});
const emit = defineEmits(['open', 'record']);
const { t, locale } = useI18n();

const HUES = { positive: 'teal', warning: 'amber', danger: 'coral', neutral: 'graphite' };
const words = (row, key) => inLanguage(locale.value, row?.[key], row?.[`${key}_ar`]);
const count = (n) => formatNumber(n, { locale: locale.value });
const places = computed(() => props.comparison.jurisdictions.filter(({ contributes }) => contributes));
const called = (place) => words(place, 'name');
const labelOf = (row) => words(Object.values(row.cells)[0], 'label');
const figureOf = (cell) => [cell?.figure ?? cell?.breakdown?.total, cell?.native_figure].find((one) => one && (isAvailable(one) || isRange(one))) ?? null;

const known = computed(() => places.value.map((place) => {
    const asked = props.comparison.dimensions.map(({ dimension, cells }) => ({ key: dimension, has: isAnswered(cells[place.id]) }));

    return { place, asked, has: asked.filter(({ has }) => has).length };
}));
/** Each cell is a word on its hue, a figure, or a gap. A subject nobody answered anywhere is named under the comparison. */
const rows = computed(() => props.comparison.dimensions
    .filter(({ group, cells }) => ['eligibility', 'cost'].includes(group)
        && places.value.some(({ id }) => (group === 'cost' ? figureOf(cells[id]) : isAnswered(cells[id]))))
    .sort((a, b) => (a.group === 'cost') - (b.group === 'cost'))
    .map((row) => ({
        row,
        isCost: row.group === 'cost',
        cells: places.value.map((place) => {
            const cell = row.cells[place.id];
            const outcome = cell?.outcome === null ? null : cell?.for_this_study?.outcome;
            const tone = outcome ? HUES[outcomeTone(row.dimension, outcome)] : 'graphite';

            return { place, has: isAnswered(cell), figure: row.group === 'cost' ? figureOf(cell) : null, hue: tone, says: t(outcome ? `legal.expansion.answer.${row.dimension}.${outcome}` : 'legal.expansion.board.stated') };
        }),
    })));
const hasGaps = computed(() => rows.value.some(({ cells }) => cells.some(({ has }) => !has)));
const mayFill = computed(() => rows.value.some(({ row, cells }) => props.writable(row) && cells.some(({ has }) => !has)));
const named = (says, row, place) => inOneLine([says, t('legal.expansion.board.open', { subject: labelOf(row), place: called(place) })], locale.value);
</script>

<template>
  <div class="board">
    <table :style="{ '--places': places.length }">
      <caption class="sr-only">{{ t('legal.expansion.board.caption') }}</caption>
      <thead>
        <tr>
          <td class="board__subject" />
          <th v-for="place in places" :key="place.id" scope="col" class="board__place"><bdi>{{ called(place) }}</bdi></th>
        </tr>
      </thead>
      <tbody>
        <tr>
          <th scope="row" class="board__subject">{{ t('legal.expansion.board.known') }}</th>
          <td v-for="{ place, asked, has } in known" :key="place.id">
            <span class="known">
              <span class="known__bars" aria-hidden="true"><Stretch v-for="one in asked" :key="one.key" :look="one.has ? 'full' : 'unknown'" :round="4" /></span>
              <span>{{ isolateFigures(t('legal.expansion.board.of', { n: count(has), all: count(asked.length) })) }}</span>
            </span>
          </td>
        </tr>
        <tr v-for="{ row, isCost, cells } in rows" :key="row.dimension" :class="{ 'is-cost': isCost }">
          <th scope="row" class="board__subject">{{ labelOf(row) }}</th>
          <td v-for="cell in cells" :key="cell.place.id">
            <button v-if="cell.has" type="button" class="answer" :class="isCost ? 'answer--figure' : `answer--said block--${cell.hue}`" :aria-label="isCost ? null : named(cell.says, row, cell.place)" @click="emit('open', row.dimension)">
              <bdi v-if="isCost" class="answer__place">{{ called(cell.place) }}</bdi>
              <FigureValue v-if="cell.figure" :metric="cell.figure" />
              <template v-else>{{ isCost ? t('legal.expansion.noCost') : cell.says }}</template>
            </button>
            <component
              :is="writable(row) ? 'button' : 'span'" v-else class="answer answer--gap" :type="writable(row) ? 'button' : null"
              :aria-label="writable(row) ? named(t('legal.expansion.record'), row, cell.place) : null" @click="writable(row) && emit('record', { place: cell.place, subject: row.dimension })"
            >
              <Stretch look="unknown" class="answer__gap" /><span class="sr-only">{{ t('legal.expansion.none.not_yet_measured') }}</span>
            </component>
          </td>
        </tr>
      </tbody>
    </table>
    <p v-if="hasGaps" class="board__note">{{ t(mayFill ? 'legal.expansion.board.emptyWrite' : 'legal.expansion.board.empty') }}</p>
  </div>
</template>

<style scoped>
.board { width: 100%; container-type: inline-size; overflow-x: auto; }
table { width: 100%; min-width: calc(8rem + var(--places) * 8rem); border-collapse: separate; border-spacing: var(--space-1); table-layout: fixed; }
th, td { padding: 0; text-align: start; vertical-align: middle; }
.board__subject { width: 24%; padding-inline-end: var(--space-3); font-size: var(--type-1); font-weight: var(--weight-text); line-height: var(--leading-body); color: var(--text-2); }
.board__place { padding: 0 var(--space-3) var(--space-1); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); }
.known { display: grid; gap: var(--space-1); padding: 0 var(--space-3) var(--space-2); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-2); }
.known__bars { display: flex; gap: 2px; block-size: var(--space-4); }
.known__bars > * { flex: 1; min-width: 0; block-size: 100%; }
.answer { position: relative; display: flex; align-items: center; width: 100%; min-height: 44px; padding: var(--space-1) var(--space-3); border: 0; border-radius: var(--corner-inner); background: none; font: inherit; font-size: var(--type-1); line-height: var(--leading-body); text-align: start; color: var(--text); }
button.answer { cursor: pointer; }
button.answer:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; }
.answer--said { font-weight: var(--weight-name); color: var(--on); background: linear-gradient(165deg, var(--fill-a), var(--fill-b)); }
.answer--figure { font-size: var(--type-2); font-weight: var(--weight-name); }
.answer--figure:hover { background: var(--surface-sunken); }
.answer__place { display: none; }
.answer__gap { position: absolute; inset: 0; inline-size: 100%; block-size: 100%; }
.board__note { margin: var(--space-2) 0 0; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-2); }
/* On a phone a subject stands over its answers, and a cost takes a line for each place. */
@container (max-width: 36rem) {
    table { display: block; min-width: 0; }
    thead, tbody { display: grid; gap: var(--space-2); }
    tr { display: grid; grid-template-columns: repeat(var(--places), minmax(0, 1fr)); gap: 0 var(--space-1); }
    thead .board__subject { display: none; }
    .board__subject { grid-column: 1 / -1; width: auto; padding: var(--space-1) 0; }
    .board__place, .known { padding-inline: var(--space-1); }
    .known__bars { gap: 1px; }
    .answer { padding-inline: var(--space-2); }
    .is-cost { grid-template-columns: minmax(0, 1fr); }
    .answer--figure { justify-content: space-between; flex-wrap: wrap; padding-inline: 0; }
    .answer__place { display: inline; font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
    .is-cost td:has(.answer--gap) { display: none; }
}
</style>
