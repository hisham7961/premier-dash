<script setup>
/* A list of the public presence with its filters, that nothing is there or nothing matches, and its pages. The rows are drawn by whoever has them. */
import { computed, useId } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import NothingHere from '../NothingHere.vue';
import FilterBar from '../../legal/FilterBar.vue';
import SearchField from '../../legal/SearchField.vue';
import TablePager from '../../TablePager.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { pagerOf } from '../../../lib/strategy/presence.js';

const props = defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: null },
    /** What `useStrategyList` gave. */
    list: { type: Object, required: true },
    /** `[{ key, label, options, more? }]`; `more` stands behind the disclosure. */
    filters: { type: Array, default: () => [] },
    /** The filter that is typed, and what its field is called. */
    search: { type: Object, default: null },
    none: { type: String, required: true },
    noneSo: { type: String, required: true },
    /** What it opens with, as its own filter calls it. Null for a list that opens whole. */
    opensWith: { type: String, default: null },
});

const ids = useId();
const rows = computed(() => props.list.rows.value);
const chosen = computed(() => props.list.filters.value);
const shown = computed(() => props.filters.filter(({ more }) => !more));
const folded = computed(() => props.filters.filter(({ more }) => more));
const pager = computed(() => pagerOf(props.list.meta.value));
/** Without a record and without a filter there is nothing to narrow. */
const narrows = computed(() => (props.filters.length > 0 || props.search !== null) && (rows.value.length > 0 || props.list.isNarrowed.value));
const set = (key, value) => props.list.set({ [key]: value });
</script>

<template>
  <CenterRegion :title="title" :subtitle="subtitle" :resource="list.resource">
    <template v-if="$slots.actions" #actions><slot name="actions" /></template>
    <FilterBar v-if="narrows" class="bar" :class="{ 'bar--even': !search }" :hidden="folded.filter(({ key }) => chosen[key]).length">
      <SearchField v-if="search" :id="`${ids}-q`" :label="search.label" :model-value="chosen[search.key]" @update:model-value="set(search.key, $event)" />
      <UiField v-for="one in shown" :key="one.key" :label="one.label" :for-id="`${ids}-${one.key}`"><UiSelect :id="`${ids}-${one.key}`" :options="one.options" :model-value="chosen[one.key]" @update:model-value="set(one.key, $event)" /></UiField>
      <template v-if="folded.length > 0" #more>
        <UiField v-for="one in folded" :key="one.key" :label="one.label" :for-id="`${ids}-${one.key}`"><UiSelect :id="`${ids}-${one.key}`" :options="one.options" :model-value="chosen[one.key]" @update:model-value="set(one.key, $event)" /></UiField>
      </template>
    </FilterBar>
    <slot v-if="rows.length > 0" :rows="rows" />
    <NothingHere v-else :list="list" :none="none" :none-so="noneSo" :opens-with="opensWith"><slot name="nothing" /></NothingHere>
    <TablePager v-if="pager" :meta="pager" :per-page-options="[pager.per_page]" @page="set('page', $event)" />
  </CenterRegion>
</template>

<style scoped>
.bar { margin-block-end: var(--space-3); }
/* The bar gives its first field two places, for words to search by. Without that field all are alike. */
.bar--even :deep(.filters__row > :first-child) { grid-column: auto; }
</style>
