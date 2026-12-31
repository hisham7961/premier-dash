<script setup>
/* What an office remembers: who is told of it and since when, what waits for a decision beside it, and the things themselves under whose they are. */
import { computed, ref, watch } from 'vue';
import Gripping from '../../layout/Gripping.vue';
import KeptElsewhere from './KeptElsewhere.vue';
import LineRows from '../shared/LineRows.vue';
import FilterBar from '../../legal/FilterBar.vue';
import KnowledgeRow from './KnowledgeRow.vue';
import NothingYet from '../../legal/NothingYet.vue';
import PageComing from '../../layout/PageComing.vue';
import Register from '../../layout/Register.vue';
import ResourceState from '../../ResourceState.vue';
import SearchField from '../../legal/SearchField.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import TablePager from '../../TablePager.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import WaitsToBeKept from './WaitsToBeKept.vue';
import WhoHolds from './WhoHolds.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { KEPT_LAYERS, KINDS, STANDS, calledOf, placeOf } from '../../../lib/workforce/memory.js';
import { calledBy, inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useComing } from '../../../composables/useComing.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const props = defineProps({
    /** What `useWorkforceList` gave for `/knowledge`, with the filters `stand, layer, kind, department_id, deployment_id, q`. */
    list: { type: Object, required: true },
});

const emit = defineEmits(['act']);

const { t, locale } = useI18n();
const { resource, meta, rows, filters, set } = props.list;
const isComing = useComing(resource);
const word = (key) => t(`workforce.memory.list.${key}`);

const stands = computed(() => STANDS.map((value) => ({ value, label: word(`stands.${value}`) })));
const lenses = computed(() => STANDS.map((key) => ({ key, label: word(`stands.${key}`) })));
const choose = (lens) => set({ stand: lens === 'holds' ? null : lens });
const stand = computed(() => filters.value.stand || 'holds');
const kinds = computed(() => [{ value: '', label: word('everyKind') }, ...KINDS.map((value) => ({ value, label: t(`workforce.memory.kind.${value}`) }))]);
const choices = (list, every) => [{ value: '', label: word(every) }, ...list.map((one) => ({ value: String(one.id), label: inLocale(one, 'name', locale.value) }))];
/** Which of them are shown is no search: another word leads out of what a search did not find. */
const isNarrowed = computed(() => ['layer', 'kind', 'department_id', 'deployment_id', 'q'].some((name) => filters.value[name] !== ''));
/*
 * What the arches are drawn of: the last things in use, whatever the list is narrowed to, and those that wait. Every look into the memory is written
 * into its log, so the answer of the list itself is taken where it holds them, and those that wait are asked for only where the counts say so.
 */
const MOST = 50;
const isWhole = computed(() => stand.value === 'holds' && !isNarrowed.value && (meta.value?.current_page ?? 1) === 1);
const last = ref(null);
watch(() => resource.data.value, (answer) => { if (answer && isWhole.value) last.value = answer.data; }, { immediate: true });
const held = useWorkforceResource((ask) => ask('/knowledge', { per_page: MOST }), { ready: () => last.value === null && meta.value !== null && !isWhole.value });
const isWaiting = computed(() => Object.values(meta.value?.counts.waiting ?? {}).some((n) => n > 0));
const waits = useWorkforceResource((ask) => ask('/knowledge', { view: 'waiting', per_page: MOST }), { also: () => isWaiting.value, ready: () => isWaiting.value });
/** One that was decided since then is no longer among them. */
const waiting = computed(() => (isWaiting.value ? waits.data.value?.data ?? [] : []).filter(({ state }) => state === 'proposed'));
/** The place of what waits is kept from the first moment that the counts say so. */
const isWaitAwaited = computed(() => isWaiting.value && ['idle', 'loading'].includes(waits.state.value) && waits.data.value === null);
const drawn = computed(() => [...(last.value ?? held.data.value?.data ?? []), ...waiting.value]);
const near = ref(null);
/** After an act of this page the list is asked again by the page, and what is drawn beside it here. */
defineExpose({ load: () => { last.value = null; if (isWaiting.value) waits.load(); } });

/** Nothing is kept and nothing waits: no layer has a count, and there is nothing to search. What was kept before stands behind its own word, and is a list again there. */
const isBare = computed(() => meta.value !== null && rows.value.length === 0 && !isNarrowed.value && [meta.value?.counts.holds, meta.value?.counts.waiting].every((some) => Object.values(some ?? {}).every((n) => n === 0)));
/** Under whose they are, those of everybody first. */
const groups = computed(() => [...Map.groupBy(rows.value, (one) => placeOf(one, t, locale.value))].map(([name, items]) => ({ name, items, at: KEPT_LAYERS.indexOf(items[0].layer) })).sort((one, other) => one.at - other.at));
/** No record stands behind them and a person said them: said once under the list. */
const isPersonSaid = computed(() => rows.value.some((one) => !one.source && one.authority === 'person'));
const clear = () => set({ layer: null, kind: null, department_id: null, deployment_id: null, q: null });
</script>

<template>
  <div class="part">
    <PageComing v-if="isComing && !meta" state="loading" form="step" :wide="8" :rows="[330, 140]" />
    <Gripping v-else-if="meta && !isBare" form="step" stacked :wide="8" :rows="[330, 140]">
      <template #lead="{ grips }"><WhoHolds v-model:near="near" :layer="filters.layer" :counts="meta.counts" :items="drawn" :today="meta.today" :grips="grips" @update:layer="set({ layer: $event || null })" /></template>
      <template #beside="{ grips }"><WaitsToBeKept v-if="waiting.length > 0" :waiting="waiting" :grips="grips" @act="(name, item) => emit('act', name, item)" /><Tile v-else-if="isWaitAwaited" :title="word('stands.waiting')" :loading="240" :grips="grips" /><KeptElsewhere v-else :grips="grips" /></template>
      <KeptElsewhere v-if="waiting.length > 0 || isWaitAwaited" />
    </Gripping>
    <div v-if="isBare" class="stands"><SegmentedTabs :options="stands" :model-value="stand" :aria-label="word('stand')" @update:model-value="choose" /></div>
    <ResourceState v-if="isBare" :resource="resource" :rows="6"><NothingYet leads shape="rows" :text="word(`none.${stand}`)" /></ResourceState>
    <KeptElsewhere v-if="meta && isBare" />
    <Register v-if="!isBare" :label="word('title')" :noun="word(`stands.${stand}`)" :held="stand === 'holds' && !isNarrowed ? null : meta?.total ?? null" opening="line" :lenses="lenses" :on="stand" @lens="choose">
      <template #bar>
        <FilterBar :hidden="['department_id', 'deployment_id'].filter((name) => filters[name] !== '').length">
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
      </template>
      <WorkforceRegion plain quiet :title="word('title')" :resource="resource" :rows="6" :is-empty="(answer) => answer.data.length === 0" :empty="isNarrowed ? word('noneSo') : word(`none.${stand}`)">
        <p v-if="meta && !meta.is_whole" class="whole" role="status">{{ word(stand === 'outdated' ? 'notWhole' : 'notAllFound') }}</p>
        <section v-for="group in groups" :key="group.name" class="group" :aria-label="group.name">
          <h3><bdi>{{ group.name }}</bdi></h3>
          <LineRows two>
            <KnowledgeRow v-for="item in group.items" :key="item.id" :item="item" placed :stated="!['holds', 'outdated', 'waiting'].includes(stand)" :lit="near === item.id" @mouseenter="near = item.id" @mouseleave="near = null">
              <template v-if="stand === 'waiting' && item.may.includes('approve')" #acts><UiButton size="sm" :aria-label="calledBy(t('workforce.memory.act.approve'), t('workforce.memory.act.approveTitle', { about: calledOf(item, t) }))" @click="emit('act', 'approve', item)">{{ t('workforce.memory.act.approve') }}</UiButton></template>
            </KnowledgeRow>
          </LineRows>
        </section>
        <p v-if="isPersonSaid" class="said">{{ word('personSaid') }}</p>
        <template #empty><UiButton v-if="isNarrowed" size="sm" @click="clear">{{ word('showAll') }}</UiButton></template>
      </WorkforceRegion>
      <template v-if="meta && meta.last_page > 1" #foot><TablePager :meta="meta" :per-page-options="[25, 50]" @page="set({ page: $event })" @per-page="set({ per_page: $event })" /></template>
    </Register>
  </div>
</template>

<style scoped>
/* A column and no grid: a piece alone in a grid of one column makes columns of its own. */
.part { display: flex; flex-direction: column; gap: var(--space-4); }
.part > * { min-inline-size: 0; }
.stands { max-width: 100%; overflow-x: auto; }
.group { display: grid; grid-template-columns: minmax(0, 1fr); gap: 0 var(--space-6); padding-block: var(--space-5); }
.group h3 { margin: 0; padding: var(--space-3) var(--table-inset) 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); }
.said { margin: 0; padding: var(--space-3) var(--table-inset); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
@media (min-width: 1000px) { .group { grid-template-columns: minmax(180px, 1fr) minmax(0, 4fr); } }
.whole { margin: 0; padding: var(--space-3) var(--table-inset, var(--space-4)); font-size: var(--type-1); line-height: var(--leading-body); color: var(--warning-text); background: var(--warning-tint); }
</style>
