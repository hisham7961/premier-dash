<script setup>
/* The log of reading: when something remembered was looked at or told, to whom, for what, and which items. An item the reader may not read is counted and not named. */
import { computed } from 'vue';
import FilterBar from '../../legal/FilterBar.vue';
import ReadsOfDay from './ReadsOfDay.vue';
import Register from '../../layout/Register.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ meta: { type: Object, default: null } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.memory.reads.${key}`, values);
const list = useWorkforceList((ask, params) => ask('/knowledge/reads', params), ['purpose', 'deployment_id', 'knowledge_id'], { under: 'log' });

const purposes = computed(() => [{ value: '', label: word('everyPurpose') }, ...['recall', 'search', 'opened', 'preview'].map((value) => ({ value, label: word(`purposes.${value}`) }))]);
const employees = computed(() => [{ value: '', label: word('everyEmployee') }, ...(props.meta?.employees ?? []).map((one) => ({ value: String(one.id), label: inLocale(one, 'name', locale.value) }))]);
</script>

<template>
  <Register :label="t('workforce.memory.parts.reads')" :noun="t('workforce.memory.parts.reads')" :held="list.meta.value?.total ?? null" :notes="[word('subtitle')]" opening="band">
    <template #bar>
      <FilterBar>
        <UiField :label="word('purpose')" for-id="log-purpose"><UiSelect id="log-purpose" :model-value="list.filters.value.purpose" :options="purposes" @update:model-value="list.set({ purpose: $event })" /></UiField>
        <UiField v-if="employees.length > 1" :label="word('employee')" for-id="log-employee"><UiSelect id="log-employee" :model-value="list.filters.value.deployment_id" :options="employees" @update:model-value="list.set({ deployment_id: $event })" /></UiField>
      </FilterBar>
    </template>
    <p v-if="list.filters.value.knowledge_id" class="only">{{ word('only') }} <UiButton size="sm" @click="list.set({ knowledge_id: null })">{{ t('workforce.memory.list.showAll') }}</UiButton></p>
    <WorkforceRegion plain quiet :title="t('workforce.memory.parts.reads')" :resource="list.resource" :rows="6" :is-empty="(answer) => answer.data.length === 0" :empty="list.isNarrowed.value ? t('workforce.memory.list.noneSo') : word('none')">
      <ReadsOfDay :reads="list.rows.value" :of="Number(list.filters.value.knowledge_id) || null" />
    </WorkforceRegion>
    <template v-if="list.meta.value && list.meta.value.last_page > 1" #foot><TablePager :meta="list.meta.value" :per-page-options="[25, 50]" @page="list.set({ page: $event })" @per-page="list.set({ per_page: $event })" /></template>
  </Register>
</template>

<style scoped>
.only { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin: 0; padding: var(--space-3) var(--table-inset); font-size: var(--type-1); color: var(--text-2); }
</style>
