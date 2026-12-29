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
.tried { margin-block-start: auto; }
.tried summary { min-block-size: 44px; align-content: center; font-size: var(--type-1); color: var(--text-2); cursor: pointer; }
.tried p { margin: 0; padding: 0 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.quiet { display: block; font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
</style>
