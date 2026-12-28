<script setup>
/* An entry of the group: what it is for, what shows that it is right, and its lines, which come to the same on both sides. */
import { computed } from 'vue';
import AmountCell from './AmountCell.vue';
import DataTable from '../DataTable.vue';
import FactList from '../legal/FactList.vue';
import PageSection from '../PageSection.vue';
import { inLocale } from '../../lib/bilingual.js';
import { said } from '../../lib/consolidation.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ paper: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key, params) => t(`consolidation.entry.${key}`, params);

const facts = computed(() => [
    { key: 'kind', label: word('kind'), value: said(props.paper.kind, locale.value), sentence: true },
    { key: 'reason', label: word('reason'), value: props.paper.reason },
    { key: 'evidence', label: word('evidence'), value: props.paper.evidence },
]);

const columns = computed(() => [
    { key: 'account_code', label: word('code'), mono: true, nowrap: true },
    { key: 'account', label: word('account'), primary: true },
    { key: 'company', label: word('company') },
    { key: 'debit', label: word('debit'), numeric: true },
    { key: 'credit', label: word('credit'), numeric: true },
]);
const rows = computed(() => props.paper.lines.map((line, at) => ({ ...line, id: at })));
const totals = computed(() => ({ debit: props.paper.total, credit: props.paper.total }));
</script>

<template>
  <PageSection :title="word('about')"><FactList :facts="facts" /></PageSection>

  <PageSection :title="word('lines')" framed>
    <DataTable :columns="columns" :rows="rows" :totals="totals" :totals-label="word('total')">
      <template #cell-account="{ row, isTotal }">
        <template v-if="!isTotal">
          <bdi>{{ inLocale(row, 'account_name', locale) }}</bdi>
          <span v-if="row.description" class="aside"><bdi>{{ row.description }}</bdi></span>
        </template>
      </template>
      <template #cell-company="{ row, isTotal }"><bdi v-if="!isTotal">{{ row.company?.name ?? word('wholeGroup') }}</bdi></template>
      <template v-for="side in ['debit', 'credit']" :key="side" #[`cell-${side}`]="{ value }"><AmountCell v-if="value" :metric="value" /></template>
    </DataTable>
  </PageSection>
</template>

<style scoped>
.aside { display: block; font-size: var(--type-0); font-weight: 400; color: var(--text-muted); }
</style>
