<script setup>
/*
 * Activities and the ways between them as they really were gone: a picture where there is room for one, and every way
 * with its number and how long it waited, the most gone first. A way that was not planned says so in words.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import StatusChip from '../../StatusChip.vue';
import StepGraph from '../../StepGraph.vue';
import ViewFigure from '../ViewFigure.vue';
import WhyMissing from '../WhyMissing.vue';
import { isolate } from '../../figureText.js';
import { formatNumber } from '../../../lib/format.js';
import { layersOf } from '../../../lib/enterprise/layers.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ block: { type: Object, required: true } });
const { t, locale } = useI18n();
const count = (number) => isolate(formatNumber(number, { locale: locale.value }));

const named = computed(() => props.block.activities.map((one) => ({ ...one, name: sentenceOf(one.title, locale.value) })));
const nameOf = (key) => named.value.find((one) => one.key === key)?.name ?? key;
const layers = computed(() => layersOf(named.value, props.block.ways));
const columns = computed(() => layers.value.columns.map((nodes, at) => ({ key: String(at), title: t('enterprise.ground.stepNumber', { n: at + 1 }), nodes })));
const ways = computed(() => [...props.block.ways].sort((one, other) => other.number - one.number)
    .map((way) => ({ ...way, id: `${way.from}>${way.to}`, start: nameOf(way.from), end: nameOf(way.to) })));
/** Every way, thicker the more often it was gone. One that led back runs under the steps, and one nobody planned is broken and amber. */
const drawn = computed(() => [...layers.value.forward, ...layers.value.back.filter(({ from, to }) => from !== to)].map(({ from, to, number, is_planned: planned }) => ({ from, to, weight: number, isAside: planned === false })));
/** What nobody planned is what is looked for here, so it alone wears a word; that all others went as planned is said once, beneath. */
const unplanned = computed(() => ways.value.filter(({ is_planned: planned }) => planned !== true));
const usual = computed(() => {
    if (ways.value.length === 0 || unplanned.value.length === ways.value.length) return null;

    return unplanned.value.length === 0 ? t('enterprise.ground.allAsPlanned') : t('enterprise.ground.othersAsPlanned');
});
</script>

<template>
  <div class="paths">
    <StepGraph v-if="named.length > 1 && !block.isDrawn" :columns="columns" :edges="drawn" :label="sentenceOf(block.title, locale)">
      <template #default="{ node }">
        <div class="activity">
          <span class="activity__name"><bdi>{{ node.name }}</bdi></span>
          <span class="activity__number num">{{ count(node.number) }}</span>
          <span v-if="node.takes" class="activity__takes">{{ t('enterprise.ground.takes') }} <ViewFigure :metric="node.takes" /></span>
        </div>
      </template>
    </StepGraph>
    <DataTable :columns="[
      { key: 'start', label: t('enterprise.ground.way'), primary: true },
      { key: 'number', label: t('enterprise.ground.howOften'), numeric: true },
      { key: 'waits', label: t('enterprise.ground.waits'), numeric: true, sentence: true },
    ]" :rows="[...unplanned, ...ways.filter((one) => !unplanned.includes(one))]" :most="8">
      <template #cell-start="{ row }"><span class="way"><span>{{ t('enterprise.ground.fromTo', { from: row.start, to: row.end }) }}</span>
        <StatusChip v-if="row.is_planned !== true" :tone="row.is_planned === null ? 'neutral' : 'warning'" :label="t(row.is_planned === null ? 'enterprise.ground.planNotKnown' : 'enterprise.ground.notPlanned')" /></span></template>
      <template #cell-number="{ value }">{{ count(value) }}</template>
      <template #cell-waits="{ value }"><ViewFigure :metric="value" /></template>
    </DataTable>
    <p v-if="usual" class="usual">{{ usual }}</p>
    <WhyMissing :figures="[...named.filter(({ takes }) => takes).map(({ name, takes }) => ({ label: name, metric: takes })), ...ways.filter(({ waits }) => waits).map(({ start, end, waits }) => ({ label: t('enterprise.ground.fromTo', { from: start, to: end }), metric: waits }))]" />
  </div>
</template>

<style scoped>
.way { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); }
.usual { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.paths { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.activity { display: grid; gap: 0; padding: var(--space-3) var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); background: var(--up); border-radius: var(--corner-inner); }
.activity__name { font-weight: var(--weight-name); color: var(--text); overflow-wrap: anywhere; }
.activity__number { justify-self: start; font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.activity__takes { color: var(--text-3); }
</style>
