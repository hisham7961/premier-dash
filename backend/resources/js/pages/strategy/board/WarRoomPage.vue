<script setup>
/*
 * The meetings of the board, the latest first: the question each was called about, why, and whether it was heard. What holds
 * of all of them is said once over the rows.
 */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import CenterRegister from '../../../components/strategy/CenterRegister.vue';
import DataTable from '../../../components/DataTable.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import { asWritten, inOneLine } from '../../../lib/bilingual.js';
import { DECISION_TONES, isUnderWay, sessionAt, SESSION_STATES, SESSION_TONES, titleOf } from '../../../lib/strategy/board.js';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../../components/figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useBoardForms, useBoardMaterial } from '../../../composables/useBoardForms.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useTellApart } from '../../../composables/useTellApart.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const router = useRouter();
const word = (key) => t(`strategy.board.room.${key}`);
const list = useStrategyList((ask, params) => ask('/board-sessions', params), ['state']);
const { resource, rows: found, filters, set, clear, isNarrowed } = list;
useWhileUnderWay(() => found.value.some(isUnderWay), () => resource.load());

const mayPrepare = computed(() => auth.can('strategy.prepare'));
const forms = useBoardForms(useBoardMaterial(() => mayPrepare.value));
const dialog = useDialog((answer) => router.push(forms.to(answer)));

const lenses = computed(() => [{ key: 'all', label: t('strategy.board.all') }, ...SESSION_STATES.map((key) => ({ key, label: t(`strategy.board.sessions.${key}`) }))]);
const columns = computed(() => ['question', 'state', 'why', 'called', 'decision'].map((key) => ({ key, label: word(key), primary: key === 'question', prose: key === 'question' })));
const rows = computed(() => found.value.map((one) => ({
    id: one.id, one, question: titleOf(one.decision, locale.value), kind: sentenceOf(one.decision.kind_name, locale.value), state: sentenceOf(one.state_name, locale.value), why: sentenceOf(one.because_name, locale.value),
    called: inOneLine([asWritten(one.called_by?.name), formatDateTime(one.called_at, locale.value)], locale.value), decision: sentenceOf(one.decision.state_name, locale.value),
})));
/** Of the meetings that lie here in full, those whose question nobody has settled yet. */
const OPEN = ['open', 'draft', 'under_review', 'awaiting_approval', 'reopened'];
const unsettled = computed(() => (list.meta.value?.last_page === 1 ? { hue: 'amber', label: word('unsettled'), held: found.value.filter((one) => OPEN.includes(one.decision.state)).length } : null));
const grid = useTellApart(columns, rows, { keep: ['question', 'called'] });
</script>

<template>
  <StrategyPage :title="t('strategy.board.pages.warRoom')" :subtitle="word('subtitle')">
    <template #ways>
      <OpenableLink class="way" to="/strategy/decisions?view=decisions">{{ word('toDecisions') }}</OpenableLink>
    </template>
    <template #actions>
      <UiButton v-if="mayPrepare" variant="primary" @click="dialog.ask(() => forms.begin())">{{ t('strategy.board.form.begin') }}</UiButton>
    </template>
    <CenterRegister opening="band" :stands="204" :label="word('list')" :list="list" :exception="unsettled" :notes="[word('listNote'), ...grid.notes]" :lenses="lenses" :on="filters.state || 'all'" @lens="set({ state: $event === 'all' ? '' : $event })">
      <NothingYet v-if="rows.length === 0" :text="isNarrowed ? t('strategy.parts.region.narrowed') : word('none')">
        <UiButton v-if="isNarrowed" size="sm" @click="clear()">{{ t('strategy.board.showAll') }}</UiButton>
      </NothingYet>
      <DataTable v-else :columns="grid.columns" :rows="rows" :row-to="(row) => sessionAt(row.id)">
        <template #cell-question="{ row }"><span class="what"><strong>{{ isolateFigures(row.question) }}</strong><span>{{ row.kind }}</span></span></template>
        <template #cell-state="{ row }"><StatusChip :class="{ 'sr-only': grid.isQuiet(row, 'state') }" :tone="SESSION_TONES[row.one.state]" :label="row.state" /></template>
        <template #cell-why="{ row }"><span :class="{ 'sr-only': grid.isQuiet(row, 'why') }">{{ row.why }}</span></template>
        <template #cell-called="{ row }">{{ isolateFigures(row.called) }}</template>
        <template #cell-decision="{ row }"><StatusChip :class="{ 'sr-only': grid.isQuiet(row, 'decision') }" :tone="DECISION_TONES[row.one.decision.state]" :label="row.decision" /></template>
      </DataTable>
    </CenterRegister>
    <LegalDialog :dialog="dialog" />
  </StrategyPage>
</template>

<style scoped>
.what { display: flex; flex-direction: column; gap: var(--space-1); }
.what strong { font-weight: 500; }
.what span { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); padding-inline: var(--space-3); font-weight: 500; color: var(--text); text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 0.3em; }
</style>
