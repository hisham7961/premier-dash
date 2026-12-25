<script setup>
/* Two employees of one role, or two versions of one, over the work both did. What cannot be compared says why, and nobody is called the better one. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import SaidLines from '../../strategy/SaidLines.vue';
import { countsOf, measured } from '../../../lib/workforce/quality.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    beside: { type: Object, required: true },
    /** What stands over either column. */
    names: { type: Array, required: true },
});

const { t, tn, locale } = useI18n();
const rows = computed(() => props.beside.this.map((one) => ({ id: one.key, one, this: one, other: props.beside.other.find(({ key }) => key === one.key) ?? null })).filter((row) => measured(row.this, t, locale.value) !== null || (row.other && measured(row.other, t, locale.value) !== null)));
const columns = computed(() => [{ key: 'name', label: t('workforce.quality.measures.measure') }, ...['this', 'other'].map((key, index) => ({ key, label: props.names[index], numeric: true, sentence: true, align: 'end' }))]);
</script>

<template>
  <SaidLines v-if="!beside.comparable" :title="t('workforce.quality.beside.not')" :said="saidIn(beside.why, locale)" />
  <div v-else class="beside">
    <p>{{ isolateFigures(tn('workforce.quality.beside.works', beside.works.length)) }}</p>
    <DataTable v-if="rows.length > 0" :columns="columns" :rows="rows" framed>
      <template #cell-name="{ row }">{{ inLocale(row.one, 'name', locale) }}</template>
      <template v-for="key in ['this', 'other']" :key="key" #[`cell-${key}`]="{ row }">
        <span class="beside__cell"><strong v-if="row[key] && measured(row[key], t, locale)" class="figures">{{ isolateFigures(measured(row[key], t, locale)) }}</strong><span v-else>{{ t('strategy.parts.notKnown') }}</span><small v-if="row[key]?.share">{{ isolateFigures(countsOf(row[key], t, locale)) }}</small></span>
      </template>
    </DataTable>
    <p v-else>{{ t('workforce.quality.beside.nothing') }}</p>
  </div>
</template>

<style scoped>
.beside p { margin: 0 0 8px; font-size: 14px; line-height: 1.7; color: var(--text-muted); }
.beside__cell { display: inline-grid; justify-items: end; }
.beside__cell small { font-size: 12.5px; color: var(--text-muted); }
</style>
