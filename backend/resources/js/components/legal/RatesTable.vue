<script setup>
/*
 * The approved rates that governed a period: which rule states each one, between which dates, and
 * the rule pack it was published in.
 *
 * `applies` is drawn where the server asked each rule whether it holds for this entity. A rule
 * whose question could not be answered is not one that does not apply, and the two are worded
 * apart.
 */
import { computed } from 'vue';
import DataTable from '../DataTable.vue';
import StatusChip from '../StatusChip.vue';
import { useI18n } from '../../i18n/index.js';
import { formatDateRange } from '../../lib/format.js';
import { decimalsOf, formatPercent } from '../../lib/money.js';

const props = defineProps({
    /** `{ key | rule_key, title, title_ar, rate, from, to, pack_version, rule_version_id, applies? }` */
    rates: { type: Array, required: true },
});

const { t, locale } = useI18n();

const TONES = { yes: 'neutral', no: 'neutral', by_payment: 'neutral', unknown: 'warning' };

const columns = computed(() => [
    { key: 'title', label: t('legal.tax.rule'), primary: true },
    { key: 'rate', label: t('legal.tax.rate'), numeric: true },
    { key: 'from', label: t('legal.tax.inForce'), nowrap: true },
    { key: 'pack_version', label: t('legal.tax.packVersion'), nowrap: true },
    ...(props.rates.some((rate) => rate.applies) ? [{ key: 'applies', label: t('legal.tax.applies') }] : []),
]);

const titleOf = (rate) => (locale.value === 'ar' ? (rate.title_ar ?? rate.title) : rate.title);
const percent = (rate) => formatPercent(rate, { locale: locale.value, decimals: decimalsOf(rate, 0) });
</script>

<template>
  <DataTable :columns="columns" :rows="rates" row-key="rule_version_id">
    <template #cell-title="{ row }">
      <bdi>{{ titleOf(row) }}</bdi>
      <code class="key">{{ row.rule_key ?? row.key }}</code>
    </template>
    <template #cell-rate="{ value }">{{ percent(value) }}</template>
    <template #cell-from="{ row }"><span class="figures">{{ formatDateRange(row.from, row.to, locale) }}</span></template>
    <template #cell-applies="{ value }">
      <StatusChip :tone="TONES[value]" :label="t(`legal.tax.appliesTo.${value}`)" />
    </template>
  </DataTable>
</template>

<style scoped>
.key {
    display: block;
    font-family: var(--font-mono);
    font-size: 12px;
    font-weight: 500;
    color: var(--text-muted);
}
</style>
