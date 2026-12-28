<script setup>
/* Who has what to do about a report of harm, a recall or a market's file, and by when. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import HandOn from '../work/HandOn.vue';
import NothingYet from '../NothingYet.vue';
import PageSection from '../../PageSection.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    title: { type: String, required: true },
    tasks: { type: Array, required: true },
    mayWrite: { type: Boolean, default: false },
    opening: { type: Boolean, default: false },
});
defineEmits(['add', 'done']);

const { t, locale } = useI18n();
const columns = computed(() => [
    { key: 'title', label: t('legal.products.recalls.task'), primary: true, prose: true },
    { key: 'responsible', label: t('legal.products.recalls.responsible') },
    { key: 'target_on', label: t('legal.products.recalls.dueOn'), nowrap: true },
    { key: 'state', label: t('legal.shared.status') },
]);
const TONES = { done: 'positive', blocked: 'warning', cancelled: 'neutral' };
</script>

<template>
  <PageSection :title="title" :framed="tasks.length > 0">
    <template v-if="mayWrite" #actions>
      <UiButton size="sm" :loading="opening" @click="$emit('add')">{{ t('legal.products.recalls.addTask') }}</UiButton>
    </template>
    <NothingYet v-if="tasks.length === 0" :text="t('legal.products.recalls.workNone')" />
    <DataTable v-else :columns="columns" :rows="tasks">
      <template #cell-title="{ row }">
        <template v-if="row.words_withheld">{{ t('legal.products.follows.taskWithheld') }}</template>
        <bdi v-else>{{ row.title }}</bdi>
        <span v-if="row.detail" class="under"><bdi>{{ row.detail }}</bdi></span>
      </template>
      <template #cell-responsible="{ row, value }">
        <bdi>{{ value ?? t('legal.duty.work.unheld') }}</bdi>
        <HandOn :work="row.hand_on" :title="row.words_withheld ? null : row.title" @done="$emit('done')" />
      </template>
      <template #cell-target_on="{ value }">{{ value ? formatDate(value, locale) : t('legal.shared.notRecorded') }}</template>
      <template #cell-state="{ value }"><StatusChip :tone="TONES[value] ?? 'info'" :label="t(`legal.products.recalls.taskState.${value}`)" /></template>
    </DataTable>
  </PageSection>
</template>

<style scoped>
.under { display: block; margin: var(--space-1) 0 0; font-size: var(--type-0); color: var(--text-muted); }
</style>
