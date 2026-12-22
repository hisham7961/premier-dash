<script setup>
/* The figures a check set side by side, a row to each month, as the server labels them. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FactValue from './FactValue.vue';
import PageSection from '../../PageSection.vue';
import { inLanguage } from '../../../lib/legalAudit.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ title, title_ar, currency, currency_decimals, columns: [{ key, label, label_ar, kind }], rows }` */
    table: { type: Object, required: true },
});

const { locale } = useI18n();
const FIGURES = ['money', 'quantity', 'count'];

const columns = computed(() => props.table.columns.map((column, index) => ({
    key: column.key,
    kind: column.kind,
    label: inLanguage(locale.value, column.label, column.label_ar),
    numeric: FIGURES.includes(column.kind),
    primary: index === 0,
})));
const rows = computed(() => props.table.rows.map((row, id) => ({ ...row, id })));
</script>

<template>
  <PageSection class="figures" :title="inLanguage(locale, table.title, table.title_ar)" framed>
    <DataTable :columns="columns" :rows="rows">
      <template v-for="column in columns" :key="column.key" #[`cell-${column.key}`]="{ value }">
        <FactValue :value="value" :kind="column.kind" :currency="table.currency" :decimals="table.currency_decimals" />
      </template>
    </DataTable>
  </PageSection>
</template>
