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
</script>

<template>
  <div class="paths">
    <StepGraph v-if="named.length > 1" :columns="columns" :edges="layers.forward.map(({ from, to }) => [from, to])" :label="sentenceOf(block.title, locale)">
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
      { key: 'is_planned', label: t('enterprise.ground.planned') },
    ]" :rows="ways" :most="8">
      <template #cell-start="{ row }">{{ t('enterprise.ground.fromTo', { from: row.start, to: row.end }) }}</template>
      <template #cell-number="{ value }">{{ count(value) }}</template>
      <template #cell-waits="{ value }"><ViewFigure :metric="value" /></template>
      <template #cell-is_planned="{ value }">
        <span v-if="value === null">{{ t('enterprise.ground.notKnown') }}</span>
        <StatusChip v-else :tone="value ? 'neutral' : 'warning'" :label="t(value ? 'enterprise.ground.asPlanned' : 'enterprise.ground.notPlanned')" />
      </template>
    </DataTable>
    <WhyMissing :figures="[...named.filter(({ takes }) => takes).map(({ name, takes }) => ({ label: name, metric: takes })), ...ways.filter(({ waits }) => waits).map(({ start, end, waits }) => ({ label: t('enterprise.ground.fromTo', { from: start, to: end }), metric: waits }))]" />
  </div>
</template>

<style scoped>
.paths { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); padding: var(--space-4) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.activity { display: grid; gap: 0; padding: var(--space-3) var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); background: var(--surface-raised); border: 1px solid var(--border-strong); border-radius: var(--radius-md); }
.activity__name { font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.activity__number { justify-self: start; font-size: var(--type-2); font-weight: 500; color: var(--text); }
.activity__takes { color: var(--text-muted); }
</style>
