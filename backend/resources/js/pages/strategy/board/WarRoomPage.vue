<script setup>
/* The meetings of the board, the latest first: the question each was called about, why, and whether it was heard. */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DataTable from '../../../components/DataTable.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { DECISION_TONES, isUnderWay, sessionAt, SESSION_STATES, SESSION_TONES, titleOf } from '../../../lib/strategy/board.js';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useBoardForms, useBoardMaterial } from '../../../composables/useBoardForms.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const word = (key) => t(`strategy.board.room.${key}`);
const { resource, rows: found, meta, filters, set, clear, isNarrowed } = useStrategyList((ask, params) => ask('/board-sessions', params), ['state']);
useWhileUnderWay(() => found.value.some(isUnderWay), () => resource.load());

const mayPrepare = computed(() => auth.can('strategy.prepare'));
const forms = useBoardForms(useBoardMaterial(() => mayPrepare.value));
const dialog = useDialog((answer) => router.push(forms.to(answer)));

const states = computed(() => [{ value: '', label: t('strategy.board.all') }, ...SESSION_STATES.map((value) => ({ value, label: t(`strategy.board.sessions.${value}`) }))]);
const columns = computed(() => ['question', 'state', 'why', 'called', 'decision'].map((key) => ({ key, label: word(key), primary: key === 'question', prose: key === 'question' })));
const rows = computed(() => found.value.map((one) => ({
    id: one.id, one, question: titleOf(one.decision, locale.value), kind: sentenceOf(one.decision.kind_name, locale.value), state: sentenceOf(one.state_name, locale.value), why: sentenceOf(one.because_name, locale.value),
    called: [asWritten(one.called_by?.name), formatDateTime(one.called_at, locale.value)].filter(Boolean).join(' '), decision: sentenceOf(one.decision.state_name, locale.value),
})));
</script>

<template>
  <StrategyPage :title="t('strategy.board.pages.warRoom')" :subtitle="word('subtitle')">
    <template #actions>
      <OpenableLink class="way" to="/strategy/decisions?view=decisions">{{ word('toDecisions') }}</OpenableLink>
      <UiButton v-if="mayPrepare" variant="primary" @click="dialog.ask(() => forms.begin())">{{ t('strategy.board.form.begin') }}</UiButton>
    </template>
    <CenterRegion quiet framed :title="word('list')" :subtitle="word('listNote')" :resource="resource" :rows="6">
      <FilterBar class="narrow">
        <UiField :label="word('state')" for-id="room-state"><UiSelect id="room-state" :options="states" :model-value="filters.state" @update:model-value="set({ state: $event })" /></UiField>
      </FilterBar>
      <NothingYet v-if="rows.length === 0" :text="isNarrowed ? t('strategy.parts.region.narrowed') : word('none')">
        <UiButton v-if="isNarrowed" size="sm" @click="clear()">{{ t('strategy.board.showAll') }}</UiButton>
      </NothingYet>
      <DataTable v-else :columns="columns" :rows="rows" :row-to="(row) => sessionAt(row.id)">
        <template #cell-question="{ row }"><span class="what"><strong>{{ isolateFigures(row.question) }}</strong><span>{{ row.kind }}</span></span></template>
        <template #cell-state="{ row }"><StatusChip :tone="SESSION_TONES[row.one.state]" :label="row.state" /></template>
        <template #cell-called="{ row }">{{ isolateFigures(row.called) }}</template>
        <template #cell-decision="{ row }"><StatusChip :tone="DECISION_TONES[row.one.decision.state]" :label="row.decision" /></template>
      </DataTable>
      <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
    </CenterRegion>
    <LegalDialog :dialog="dialog" />
  </StrategyPage>
</template>

<style scoped>
.narrow { padding: var(--space-4) var(--space-4); }
.what { display: flex; flex-direction: column; gap: var(--space-1); }
.what span { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
