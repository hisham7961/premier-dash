<script setup>
/*
 * What was decided and foretold beside what came of it: whether it was done, the outcome against what was agreed,
 * how the other parts of the center did, how useful the recommendations were, and what was learned.
 */
import { computed } from 'vue';
import CalibrationRows from '../../../components/strategy/board/CalibrationRows.vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DataTable from '../../../components/DataTable.vue';
import FactList from '../../../components/legal/FactList.vue';
import LessonRows from '../../../components/strategy/board/LessonRows.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import RowList from '../../../components/legal/RowList.vue';
import SaidLines from '../../../components/strategy/SaidLines.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import { amountOf, decisionAt, OUTCOME_TONES, titleOf } from '../../../lib/strategy/board.js';
import { asWritten, saidIn } from '../../../lib/bilingual.js';
import { daysOf, pointsOf, sentenceOf } from '../../../lib/strategy/words.js';
import { formatNumber } from '../../../lib/format.js';
import { formatPercent } from '../../../lib/money.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.board.account.${key}`, values);
const read = useStrategyResource((ask) => ask('/accountability'));
const all = computed(() => read.data.value?.data ?? null);
const number = (value) => formatNumber(value, { locale: locale.value });
const counted = (counts) => counts.map((one) => ({ key: one.key, label: sentenceOf(one.name, locale.value), value: number(one.count), sentence: true }));

const columns = computed(() => [['decision', { primary: true, prose: true }], ['expected', { numeric: true, sentence: true }], ['real', { numeric: true, sentence: true }], ['apart', { numeric: true, sentence: true }], ['outcome', { prose: true }]].map(([key, more]) => ({ key, label: word(key), ...more })));
const outcomes = computed(() => all.value.decisions.outcomes.map((one, index) => {
    const amount = (value) => amountOf(value, one.measure, locale.value);

    return {
        id: index, one, decision: one.decision ? titleOf(one.decision, locale.value) : t('strategy.board.notOpen'),
        measure: word('measured', { what: asWritten(saidIn(one.measure.name, locale.value)), days: daysOf({ start: one.from, end: one.to }, locale.value) }),
        expected: amount(one.expected), real: amount(one.after.value) ?? sentenceOf(one.after.why_none, locale.value) ?? t('strategy.parts.notKnown'),
        apart: one.off_percent === null ? amount(one.variance) ?? '' : formatPercent(one.off_percent, { locale: locale.value, signed: true, decimals: 1 }), outcome: sentenceOf(one.outcome_name, locale.value),
        beside: one.beside.length > 0 ? tn('strategy.board.outcome.beside', one.beside.length) : one.beside_withheld ? t('strategy.board.outcome.besideWithheld') : null,
    };
}));
const waiting = computed(() => all.value.decisions.not_measured_yet.map((one) => ({ key: one.id, name: titleOf(one, locale.value), to: decisionAt(one.id), about: [sentenceOf(one.waits_for, locale.value) ?? word('waitsForItsDays'), one.holder ? t('strategy.board.work.forWhom', { name: asWritten(one.holder.name) }) : null] })));
const accounts = computed(() => all.value.accounts.map((one) => ({
    key: one.key, name: sentenceOf(one.title, locale.value), to: one.link,
    about: [one.value === null ? null : pointsOf(one.value, locale.value), sentenceOf(one.why_none, locale.value), ...one.counts.map(({ name, count }) => word('count', { what: sentenceOf(name, locale.value), n: number(count) }))],
})));
</script>

<template>
  <StrategyPage :title="t('strategy.board.pages.accountability')" :subtitle="word('subtitle')">
    <CenterRegion :title="word('done')" :subtitle="word('doneNote')" :resource="read" :rows="6" :withheld="(answer) => answer.data.decisions.some_are_withheld">
      <div class="counts">
        <FactList :facts="counted(all.decisions.carried_out)" />
        <div><FactList :facts="counted(all.decisions.counts)" /><p v-if="outcomes.length > 0" class="note">{{ tn('strategy.board.account.alone', all.decisions.nothing_else_moved) }}</p></div>
      </div>
      <SaidLines v-if="all.could_not_say" tone="danger" :said="all.could_not_say" />
    </CenterRegion>
    <template v-if="all">
      <CenterRegion framed :title="word('outcomes')" :subtitle="sentenceOf(all.is_no_proof, locale)">
        <NothingYet v-if="outcomes.length === 0" :text="word('noOutcomes')" />
        <DataTable v-else :columns="columns" :rows="outcomes" :most="15" :row-to="(row) => (row.one.decision ? `${decisionAt(row.one.decision_id)}?tab=work` : null)">
          <template #cell-decision="{ row }"><span class="what"><strong>{{ isolateFigures(row.decision) }}</strong><span>{{ isolateFigures(row.measure) }}</span></span></template>
          <template #cell-outcome="{ row }"><span class="what"><StatusChip :tone="OUTCOME_TONES[row.one.outcome]" :label="row.outcome" /><span v-if="row.beside">{{ isolateFigures(row.beside) }}</span></span></template>
        </DataTable>
      </CenterRegion>
      <CenterRegion v-if="waiting.length > 0" :title="word('waiting')"><RowList :rows="waiting" /></CenterRegion>
      <CenterRegion :title="word('others')" :subtitle="word('othersNote')">
        <RowList v-if="accounts.length > 0" :rows="accounts" />
        <NothingYet v-else :text="word('noOthers')" />
      </CenterRegion>
      <CenterRegion :title="word('marks')" :subtitle="word('marksNote')">
        <FactList :facts="counted(all.marks)" />
        <CalibrationRows class="under" :calibrations="all.calibrations" @done="read.load()" />
      </CenterRegion>
      <CenterRegion :title="word('lessons')" :subtitle="word('lessonsNote')"><LessonRows leads :lessons="all.lessons" :empty="t('strategy.board.work.noLessons')" @done="read.load()" /></CenterRegion>
    </template>
  </StrategyPage>
</template>

<style scoped>
.counts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr)); gap: var(--space-3) var(--space-6); }
.note { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.under { margin-block-start: var(--space-3); }
.what { display: flex; flex-direction: column; align-items: start; gap: var(--space-1); }
.what > span { font-size: var(--type-1); line-height: var(--leading-body); }
</style>
