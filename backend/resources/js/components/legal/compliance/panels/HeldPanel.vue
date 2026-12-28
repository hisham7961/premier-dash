<script setup>
/*
 * What the approved rules ask the business to hold, beside what it holds.
 *
 * A thing that cannot be told is a row of its own kind. It is not counted as held because nobody
 * found it missing, nor as missing because nobody could look.
 */
import { computed } from 'vue';
import DataTable from '../../../DataTable.vue';
import DateDue from '../DateDue.vue';
import PageSection from '../../../PageSection.vue';
import StatusChip from '../../../StatusChip.vue';
import { useI18n } from '../../../../i18n/index.js';
import { recordPlace, requirementPlace, said, toneOf, wordFor } from '../../../../lib/compliance.js';

const props = defineProps({
    module: { type: Object, required: true },
    states: { type: Array, required: true },
    entity: { type: Number, required: true },
    workspace: { type: String, required: true },
});

const { t, locale } = useI18n();

const columns = computed(() => [
    { key: 'label', label: t('legal.compliance.held.what'), primary: true },
    { key: 'state', label: t('legal.compliance.held.state') },
    { key: 'records', label: t('legal.compliance.held.by') },
]);
const rows = computed(() => props.module.required_and_held.map((row, index) => ({ ...row, id: index })));
</script>

<template>
  <PageSection :title="t('legal.compliance.held.title')" :subtitle="t(rows.length > 0 ? 'legal.compliance.held.about' : 'legal.compliance.held.none')" :framed="rows.length > 0">
    <DataTable v-if="rows.length > 0" :columns="columns" :rows="rows">
      <template #cell-label="{ row }">
        <router-link v-if="row.requirement_id" :to="requirementPlace(workspace, module.key, row.requirement_id, entity)" class="what">{{ said(row, locale) }}</router-link>
        <span v-else class="what">{{ said(row, locale) }}</span>
        <span class="where">{{ said(row.jurisdiction, locale, 'name') }}</span>
      </template>
      <template #cell-state="{ row }">
        <StatusChip :tone="row.state === 'unknown' ? 'info' : toneOf(row.state)" :label="wordFor(states, row.state, locale)" />
        <span v-if="said(row, locale, 'because_label')" class="where">{{ said(row, locale, 'because_label') }}</span>
      </template>
      <template #cell-records="{ row }">
        <span v-for="record in row.records" :key="record.id" class="record">
          <span v-if="row.lacking.includes(record.id)" class="record__not">{{ t('legal.compliance.held.notIn') }}</span>
          <router-link :to="recordPlace(workspace, record.module, record.id, entity)" class="record__name"><bdi>{{ said(record, locale) }}</bdi></router-link>
          <DateDue v-if="record.ends_on && !row.lacking.includes(record.id)" :on="record.ends_on" />
        </span>
        <span v-if="row.records.length === 0" class="where">{{ t('legal.compliance.held.nothing') }}</span>
      </template>
    </DataTable>
  </PageSection>
</template>

<style scoped>
.what { font-weight: 500; color: var(--text); text-decoration: none; }
a.what:hover, .record__name:hover { text-decoration: underline; }
.where { display: block; max-width: 28rem; font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
.record { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-2); }
.record__not { font-size: var(--type-1); color: var(--text-muted); }
.record__name { color: var(--text); text-decoration: none; }
</style>
