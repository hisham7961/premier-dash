<script setup>
/* What was chosen against the incidents, each on its way: how far it came, who does it, and its next day. What waits for a yes stands beside them on lime. */
import { computed } from 'vue';
import BarField from '../../../components/frame/BarField.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import NothingHere from '../../../components/strategy/NothingHere.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import RemedyTracks from '../../../components/strategy/guard/RemedyTracks.vue';
import RemedyWaits from '../../../components/strategy/guard/RemedyWaits.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { choicesOf, REMEDY_STATES } from '../../../lib/strategy/guard.js';
import { remediesThatWait, withDaysGone } from '../../../lib/strategy/incidents.js';
import { today } from '../../../lib/legalRisk.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const { t, tn } = useI18n();
const word = (key, values) => t(`strategy.guard.remedies.${key}`, values);
const list = useStrategyList((ask, params) => ask('/guard/remedies', params), ['state', 'whose'], { opens: { state: 'all' } });
const { resource, meta, filters, set } = list;
const auth = useAuthStore();
const found = computed(() => withDaysGone(list.rows.value, today()));
const waiting = computed(() => remediesThatWait(found.value));
const count = computed(() => tn(`strategy.guard.remedies.${filters.value.state || filters.value.whose ? 'counted' : 'goingOn'}`, meta.value?.total ?? found.value.length));

const states = computed(() => [{ value: '', label: word('going') }, ...choicesOf(REMEDY_STATES, (one) => word(`states.${one}`)), { value: 'all', label: t('strategy.parts.region.everything') }]);
const whose = computed(() => [{ value: '', label: word('everybody') }, { value: 'mine', label: word('mine') }]);
</script>

<template>
  <StrategyPage :title="t('strategy.guard.pages.remediation')" :subtitle="word('subtitle')">
    <template v-if="!list.isFirst.value">
      <BarField :label="word('state')"><UiSelect id="remedies-state" :options="states" :model-value="filters.state" @update:model-value="set({ state: $event })" /></BarField>
      <BarField :label="word('whose')"><UiSelect id="remedies-whose" :options="whose" :model-value="filters.whose" @update:model-value="set({ whose: $event })" /></BarField>
    </template>
    <ResourceState :resource="resource" :rows="6">
      <template #coming="{ state: comes, closed, again }"><PageComing :state="comes" :told="closed ?? {}" form="lead" :rows="[380]" @retry="again" /></template>
      <Gripping v-if="waiting.length > 0" form="step" beside-first :wide="8" :rows="[230, 120]">
        <template #lead="{ grips }"><Tile rank="lead" :title="word('onTheWay')" :period="count" :wide="12" :grips="grips"><RemedyTracks :remedies="found" /></Tile></template>
        <template #beside="{ grips }"><RemedyWaits :remedies="waiting" :may-approve="auth.can('strategy.approve')" :grips="grips" /></template>
      </Gripping>
      <Tile v-else-if="found.length > 0" rank="lead" :title="word('onTheWay')" :period="count" :wide="12"><RemedyTracks :remedies="found" /></Tile>
      <NothingHere v-else :list="list" :none="word('none')" :opens-with="word('going')"><OpenableLink class="way" to="/strategy/incidents">{{ word('toIncidents') }}</OpenableLink></NothingHere>
      <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
    </ResourceState>
  </StrategyPage>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); }
</style>
