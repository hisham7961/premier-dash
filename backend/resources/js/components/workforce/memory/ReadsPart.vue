<script setup>
/* The log of reading: when something remembered was looked at or told, to whom, for what, and which items. An item the reader may not read is counted and not named. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FilterBar from '../../legal/FilterBar.vue';
import OpenableName from '../../OpenableName.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ meta: { type: Object, default: null } });

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.memory.reads.${key}`, values);
const list = useWorkforceList((ask, params) => ask('/knowledge/reads', params), ['purpose', 'deployment_id', 'knowledge_id'], { under: 'log' });

const purposes = computed(() => [{ value: '', label: word('everyPurpose') }, ...['recall', 'search', 'opened', 'preview'].map((value) => ({ value, label: word(`purposes.${value}`) }))]);
const employees = computed(() => [{ value: '', label: word('everyEmployee') }, ...(props.meta?.employees ?? []).map((one) => ({ value: String(one.id), label: inLocale(one, 'name', locale.value) }))]);
const columns = computed(() => ['about', 'at', 'by', 'purpose', 'items'].map((key) => ({ key, label: word(key), primary: key === 'about', prose: ['about', 'items'].includes(key) })));
const named = (row) => row.items.filter(({ about }) => about);
/** What came from a record is no item of the memory, and what stays closed is told by its number alone. */
const others = (row) => [['records', row.items.filter(({ kind }) => kind !== 'knowledge').length], ['closed', row.items.filter(({ kind, id }) => kind === 'knowledge' && id === null).length]]
    .filter(([, n]) => n > 0).map(([key, n]) => tn(`workforce.memory.reads.${key}`, n, { n: formatNumber(n, { locale: locale.value }) }));
</script>

<template>
  <div class="part">
    <p class="lead">{{ word('subtitle') }}</p>
    <FilterBar>
      <UiField :label="word('purpose')" for-id="log-purpose"><UiSelect id="log-purpose" :model-value="list.filters.value.purpose" :options="purposes" @update:model-value="list.set({ purpose: $event })" /></UiField>
      <UiField v-if="employees.length > 1" :label="word('employee')" for-id="log-employee"><UiSelect id="log-employee" :model-value="list.filters.value.deployment_id" :options="employees" @update:model-value="list.set({ deployment_id: $event })" /></UiField>
    </FilterBar>
    <p v-if="list.filters.value.knowledge_id" class="only">{{ word('only') }} <UiButton size="sm" @click="list.set({ knowledge_id: null })">{{ t('workforce.memory.list.showAll') }}</UiButton></p>
    <WorkforceRegion framed quiet :title="t('workforce.memory.parts.reads')" :resource="list.resource" :rows="6" :is-empty="(answer) => answer.data.length === 0" :empty="list.isNarrowed.value ? t('workforce.memory.list.noneSo') : word('none')">
      <DataTable :columns="columns" :rows="list.rows.value">
        <template #cell-about="{ row }"><bdi v-if="row.about">{{ row.about }}</bdi><span v-else class="quiet">{{ word('noQuestion') }}</span></template>
        <template #cell-at="{ row }"><bdi>{{ formatDateTime(row.at, locale) }}</bdi></template>
        <template #cell-by="{ row }">
          <bdi>{{ row.by.name ?? t('workforce.memory.item.nobody') }}</bdi>
          <span v-if="row.through" class="through">{{ word('through', { name: asWritten(inLocale(row.through, 'name', locale)) }) }}</span>
        </template>
        <template #cell-purpose="{ row }">{{ word(`purposes.${row.purpose}`) }}</template>
        <template #cell-items="{ row }">
          <ul class="told">
            <li v-for="one in named(row)" :key="one.id"><OpenableName :to="`/workforce/memory/${one.id}`"><bdi>{{ one.about }}</bdi></OpenableName></li>
            <li v-for="line in others(row)" :key="line" class="quiet">{{ isolateFigures(line) }}</li>
            <li v-if="row.items.length === 0" class="quiet">{{ word('nothing') }}</li>
          </ul>
        </template>
      </DataTable>
      <TablePager v-if="list.meta.value && list.meta.value.last_page > 1" :meta="list.meta.value" :per-page-options="[25, 50]" @page="list.set({ page: $event })" @per-page="list.set({ per_page: $event })" />
    </WorkforceRegion>
  </div>
</template>

<style scoped>
.part { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.lead { margin: 0; max-width: 78ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.only { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin: 0; font-size: var(--type-1); color: var(--text-muted); }
.through { display: block; font-size: var(--type-0); color: var(--text-muted); }
.quiet { color: var(--text-muted); }
.told { list-style: none; margin: 0; padding: 0; display: grid; gap: var(--space-1); }
</style>
