<script setup>
/*
 * What a company would put money into. Its uses stand under one another on the scale of their currency, and beside them the one that wants an answer
 * now with what it takes and brings. The state they are narrowed to is chosen in the bar; one is written here and decided on its own page.
 */
import { computed } from 'vue';
import AskedFor from '../../../components/strategy/group/AskedFor.vue';
import BarField from '../../../components/frame/BarField.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingHere from '../../../components/strategy/NothingHere.vue';
import OptionWaits from '../../../components/strategy/group/OptionWaits.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { OPTION_STATES, optionAt } from '../../../lib/strategy/group.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useCapitalForms } from '../../../composables/useCapitalForms.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useRouter } from 'vue-router';
import { useStrategyList } from '../../../composables/useStrategyList.js';
import { isAvailable } from '../../../lib/metric.js';

const { t } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const opens = useOpenable();
const BESIDE_OTHERS = '/strategy/portfolio/capital';
const word = (key) => t(`strategy.group.options.${key}`);
const list = useStrategyList((ask, params) => ask('/capital-options', params), ['state'], { opens: { state: 'all' } });
const writes = computed(() => auth.can('strategy.prepare'));
const forms = useCapitalForms((answer) => router.push(optionAt(answer.data)));
/** That nothing waits is said only where these rows are all there are. */
const tells = computed(() => list.rows.value.some(({ state, need }) => state === 'asked' || (state === 'draft' && isAvailable(need))) || (!list.filters.value.state && !(list.meta.value?.last_page > 1)));
const states = computed(() => [...OPTION_STATES.map((value) => ({ value: value === 'open' ? '' : value, label: t(`strategy.group.states.${value}`) })), { value: 'all', label: t('strategy.parts.region.everything') }]);
</script>

<template>
  <StrategyPage :title="t('strategy.group.pages.capitalOptions')" :subtitle="word('subtitle')">
    <template #actions>
      <UiButton v-if="opens(BESIDE_OTHERS)" :to="BESIDE_OTHERS">{{ word('toGroup') }}</UiButton>
      <UiButton v-if="writes" :variant="list.rows.value.length > 0 ? 'secondary' : 'primary'" :loading="forms.dialog.opening.value !== null" @click="forms.write()">{{ word('new') }}</UiButton>
    </template>
    <BarField :label="word('state')"><UiSelect id="options-state" :options="states" :model-value="list.filters.value.state" @update:model-value="list.set({ state: $event })" /></BarField>
    <ResourceState :resource="list.resource" :rows="6">
      <template #coming="{ state: comes, closed, again }"><PageComing :state="comes" :told="closed ?? {}" form="step" :wide="8" :rows="[420, 0]" @retry="again" /></template>
      <Gripping v-if="list.rows.value.length > 0" :form="tells ? 'step' : 'plain'" beside-first :wide="8" :rows="[380, 0]">
        <template #lead="{ grips }"><Tile rank="lead" :title="word('need')" :wide="12" :grips="grips"><AskedFor :options="list.rows.value" /></Tile></template>
        <template v-if="tells" #beside="{ grips }"><OptionWaits :options="list.rows.value" :is-yours="writes" :grips="grips" /></template>
      </Gripping>
      <NothingHere v-else :list="list" :none="word('none')" :none-so="word('noneFound')" :opens-with="t('strategy.group.states.open')" />
    </ResourceState>
    <TablePager v-if="list.meta.value?.last_page > 1" :meta="list.meta.value" :per-page-options="[list.meta.value.per_page]" @page="list.set({ page: $event })" />
    <LegalDialog :dialog="forms.dialog" />
  </StrategyPage>
</template>
