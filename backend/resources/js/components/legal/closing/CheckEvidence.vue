<script setup>
/* The records behind one finding: documents in a table, each with what was compared in it, and a setting in words. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FactValue from '../audit/FactValue.vue';
import MoneyText from '../../MoneyText.vue';
import { isolateFigures } from '../../figureText.js';
import { inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ finding: { type: Object, required: true } });

const { t, locale } = useI18n();
const words = (row, key) => inLocale(row, key, locale.value);

const records = computed(() => props.finding.evidence.map((row, id) => ({
    id,
    name: words(row, 'title') ?? row.reference,
    about: words(row, 'detail') ?? words(row, 'note'),
    date: row.date ?? null,
    amount: row.amount ?? row.total ?? row.residual ?? row.difference ?? null,
    currency: row.currency,
    decimals: row.decimals,
    // A value kept for a permission of its own is not in a close, whoever reads it.
    values: (row.values ?? []).filter(({ value }) => value !== null).map((one, key) => ({ ...one, key, said: words(one, 'value') })),
})));
/** A document has a day, and most an amount. A setting has neither. */
const documents = computed(() => records.value.some(({ date }) => date !== null));
const valued = computed(() => records.value.some(({ amount }) => amount !== null));

const columns = computed(() => [
    { key: 'name', label: t('legal.closing.checks.record'), primary: true },
    { key: 'date', label: t('legal.closing.checks.date'), nowrap: true },
    ...(valued.value ? [{ key: 'amount', label: t('legal.closing.checks.amount'), numeric: true }] : []),
]);
</script>

<template>
  <div v-if="records.length > 0" class="evidence">
    <div v-if="documents" class="framed">
      <DataTable :columns="columns" :rows="records">
        <template #cell-name="{ row }">
          <bdi class="mono">{{ row.name }}</bdi>
          <span v-if="row.about" class="about">{{ isolateFigures(row.about) }}</span>
          <dl v-if="row.values.length > 0" class="values">
            <div v-for="one in row.values" :key="one.key">
              <dt>{{ words(one, 'label') }}</dt>
              <dd><FactValue :value="one.said" :kind="one.kind" :currency="one.currency" :decimals="one.decimals" /></dd>
            </div>
          </dl>
        </template>
        <template #cell-date="{ value }"><bdi>{{ formatDate(value, locale) }}</bdi></template>
        <template #cell-amount="{ row }"><MoneyText :value="row.amount" :currency="row.currency" :decimals="row.decimals" /></template>
      </DataTable>
    </div>
    <div v-for="record in documents ? [] : records" :key="record.id">
      <p class="name">{{ record.name }}</p>
      <p v-if="record.about" class="about">{{ isolateFigures(record.about) }}</p>
    </div>
    <p v-if="finding.evidence_capped" class="about">{{ t('legal.closing.checks.capped') }}</p>
  </div>
</template>

<style scoped>
.evidence { display: grid; gap: var(--space-2); margin-block-end: var(--space-3); }
.evidence p { margin: 0; line-height: var(--leading-body); }
.name { font-size: var(--type-1); color: var(--text); }
.about { display: block; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.values { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: var(--space-2) 0 0; font-size: var(--type-1); font-weight: 400; }
.values dt { color: var(--text-muted); }
.values dd { margin: 0; color: var(--text); }
@media (min-width: 641px) {
    .framed { overflow: hidden; border: 1px solid var(--border); border-radius: var(--radius-md); }
}
</style>
