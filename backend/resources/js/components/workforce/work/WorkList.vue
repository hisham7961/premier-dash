<script setup>
/* All the work of the office as one list, whichever center it stands in, narrowed by the address of the page. */
import { computed } from 'vue';
import FilterBar from '../../legal/FilterBar.vue';
import LineRows from '../shared/LineRows.vue';
import SearchField from '../../legal/SearchField.vue';
import StateMark from '../shared/StateMark.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import WorkRow from './WorkRow.vue';
import NothingYet from '../../legal/NothingYet.vue';
import Register from '../../layout/Register.vue';
import ResourceState from '../../ResourceState.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { FROM, PARTS, rowOf } from '../../../lib/workforce/work.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ list: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key) => t(`workforce.work.list.${key}`);
const { filters, rows, meta, resource, set } = props.list;

const parts = computed(() => [{ value: '', label: word('open') }, ...PARTS.map((value) => ({ value, label: t(`workforce.work.board.${value}`) })), { value: 'all', label: word('all') }]);
const from = computed(() => [{ value: '', label: t('workforce.work.from.all') }, ...FROM.map((value) => ({ value, label: t(`workforce.work.from.${value}`) }))]);
const sorts = computed(() => [{ value: '', label: word('due') }, { value: 'newest', label: word('newest') }]);
/** Whoever a link names is offered by name once a row of theirs is there. */
const who = computed(() => {
    const now = filters.value.who;
    const named = /^[du]\d+$/.test(now) ? rows.value.find((row) => row.who?.id === now)?.who : null;

    return [
        { value: '', label: word('everybody') }, { value: 'me', label: word('me') }, { value: 'nobody', label: word('nobody') },
        ...(/^[du]\d+$/.test(now) ? [{ value: now, label: named ? asWritten(inLocale(named, 'name', locale.value)) : word('oneOf') }] : []),
    ];
});
const isNarrowed = computed(() => ['part', 'from', 'who', 'q'].some((name) => filters.value[name] !== ''));
/** What is counted is named by how it stands, for the list opens on what is not finished. */
const counted = computed(() => (filters.value.part === 'all' ? word('title') : parts.value.find(({ value }) => value === filters.value.part)?.label ?? word('title')));
/** How nearly all of them stand is said once under them. */
const usual = computed(() => {
    const stood = (row) => { const { of = 'order', stage } = rowOf(row, () => null); return `${of} ${stage}`; };
    const key = theUsual(rows.value.map(stood));
    const [of, stage] = (key ?? '').split(' ');

    return key ? { is: (row) => stood(row) === key, of, stage, isAll: rows.value.every((row) => stood(row) === key) } : null;
});
const showAll = () => set({ part: null, from: null, who: null, q: null });
</script>

<template>
  <Register opening="band" :label="word('title')" :noun="counted" :held="meta?.total ?? null">
    <template #bar>
      <FilterBar :hidden="['from', 'sort'].filter((name) => filters[name] !== '').length">
        <SearchField id="work-q" :model-value="filters.q" :label="word('find')" @update:model-value="set({ q: $event })" />
        <UiField :label="word('part')" for-id="work-part"><UiSelect id="work-part" :model-value="filters.part" :options="parts" @update:model-value="set({ part: $event })" /></UiField>
        <UiField :label="word('who')" for-id="work-who"><UiSelect id="work-who" :model-value="filters.who" :options="who" @update:model-value="set({ who: $event })" /></UiField>
        <template #more>
          <UiField :label="word('from')" for-id="work-from"><UiSelect id="work-from" :model-value="filters.from" :options="from" @update:model-value="set({ from: $event })" /></UiField>
          <UiField :label="word('sort')" for-id="work-sort"><UiSelect id="work-sort" :model-value="filters.sort" :options="sorts" @update:model-value="set({ sort: $event })" /></UiField>
        </template>
      </FilterBar>
    </template>
    <ResourceState :resource="resource" :rows="8">
      <NothingYet v-if="rows.length === 0" :text="isNarrowed ? word('none') : `${t('workforce.work.board.nothing')}. ${t('workforce.work.board.nothingSays')}`"><UiButton v-if="isNarrowed" size="sm" @click="showAll">{{ word('showAll') }}</UiButton></NothingYet>
      <LineRows v-else :label="word('title')"><WorkRow v-for="row in rows" :key="row.id" :row="row" :usual="usual?.is(row) ? { stage: true } : null" /></LineRows>
      <p v-if="usual" class="usual">{{ t(`workforce.ops.list.${usual.isAll ? 'eachIs' : 'mostAre'}`) }} <StateMark :of="usual.of" :state="usual.stage" /></p>
    </ResourceState>
    <template v-if="meta && meta.total > 25" #foot><TablePager :meta="meta" @page="(page) => set({ page })" @per-page="(size) => set({ per_page: size })" /></template>
  </Register>
</template>

<style scoped>
.usual { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-2); margin: 0; padding: var(--space-2) var(--space-5) var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
