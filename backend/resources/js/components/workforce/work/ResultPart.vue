<script setup>
/* One part of a result: its known figures large, each beside what it was before, its tables one at a time and without the columns nobody knows, and at its foot what it was read from. */
import { computed, ref } from 'vue';
import DataTable from '../../DataTable.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import Pair from '../../marks/Pair.vue';
import ResultValue from './ResultValue.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import Tile from '../../layout/Tile.vue';
import Untold from '../../ui/Untold.vue';
import { formatDate } from '../../../lib/format.js';
import { comma, inLocale, inOneLine, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { tableOf } from '../../../lib/workforce/resultSays.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';

const props = defineProps({
    title: { type: String, required: true },
    figures: { type: Array, required: true },
    tables: { type: Array, required: true },
    sources: { type: Array, required: true },
    /** `result.unknown`: the words for each reason. */
    reasons: { type: Array, required: true },
});

const { t, locale } = useI18n();
const isInHand = useNarrow('row');
/** How many rows of a table stand open. In a hand each is a block of its own, and three say what the table is about; the rest is one press away, and no press is asked for two more. */
const mostOf = (rows) => (isInHand.value && rows.length > 5 ? 3 : 6);
const word = (key) => t(`workforce.work.result.${key}`);
const kindOf = (kind) => t(`workforce.work.result.sourceKind.${kind}`, {}, '') || word('sourceKind.other');
const drawn = computed(() => props.tables.map((table) => tableOf(table, locale.value, props.reasons, word('estimated'))));
const chosen = ref(null);
const table = computed(() => drawn.value.find(({ id }) => id === chosen.value) ?? drawn.value[0] ?? null);
const choices = computed(() => drawn.value.map(({ id, title }) => ({ value: id, label: isolateFigures(title) })));
/** A figure two pieces of the work ask for is said once where its name, day, amount and what it was before are the same. */
const alike = ({ label, value, currency, unit, estimated, as_of: at, was, said }) => JSON.stringify([label, value, currency, unit, estimated, at, was?.value, was?.currency, was?.as_of, said]);
const shown = computed(() => props.figures.filter((one, at, all) => all.findIndex((other) => alike(other) === alike(one)) === at));
const day = (value) => formatDate(value, locale.value);
/** The day most of them hold for is said once; one of another day keeps its own. */
const ofAll = (days) => (days.length > 1 && days.every((one) => one && one === days[0]) ? days[0] : null);
const usual = computed(() => ofAll(props.figures.map(({ as_of: at }) => at)));
const usualBefore = computed(() => (usual.value ? ofAll(props.figures.filter(({ was }) => was).map(({ was }) => was.as_of)) : null));
const period = computed(() => (usual.value ? isolateFigures(inOneLine([`${word('asOf')} ${day(usual.value)}`, usualBefore.value ? `${word('before').toLocaleLowerCase('en')} ${day(usualBefore.value)}` : null].filter(Boolean), locale.value)) : null));
</script>

<template>
  <Tile :title="title" :period="period" :wide="12">
    <div class="part">
      <slot name="choice" />
      <ul v-if="shown.length > 0" class="part__figures" :style="{ '--row': shown.length > 5 ? Math.ceil(shown.length / 2) : shown.length }">
        <li v-for="one in shown" :key="one.id">
          <span class="part__name">{{ isolateFigures(saidIn(one.label, locale)) }}</span>
          <span class="part__value big"><ResultValue :value="one" /></span>
          <Pair v-if="one.was" :now="one.value" :before="one.was.value" :hue="one.hue" :open="one.estimated" />
          <small v-if="one.was">{{ word('before') }} <ResultValue :value="one.was" /><template v-if="one.was.as_of && !usualBefore">{{ comma(locale) }}</template><span v-if="one.was.as_of && !usualBefore">{{ isolateFigures(day(one.was.as_of)) }}</span></small>
          <small v-if="one.as_of && !usual">{{ isolateFigures(`${word('asOf')} ${day(one.as_of)}`) }}</small>
          <small v-if="one.said">{{ isolateFigures(inLocale(one.said, 'text', locale)) }}</small>
        </li>
      </ul>
      <section v-if="table" class="part__table">
        <SegmentedTabs v-if="choices.length > 1" :model-value="table.id" :options="choices" :aria-label="word('tables')" @update:model-value="chosen = $event" />
        <h3 v-else>{{ isolateFigures(table.title) }}</h3>
        <Untold :groups="table.gone" />
        <DataTable :key="table.id" :columns="table.columns" :rows="table.rows" row-key="__row" :most="mostOf(table.rows)">
          <template v-for="column in table.columns" :key="column.key" #[`cell-${column.key}`]="{ row }"><ResultValue :value="row[column.key]" :kind="column.kind" /></template>
        </DataTable>
      </section>
      <FoldedPart v-if="sources.length > 0" :label="isolateFigures(`${word('sources')} (${sources.length})`)">
        <ul class="part__sources"><li v-for="(one, at) in sources" :key="at"><bdi>{{ inLocale(one, 'title', locale) ?? kindOf(one.kind) }}</bdi><small><span v-if="one.title">{{ kindOf(one.kind) }}</span>{{ ' ' }}<span v-if="one.as_of">{{ isolateFigures(`${word('asOf')} ${day(one.as_of)}`) }}</span></small></li></ul>
      </FoldedPart>
    </div>
  </Tile>
</template>

<style scoped>
.part { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.part__figures, .part__sources { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 236px), 1fr)); gap: var(--space-5) var(--space-6); margin: 0; padding: 0; list-style: none; }
/* Up to five stand in one row and more in two even ones: none is left alone under the others. */
.part__figures { grid-template-columns: repeat(auto-fit, minmax(min(100%, max(200px, calc((100% - (min(var(--row), 6) - 1) * var(--space-6)) / min(var(--row), 6)))), 1fr)); }
.part__figures li { display: grid; gap: var(--space-1); align-content: start; min-width: 0; max-inline-size: 520px; }
.part__name { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.part__value { font-size: var(--type-4); font-weight: var(--weight-figure); overflow-wrap: anywhere; }
.part small { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.part :is(small, .part__value) :deep(.value__how) { display: inline; }
.part__value :deep(.value__how) { margin-inline-start: var(--space-1); font-weight: var(--weight-text); }
.part__table { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); min-width: 0; }
.part__table h3 { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.part__sources { gap: var(--space-3) var(--space-5); font-size: var(--type-1); }
.part__sources li { display: grid; min-width: 0; overflow-wrap: anywhere; }
</style>
