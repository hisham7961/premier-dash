<script setup>
/* What the companies come to together, line by line, each line leading to what it was added up from. */
import { computed } from 'vue';
import PageSection from '../PageSection.vue';
import StatementTable from '../StatementTable.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { statementColumns, statementRows } from '../../lib/consolidation.js';
import { useGroup } from '../../composables/useGroup.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ report: { type: Object, required: true } });

const { t, locale } = useI18n();
const { id } = useGroup();

const columns = computed(() => statementColumns(props.report, t));
const rows = computed(() => statementRows(props.report, { company: asWritten(inLocale(props.report.group, 'name', locale.value)), t }));
const partsOf = (line) => (line.id ? { name: 'consolidation.line', params: { group: id.value, report: props.report.id, line: line.id } } : null);
</script>

<template>
  <PageSection :title="t('consolidation.statement.title')" :subtitle="t('consolidation.statement.body')" framed>
    <StatementTable :columns="columns" :rows="rows" :caption="t('consolidation.statement.title')" :document-of="partsOf" />
  </PageSection>
</template>
