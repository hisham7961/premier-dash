<script setup>
/*
 * What the guardians found: since when each is open along the days, the gravest that nobody has beside it, and under both all of them by how grave
 * they are, narrowed by state, guardian, how grave and who has it.
 */
import { computed, ref } from 'vue';
import BarField from '../../../components/frame/BarField.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import IncidentDays from '../../../components/strategy/guard/IncidentDays.vue';
import IncidentFirst from '../../../components/strategy/guard/IncidentFirst.vue';
import IncidentRows from '../../../components/strategy/guard/IncidentRows.vue';
import NothingHere from '../../../components/strategy/NothingHere.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { choicesOf, GUARDIANS, INCIDENT_STATES, SEVERITIES } from '../../../lib/strategy/guard.js';
import { nobodyHas } from '../../../lib/strategy/incidents.js';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.guard.incidents.${key}`, values);
const list = useStrategyList((ask, params) => ask('/guard/incidents', params), ['state', 'guardian', 'severity', 'whose'], { opens: { state: 'all' } });
const { resource, rows: found, meta, filters, set } = list;

const every = (choices) => [{ value: '', label: t('strategy.guard.all') }, ...choices];
const states = computed(() => [{ value: '', label: word('live') }, { value: 'all', label: word('everything') }, ...choicesOf(INCIDENT_STATES, (one) => word(`states.${one}`))]);
const guardians = computed(() => every(choicesOf(GUARDIANS, (one) => t(`strategy.guard.names.${one}`))));
const severities = computed(() => every(choicesOf(SEVERITIES, (one) => t(`strategy.parts.severity.${one}`))));
const whose = computed(() => every(choicesOf(['mine', 'nobody'], word)));
const waits = computed(() => nobodyHas(found.value));
const first = computed(() => waits.value[0] ?? null);
const near = ref(null);
const isHere = computed(() => resource.data.value !== null && ['ready', 'loading'].includes(resource.state.value));
/** The drawing is of the rows of this page of the list, and says so where there are more. */
const drawn = computed(() => (meta.value?.last_page > 1 ? word('drawnOf', { n: formatNumber(found.value.length, { locale: locale.value }) }) : null));
const laneTo = (guardian) => ({ path: '/strategy/incidents', query: { ...Object.fromEntries(Object.entries(filters.value).filter(([, value]) => value)), guardian } });
/** That so many are open holds for all of them, and for a part of them it is a count. */
const narrowed = computed(() => ['state', 'guardian', 'severity', 'whose'].some((one) => filters.value[one]));
const lead = computed(() => ({ title: tn(`strategy.guard.incidents.${narrowed.value ? 'counted' : 'openNow'}`, meta.value?.total ?? 0), period: drawn.value, wide: 12, rank: 'lead' }));
</script>

<template>
  <StrategyPage :title="t('strategy.guard.pages.incidents')" :subtitle="word('subtitle')">
    <BarField v-if="!list.isFirst.value" :label="word('state')"><UiSelect id="incidents-state" :options="states" :model-value="filters.state" @update:model-value="set({ state: $event })" /></BarField>
    <ResourceState :resource="resource" :rows="6">
      <template #coming="{ state: comes, closed, again }"><PageComing :state="comes" :told="closed ?? {}" form="step" :wide="8" :rows="[440, 0]" @retry="again" /></template>
      <Gripping v-if="first" form="step" beside-first :wide="8" :rows="[340, 0]">
        <template #lead="{ grips }"><Tile v-bind="lead" :grips="grips"><IncidentDays :incidents="found" :near="near" :lane-to="laneTo" /></Tile></template>
        <template #beside="{ grips }"><IncidentFirst :key="first.id" :incident="first" :others="waits.slice(1, 4)" :grips="grips" @done="resource.load()" /></template>
      </Gripping>
      <Tile v-else-if="found.length > 0" v-bind="lead"><IncidentDays :incidents="found" :near="near" :lane-to="laneTo" /></Tile>
    </ResourceState>
    <!-- What the list is narrowed by stays while it does not come, so that it can be taken away. -->
    <Tile v-if="!list.isFirst.value && (found.length > 0 || filters.guardian || filters.severity || filters.whose)" :title="word('byGravity')" :wide="12">
      <FilterBar class="narrow">
        <UiField :label="word('guardian')" for-id="incidents-guardian"><UiSelect id="incidents-guardian" :options="guardians" :model-value="filters.guardian" @update:model-value="set({ guardian: $event })" /></UiField>
        <UiField :label="word('severity')" for-id="incidents-severity"><UiSelect id="incidents-severity" :options="severities" :model-value="filters.severity" @update:model-value="set({ severity: $event })" /></UiField>
        <UiField :label="word('whose')" for-id="incidents-whose"><UiSelect id="incidents-whose" :options="whose" :model-value="filters.whose" @update:model-value="set({ whose: $event })" /></UiField>
      </FilterBar>
      <IncidentRows v-if="found.length > 0" :incidents="found" @near="near = $event" />
    </Tile>
    <template v-if="isHere">
      <NothingHere v-if="found.length === 0" :list="list" :none="word('none')" :opens-with="word('live')"><OpenableLink class="way" to="/strategy/guardians">{{ word('toGuardians') }}</OpenableLink></NothingHere>
      <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
      <p v-if="meta?.withheld > 0" class="withheld">{{ tn('strategy.guard.incidents.withheld', meta.withheld) }}</p>
    </template>
  </StrategyPage>
</template>

<style scoped>
.narrow { padding-block-end: var(--space-4); }
.withheld { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); }
</style>
