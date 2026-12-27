<script setup>
/* The limits that are not measured for this company, each with the reason it is left out. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import PageSection from '../../PageSection.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `{ rule_version_id, title, of, why }` of each, in the reader's language. */
    rows: { type: Array, required: true },
});

const { t } = useI18n();

const columns = computed(() => [
    { key: 'title', label: t('legal.threshold.limitName'), primary: true, prose: true },
    { key: 'why', label: t('legal.threshold.why'), prose: true },
]);
</script>

<template>
  <PageSection v-if="rows.length > 0" :title="t('legal.threshold.leftOut')" framed>
    <DataTable :columns="columns" :rows="rows" row-key="rule_version_id">
      <template #cell-title="{ row }">
        <bdi>{{ row.title }}</bdi>
        <p v-if="row.of" class="of">{{ row.of }}</p>
      </template>
    </DataTable>
  </PageSection>
</template>

<style scoped>
.of { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
