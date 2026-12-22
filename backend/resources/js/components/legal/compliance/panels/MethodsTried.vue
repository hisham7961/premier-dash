<script setup>
/*
 * How an estimate was chosen: every method tried, how wrong each was on months it had not seen, or
 * why it could not be tried.
 */
import { computed } from 'vue';
import DataTable from '../../../DataTable.vue';
import MoneyText from '../../../MoneyText.vue';
import { useI18n } from '../../../../i18n/index.js';
import { said } from '../../../../lib/compliance.js';

const props = defineProps({ metric: { type: Object, required: true } });

const { t, locale } = useI18n();

const used = (one) => one.method === props.metric.meta.method;
const tried = computed(() => (props.metric.meta?.methods_considered ?? [])
    .map((one) => ({ ...one, id: one.method }))
    .sort((one, other) => used(other) - used(one)));
const columns = computed(() => [
    { key: 'label', label: t('outlook.method'), primary: true },
    { key: 'mae', label: t('outlook.mae'), numeric: true },
]);
</script>

<template>
  <details v-if="tried.length > 0" class="tried">
    <summary>{{ t('outlook.considered') }}</summary>
    <p>{{ t('outlook.consideredNote') }}</p>
    <DataTable :columns="columns" :rows="tried">
      <template #cell-label="{ row }">
        {{ said(row, locale, 'label') }}
        <span v-if="used(row)" class="quiet">{{ t('legal.compliance.cost.methodUsed') }}</span>
        <span v-if="row.accuracy.mae === null" class="quiet">{{ said(row.accuracy, locale, 'reason') }}</span>
      </template>
      <template #cell-mae="{ row }"><MoneyText v-if="row.accuracy.mae !== null" :value="row.accuracy.mae" :currency="metric.currency" :decimals="metric.decimals" /></template>
    </DataTable>
  </details>
</template>

<style scoped>
.tried { overflow: hidden; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.tried summary { padding: 12px 16px; font-size: 13.5px; color: var(--text-muted); cursor: pointer; }
.tried p { margin: 0; padding: 0 16px 12px; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
.quiet { display: block; font-size: 13px; font-weight: 450; color: var(--text-muted); }
</style>
