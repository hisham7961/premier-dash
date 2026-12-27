<script setup>
/*
 * The work and what came of it: tasks, what was agreed against what was measured, and what people made of the
 * difference. A figure that was not read yet is not known, and no nought.
 */
import { computed } from 'vue';
import WorkBehind from '../../workforce/shared/WorkBehind.vue';
import CenterRegion from '../CenterRegion.vue';
import DataTable from '../../DataTable.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import RowList from '../../legal/RowList.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { daysOf, sentenceOf } from '../../../lib/strategy/words.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { formatPercent } from '../../../lib/money.js';
import { isolateFigures } from '../../figureText.js';
import { labelOf, measuredOf, READING_TONES } from '../../../lib/strategy/chances.js';
import { useChanceForms } from '../../../composables/useChanceForms.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({ one: { type: Object, required: true } });
const emit = defineEmits(['ask']);
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.work.${key}`, values);
const day = (value) => (value ? formatDate(value, locale.value) : null);

const follow = useStrategyResource((ask) => ask(`/opportunities/${props.one.id}/follow-up`), { also: () => [props.one.id, props.one.revision] });
const dialog = useDialog(() => follow.load());
const forms = useChanceForms({ options: () => [], people: { value: [] }, offers: { value: [] } });

const tasks = computed(() => props.one.tasks.map((task) => ({
    key: task.id, name: task.title, to: task.is_mine ? `/legal/inbox?task=${task.id}` : null,
    about: [task.assigned_to ? word('forWhom', { name: asWritten(task.assigned_to) }) : word('forNobody'), task.target_on ? word('due', { day: day(task.target_on) }) : null], done: task.state === 'done',
})));

const amount = (value, { currency }) => measuredOf(value, currency, locale.value);
const columns = computed(() => [['on', { primary: true }], ['expected', { numeric: true, sentence: true }], ['measured', { numeric: true, sentence: true }], ['state', { prose: true }]].map(([key, more]) => ({ key, label: word(`columns.${key}`), ...more })));
const gapOf = (variance, measure) => (variance ? word('apart', { amount: amount(variance.value, measure), percent: variance.percent === null ? '' : formatPercent(variance.percent, { locale: locale.value, signed: true, decimals: 1 }) }) : null);
const pointsOf = (measure) => measure.checkpoints.map(({ on, expected, low, high, reading }) => ({
    id: on, on: day(on), expected: amount(expected, measure), range: word('range', { low: amount(low, measure), high: amount(high, measure) }),
    measured: reading ? amount(reading.value, measure) ?? t('strategy.parts.notKnown') : word('notYet'), apart: gapOf(reading?.variance, measure),
    reading, why: sentenceOf(reading?.why_none, locale.value), how: reading?.note ?? null,
}));
const baselineOf = ({ baseline, ...measure }) => (baseline.value !== null
    ? word('before', { value: amount(baseline.value, measure), days: daysOf({ start: baseline.days[0], end: baseline.days[1] }, locale.value) })
    : sentenceOf(baseline.why_none, locale.value) ?? word('noBefore'));
const openDays = (measure) => measure.checkpoints.filter(({ reading }) => !reading || reading.value === null).map(({ on }) => ({ value: on, label: day(on) }));
const countIt = (measure) => dialog.ask(() => forms.counted(props.one, { ...measure, days: openDays(measure) }));

const reviews = (answer) => answer.data.reviews.map((one) => ({
    key: one.id, name: word('reviewOf', { kind: labelOf(one.kind, locale.value), day: day(one.on) }), state: one.outcome ? labelOf(one.outcome, locale.value) : null, tone: 'neutral', quote: one.lesson,
    about: [
        word('reasons', { of: formatList(one.reasons.map(asWritten), locale.value) }), one.chosen ? word('chosen', { what: labelOf(one.chosen, locale.value) }) : null,
        one.stood.length > 0 ? tn('strategy.chances.work.stood', one.stood.length, { of: formatList(one.stood.map(({ state, on }) => word('stoodOne', { state: labelOf(state, locale.value), day: day(on) })), locale.value) }) : null,
        one.next_review_on ? word('nextReview', { day: day(one.next_review_on) }) : null, one.by ? word('by', { name: asWritten(one.by) }) : null,
    ],
}));
const mayReview = computed(() => props.one.may.prepare && ['in_progress', 'completed', 'abandoned', 'outcome_review'].includes(props.one.stage.value));
const isTheEnd = computed(() => ['abandoned', 'outcome_review'].includes(props.one.stage.value));
</script>

<template>
  <CenterRegion :title="word('tasks')" :subtitle="word('tasksNote')">
    <template v-if="one.may.prepare && !one.is_settled" #actions><UiButton size="sm" @click="emit('ask', 'task')">{{ t('strategy.chances.form.task') }}</UiButton></template>
    <RowList v-if="tasks.length > 0" :rows="tasks" />
    <NothingYet v-else :text="word('noTasks')" />
    <WorkBehind :tasks="one.tasks" />
  </CenterRegion>

  <CenterRegion :title="word('measures')" :subtitle="word('measuresNote')" :resource="follow" :withheld="(answer) => answer.data.withheld">
    <template #default="{ answer }">
      <NothingYet v-if="answer.data.measures.length === 0" :text="answer.data.withheld ? t('strategy.parts.region.withheld') : word('noMeasures')" />
      <section v-for="measure in answer.data.measures" :key="measure.key" class="measure">
        <div class="measure__head">
          <h3><bdi>{{ measure.name }}</bdi></h3>
          <UiButton v-if="measure.is_counted_by_hand && one.may.prepare && one.may.see_money && answer.data.is_followed && openDays(measure).length > 0" size="sm" :aria-label="word('countOf', { what: measure.name })" @click="countIt(measure)">{{ word('count') }}</UiButton>
        </div>
        <p class="note">{{ isolateFigures(baselineOf(measure)) }} {{ isolateFigures(tn(`strategy.chances.work.${measure.is_counted_by_hand ? 'byHand' : 'byItself'}`, measure.over_days)) }}</p>
        <DataTable :columns="columns" :rows="pointsOf(measure)">
          <template #cell-expected="{ row }"><span class="wide">{{ isolateFigures(row.expected) }}</span><small class="line">{{ isolateFigures(row.range) }}</small></template>
          <template #cell-measured="{ row }"><span class="wide">{{ isolateFigures(row.measured) }}</span><small v-if="row.apart" class="line">{{ isolateFigures(row.apart) }}</small></template>
          <template #cell-state="{ row }"><StatusChip v-if="row.reading" :tone="READING_TONES[row.reading.state.value]" :label="labelOf(row.reading.state, locale)" /><span v-if="row.why" class="line">{{ row.why }}</span><span v-if="row.how" class="line"><bdi>{{ row.how }}</bdi></span></template>
        </DataTable>
      </section>
      <OpenableLink v-if="answer.data.paper_version" class="way" :to="`/strategy/papers/${answer.data.paper_version.paper_id}?version=${answer.data.paper_version.version}`">{{ word('toPaper') }}</OpenableLink>
    </template>
  </CenterRegion>

  <CenterRegion :title="word('reviews')" :subtitle="word('reviewsNote')" :resource="follow">
    <template v-if="mayReview" #actions><UiButton size="sm" @click="emit('ask', 'review', isTheEnd)">{{ t(`strategy.chances.form.${isTheEnd ? 'outcome' : 'progress'}`) }}</UiButton></template>
    <template #default="{ answer }"><RowList v-if="answer.data.reviews.length > 0" :rows="reviews(answer)" /><NothingYet v-else :text="word('noReviews')" /></template>
  </CenterRegion>
  <LegalDialog :dialog="dialog" />
</template>

<style scoped>
.measure + .measure { margin-block-start: var(--space-5); }
.measure__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.measure h3 { margin: 0; font-size: var(--type-2); font-weight: 500; }
.note { margin: var(--space-1) 0 var(--space-2); max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.wide { display: block; }
.line { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
