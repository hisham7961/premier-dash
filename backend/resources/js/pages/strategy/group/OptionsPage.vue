<script setup>
/* What a company would use capital for: each with what it takes and how far it came. Written here, decided on its own page. */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingHere from '../../../components/strategy/NothingHere.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import OptionRows from '../../../components/strategy/group/OptionRows.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { OPTION_STATES, optionAt } from '../../../lib/strategy/group.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useCapitalForms } from '../../../composables/useCapitalForms.js';
import { useI18n } from '../../../i18n/index.js';
import { useRouter } from 'vue-router';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const { t } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const word = (key) => t(`strategy.group.options.${key}`);
const list = useStrategyList((ask, params) => ask('/capital-options', params), ['state'], { opens: { state: 'all' } });
const forms = useCapitalForms((answer) => router.push(optionAt(answer.data)));
const states = computed(() => [...OPTION_STATES.map((value) => ({ value: value === 'open' ? '' : value, label: t(`strategy.group.states.${value}`) })), { value: 'all', label: t('strategy.parts.region.everything') }]);
</script>

<template>
  <StrategyPage :title="t('strategy.group.pages.capitalOptions')" :subtitle="word('subtitle')">
    <template #actions>
      <OpenableLink class="way" to="/strategy/portfolio/capital">{{ word('toGroup') }}</OpenableLink>
      <UiButton v-if="auth.can('strategy.prepare')" variant="primary" :loading="forms.dialog.opening.value !== null" @click="forms.write()">{{ word('new') }}</UiButton>
    </template>
    <CenterRegion framed quiet :title="word('title')" :resource="list.resource">
      <FilterBar class="filters"><UiField :label="word('state')" for-id="options-state"><UiSelect id="options-state" :options="states" :model-value="list.filters.value.state" @update:model-value="list.set({ state: $event })" /></UiField></FilterBar>
      <OptionRows v-if="list.rows.value.length > 0" :options="list.rows.value" />
      <NothingHere v-else :list="list" :none="word('none')" :none-so="word('noneFound')" :opens-with="t('strategy.group.states.open')" />
      <TablePager v-if="list.meta.value?.last_page > 1" :meta="list.meta.value" :per-page-options="[list.meta.value.per_page]" @page="list.set({ page: $event })" />
    </CenterRegion>
    <LegalDialog :dialog="forms.dialog" />
  </StrategyPage>
</template>

<style scoped>
.filters { max-width: 24rem; padding: var(--space-4) var(--space-4); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
