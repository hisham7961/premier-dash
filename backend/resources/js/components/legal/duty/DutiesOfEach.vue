<script setup>
/*
 * What each company owes, a line each, what is confirmed wrong first.
 *
 * A company nothing was worked out for has no counts and takes no row, because a row of noughts would say that it owes
 * nothing: those are named together beneath, and each still opens. The share is each company's own and no share of all of them is given.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FigureValue from '../../FigureValue.vue';
import NoneIn from '../NoneIn.vue';
import { counted } from '../../../lib/legalDuty.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ id, name, name_ar, planned, confirmed, counts, score }` each. */
    entities: { type: Array, required: true },
    /** The one whose duties are on the page already. */
    picked: { type: Number, default: null },
});
const emit = defineEmits(['open']);

const { t, locale } = useI18n();

const rows = computed(() => [...props.entities]
    .sort((a, b) => b.confirmed - a.confirmed || b.counts.at_risk - a.counts.at_risk || b.counts.unknown - a.counts.unknown)
    .map((one) => {
        const known = (number) => (one.counts.total > 0 ? counted(number) : null);

        return { ...one, isKnown: one.counts.total > 0, confirmed: known(one.confirmed), risky: known(one.counts.at_risk), unknown: known(one.counts.unknown), score: known(1) && one.score };
    }));

const known = computed(() => rows.value.filter((row) => row.isKnown));
const unknown = computed(() => rows.value.filter((row) => !row.isKnown));

const columns = computed(() => [
    { key: 'name', label: t('legal.duty.entity'), primary: true, prose: true },
    { key: 'confirmed', label: t('legal.duty.breaches'), numeric: true },
    { key: 'risky', label: t('legal.status.at_risk'), numeric: true },
    { key: 'unknown', label: t('legal.status.unknown'), numeric: true },
    { key: 'score', label: t('legal.duty.share'), numeric: true },
]);
</script>

<template>
  <DataTable v-if="known.length > 0" :columns="columns" :rows="known">
    <template #cell-name="{ row }">
      <button v-if="row.id !== picked" type="button" class="pick" @click="emit('open', row.id)"><bdi>{{ inLocale(row, 'name', locale) }}</bdi></button>
      <bdi v-else class="picked">{{ inLocale(row, 'name', locale) }}</bdi>
      <span v-if="row.planned" class="under">{{ t('legal.duty.planned') }}</span>
    </template>
    <template #cell-confirmed="{ value }"><FigureValue :metric="value" kind="count" :class="{ bad: value.value > 0 }" /></template>
    <template #cell-risky="{ value }"><FigureValue :metric="value" kind="count" /></template>
    <template #cell-unknown="{ value }"><FigureValue :metric="value" kind="count" /></template>
    <template #cell-score="{ value }"><FigureValue v-if="value" :metric="value" kind="percent" /><span v-else class="under">{{ t('legal.duty.nothingYet') }}</span></template>
  </DataTable>
  <NoneIn :label="`${t('legal.duty.nothingYet')}:`" :rows="unknown.map((row) => ({ key: row.id, name: inLocale(row, 'name', locale), note: row.planned ? t('legal.duty.planned') : null, picks: row.id !== picked }))" @pick="emit('open', $event.key)" />
</template>

<style scoped>
.pick { padding: 0; font: inherit; color: var(--text); text-align: start; text-decoration: underline; text-decoration-color: var(--control); text-underline-offset: 4px; background: none; border: 0; cursor: pointer; }
.pick:hover { text-decoration-color: currentcolor; }
.picked { color: var(--text-3); }
.under { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.bad { color: var(--critical); }
</style>
