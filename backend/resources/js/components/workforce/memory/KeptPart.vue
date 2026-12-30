<script setup>
/* What an office remembers: its layers, how it is narrowed, and the items one by one. */
import { computed } from 'vue';
import LineRows from '../shared/LineRows.vue';
import FilterBar from '../../legal/FilterBar.vue';
import KnowledgeRow from './KnowledgeRow.vue';
import LayerStrip from './LayerStrip.vue';
import SearchField from '../../legal/SearchField.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { KINDS, STANDS } from '../../../lib/workforce/memory.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import StateBlock from '../../StateBlock.vue';
import { useComing } from '../../../composables/useComing.js';

const props = defineProps({
    /** What `useWorkforceList` gave for `/knowledge`, with the filters `stand, layer, kind, department_id, deployment_id, q`. */
    list: { type: Object, required: true },
});

const { t, locale } = useI18n();
const { resource, meta, rows, filters, set } = props.list;
const isComing = useComing(resource);
const word = (key) => t(`workforce.memory.list.${key}`);

const stands = computed(() => STANDS.map((value) => ({ value, label: word(`stands.${value}`) })));
const stand = computed(() => filters.value.stand || 'holds');
const kinds = computed(() => [{ value: '', label: word('everyKind') }, ...KINDS.map((value) => ({ value, label: t(`workforce.memory.kind.${value}`) }))]);
const choices = (list, every) => [{ value: '', label: word(every) }, ...list.map((one) => ({ value: String(one.id), label: inLocale(one, 'name', locale.value) }))];
/** Which of them are shown is no search: another word leads out of what a search did not find. */
const isNarrowed = computed(() => ['layer', 'kind', 'department_id', 'deployment_id', 'q'].some((name) => filters.value[name] !== ''));
/** Nothing is kept and nothing waits: no layer has a count, and there is nothing to search. What was kept before stands behind its own word. */
const isBare = computed(() => props.list.isFirst.value && [meta.value?.counts.holds, meta.value?.counts.waiting].every((some) => Object.values(some ?? {}).every((n) => n === 0)));
const clear = () => set({ layer: null, kind: null, department_id: null, deployment_id: null, q: null });
</script>

<template>
  <div class="part">
    <LayerStrip v-if="meta && !isBare" :counts="meta.counts" :model-value="filters.layer" @update:model-value="set({ layer: $event })" />
    <StateBlock v-else-if="isComing" state="loading" :rows="4" />
    <div class="stands"><SegmentedTabs :options="stands" :model-value="stand" :aria-label="word('stand')" @update:model-value="set({ stand: $event === 'holds' ? null : $event })" /></div>
    <FilterBar v-if="!isBare" :hidden="['department_id', 'deployment_id'].filter((name) => filters[name] !== '').length">
      <SearchField id="memory-q" :model-value="filters.q" :label="word('find')" @update:model-value="set({ q: $event })" />
      <UiField :label="word('kind')" for-id="memory-kind"><UiSelect id="memory-kind" :model-value="filters.kind" :options="kinds" @update:model-value="set({ kind: $event })" /></UiField>
      <template v-if="meta && (meta.departments.length > 0 || meta.employees.length > 0)" #more>
        <UiField v-if="meta.departments.length > 0" :label="word('department')" for-id="memory-department">
          <UiSelect id="memory-department" :model-value="filters.department_id" :options="choices(meta.departments, 'everyDepartment')" @update:model-value="set({ department_id: $event })" />
        </UiField>
        <UiField v-if="meta.employees.length > 0" :label="word('employee')" for-id="memory-employee">
          <UiSelect id="memory-employee" :model-value="filters.deployment_id" :options="choices(meta.employees, 'everyEmployee')" @update:model-value="set({ deployment_id: $event })" />
        </UiField>
      </template>
    </FilterBar>
    <WorkforceRegion quiet :title="word('title')" :resource="resource" :rows="6" :is-empty="(answer) => answer.data.length === 0" :empty="isNarrowed ? word('noneSo') : word(`none.${stand}`)">
      <p v-if="meta && !meta.is_whole" class="whole" role="status">{{ word(stand === 'outdated' ? 'notWhole' : 'notAllFound') }}</p>
      <LineRows><KnowledgeRow v-for="item in rows" :key="item.id" :item="item" :stated="!['holds', 'outdated'].includes(stand)" /></LineRows>
      <TablePager v-if="meta && meta.last_page > 1" :meta="meta" :per-page-options="[25, 50]" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
      <template #empty><UiButton v-if="isNarrowed" size="sm" @click="clear">{{ word('showAll') }}</UiButton></template>
    </WorkforceRegion>
    <LayerStrip v-if="meta && isBare" :counts="meta.counts" elsewhere />
  </div>
</template>

<style scoped>
.part { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.stands { max-width: 100%; overflow-x: auto; }
.items { list-style: none; margin: 0; padding: 0; }
.whole { margin: 0; padding: var(--space-3) var(--table-inset, var(--space-4)); font-size: var(--type-1); line-height: var(--leading-body); color: var(--warning-text); background: var(--warning-tint); }
</style>
