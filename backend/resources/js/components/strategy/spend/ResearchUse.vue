<script setup>
/*
 * What research may take besides money and what it took: by unit, by kind of work and by source. Each part says
 * its first line while it is folded, and the limits stand open once one of them is reached.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import FactList from '../../legal/FactList.vue';
import FigureValue from '../../FigureValue.vue';
import StatusChip from '../../StatusChip.vue';
import WaysOut from '../WaysOut.vue';
import { amountIn } from '../../../lib/strategy/spend.js';
import { basisText } from '../../../lib/metric.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The answer of the page. */
    now: { type: Object, required: true },
});
const { t, locale } = useI18n();

const columnsOf = (part, keys, ends = []) => keys.map((key) => ({ key, label: t(`strategy.spend.${part}.${key}`), ...(ends.includes(key) ? { align: 'end', numeric: true, sentence: part === 'limits' } : {}) }));
const amount = (unit, taken) => amountIn(unit, taken, t, locale.value);
const of = (unit, { taken, most }) => (most === null ? amount(unit, taken) : t('strategy.spend.limits.of', { taken: amount(unit, taken), most: amount(unit, most) }));

const limitColumns = computed(() => columnsOf('limits', ['unit', 'month', 'left', 'day', 'run', 'expected'], ['month', 'left', 'day', 'run', 'expected']));
const limits = computed(() => props.now.units.map(({ unit, month, day, run_most: run, expected }) => ({
    id: unit, unit: t(`strategy.spend.units.${unit}`), month: of(unit, month), left: amount(unit, month.left), day: of(unit, day), run: amount(unit, run),
    isOver: month.left === 0, expected: expected.state === 'unavailable' ? null : amount(unit, expected.value), basis: basisText(expected, t, locale.value),
    why: expected.state === 'unavailable' ? inLocale(expected, 'detail', locale.value) : null,
})));
/** Why nothing is expected yet, or by which method it is, said once beneath the table. */
const method = computed(() => limits.value.find(({ basis }) => basis)?.basis ?? limits.value.find(({ why }) => why)?.why);

const told = computed(() => Object.entries(props.now.told).map(([key, count]) => ({ key, label: t(`strategy.spend.told.${key}`), value: formatNumber(count, { locale: locale.value }) })));

const workColumns = computed(() => columnsOf('work', ['module', 'cost', 'calls', 'tokens', 'pages', 'searches'], ['cost', 'calls', 'tokens', 'pages', 'searches']));
/** What took most of the money first, and of what took none, what read most. */
const byUse = (one, other) => (other.cost?.value ?? 0) - (one.cost?.value ?? 0) || other.pages - one.pages || other.searches - one.searches;
const work = computed(() => props.now.by_module.toSorted(byUse).map((one) => ({
    id: one.module.key, module: inLocale(one.module, 'name', locale.value), cost: one.cost,
    ...Object.fromEntries(['calls', 'tokens', 'pages', 'searches'].map((key) => [key, formatNumber(one[key], { locale: locale.value })])),
})));

function standing({ key, is_on: isOn, is_allowed: isAllowed, rests_seconds: rests }) {
    if (key === 'free') return ['positive', t('strategy.spend.sources.free')];
    if (isOn === false) return ['neutral', t('strategy.spend.sources.off')];
    if (rests) return ['danger', t('strategy.spend.sources.rests', { minutes: Math.ceil(rests / 60) })];

    return isAllowed ? ['positive', t('strategy.spend.sources.allowed')] : ['neutral', t('strategy.spend.sources.notAllowed')];
}
const sourceColumns = computed(() => columnsOf('sources', ['name', 'state', 'cost', 'calls', 'last', 'failures'], ['cost', 'calls', 'failures']));
const sources = computed(() => props.now.sources.map((one) => {
    const [tone, state] = standing(one);

    return {
        id: one.key, name: inLocale(one, 'name', locale.value), tone, state, cost: one.cost, calls: formatNumber(one.calls, { locale: locale.value }),
        last: one.last_used_on && formatDate(one.last_used_on, locale.value), failures: one.failures === null ? null : formatNumber(one.failures, { locale: locale.value }),
    };
}));
</script>

<template>
  <div class="uses">
  <FoldedPart :label="t('strategy.spend.limits.title')" :says="limits.length > 0 ? `${limits[0].unit}: ${limits[0].month}` : ''" :open="limits.some(({ isOver }) => isOver)">
    <p class="note note--first">{{ t('strategy.spend.limits.note') }}</p>
    <DataTable framed :columns="limitColumns" :rows="limits" state="ready">
      <template #cell-left="{ row }"><span :class="{ over: row.isOver }">{{ row.left }}</span></template>
    </DataTable>
    <p v-if="method" class="note">{{ method }}</p>
  </FoldedPart>
  <FoldedPart :label="t('strategy.spend.told.title')" :says="told.length > 0 ? `${told.at(-1).label}: ${told.at(-1).value}` : ''"><FactList :facts="told" /></FoldedPart>

  <FoldedPart :label="t('strategy.spend.work.title')" :says="work[0]?.module ?? t('strategy.spend.work.none')">
    <DataTable framed :columns="workColumns" :rows="work" :most="4" :state="work.length === 0 ? 'empty' : 'ready'" :empty-text="t('strategy.spend.work.none')">
      <template #cell-cost="{ row }"><FigureValue :metric="row.cost" /></template>
    </DataTable>
  </FoldedPart>

  <FoldedPart :label="t('strategy.spend.sources.title')" :says="t('strategy.spend.sources.note')">
    <DataTable framed :columns="sourceColumns" :rows="sources" state="ready">
      <template #cell-name="{ row }"><bdi>{{ row.name }}</bdi></template>
      <template #cell-state="{ row }"><StatusChip :tone="row.tone" :label="row.state" /></template>
      <template #cell-cost="{ row }"><FigureValue v-if="row.cost" :metric="row.cost" /></template>
    </DataTable>
    <div class="ways"><WaysOut :ways="now.ways" /></div>
  </FoldedPart>
  </div>
</template>

<style scoped>
.over { color: var(--danger); font-weight: 500; }
.uses { display: grid; gap: var(--space-2); }
.ways { padding: var(--space-1) var(--space-4); border-block-start: 1px solid var(--border); }
.note { margin: 0; padding: var(--space-3) 0; border-block-start: 1px solid var(--border); color: var(--text-muted); font-size: var(--type-1); line-height: var(--leading-body); }
.note--first { padding: 0 0 var(--space-3); border: 0; }
</style>
