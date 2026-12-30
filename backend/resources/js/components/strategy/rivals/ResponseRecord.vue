<script setup>
/* One answer from the choice to what came of it. What was expected on the day it was chosen stays as it was. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DataTable from '../../DataTable.vue';
import DecisionBar from '../DecisionBar.vue';
import EffectFigures from './EffectFigures.vue';
import FactList from '../../legal/FactList.vue';
import FigureValue from '../../FigureValue.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import NothingYet from '../../legal/NothingYet.vue';
import RecordState from '../../legal/RecordState.vue';
import SaidLines from '../SaidLines.vue';
import SaidRecord from '../SaidRecord.vue';
import StageBar from '../StageBar.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { daysOf, sentenceOf } from '../../../lib/strategy/words.js';
import { formatDate } from '../../../lib/format.js';
import { labelOf } from '../../../lib/strategy/rivals.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useRivalForms } from '../../../composables/useRivalForms.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({ id: { type: String, required: true } });
const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const { today } = useRivalForms();
const answer = useStrategyResource((ask) => ask(`/rival-responses/${props.id}`), { also: () => props.id });
const one = computed(() => answer.data.value?.data ?? null);
const word = (key, values) => t(`strategy.rivals.answers.${key}`, values);
const day = (value) => (value ? formatDate(value, locale.value) : null);
const state = computed(() => one.value.state.value);
const HUES = { chosen: 'sky', carried_out: 'amber', looked_at: 'teal' };
const steps = computed(() => ['chosen', 'carried_out', 'looked_at'].map((key) => ({ key, label: t(`strategy.rivals.words.response_states.${key}`) })));

const who = (name, on) => (on ? [name ? asWritten(name) : null, day(on)].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ') : null);
const facts = computed(() => {
    const line = (key, value, more = {}) => ({ key, label: word(key), value, sentence: true, ...more });

    return [
        line('about', sentenceOf(one.value.about, locale.value), { to: one.value.change_id ? `/strategy/changes?change=${one.value.change_id}` : `/strategy/changes?outlook=${one.value.outlook_id}` }),
        line('because', asWritten(one.value.because)), line('success', one.value.success ? asWritten(one.value.success) : null), line('metric', one.value.metric ? word(`metrics.${one.value.metric}`) : word('noMetric')),
        line('chosenOn', who(one.value.chosen_by, one.value.chosen_at)), line('reviewOn', day(one.value.review_on)),
        line('carriedOut', who(one.value.carried_out_by, one.value.carried_out_on), { note: one.value.carried_out_note }), line('lookedAt', who(one.value.looked_at_by, one.value.looked_at_on)),
        line('lesson', one.value.lesson ? asWritten(one.value.lesson) : null),
    ];
});
const lesson = { key: 'lesson', type: 'long', label: word('lesson'), required: true };
const acts = computed(() => (!auth.can('strategy.prepare') ? [] : [
    state.value === 'chosen' ? { key: 'carried_out', label: word('carry'), main: true, body: word('carryNote'), fields: [{ key: 'on', type: 'date', label: word('carriedOn'), required: true, start: today() }, { key: 'note', type: 'long', label: word('whatWasDone') }] } : null,
    state.value === 'carried_out' ? { key: 'looked_at', label: word('look'), main: true, body: word('lookNote'), fields: [{ ...lesson, hint: word('lessonHint') }] } : null,
    state.value === 'chosen' ? { key: 'dropped', label: word('drop'), body: word('dropNote'), danger: true, fields: [{ ...lesson, label: word('whyDropped') }] } : null,
].filter(Boolean)));

const KIND = { margin_percent: 'percent', qty_ordered: 'quantity' };
const outcome = computed(() => one.value.outcome);
const kind = computed(() => KIND[outcome.value.metric] ?? 'money');
const columns = computed(() => [
    { key: 'name', label: word('company'), primary: true }, { key: 'before', label: word('before'), numeric: true, sentence: true }, { key: 'after', label: word('after'), numeric: true, sentence: true }, { key: 'percent', label: word('moved'), numeric: true, sentence: true },
]);
</script>

<template>
  <RecordState :resource="answer" :title="word('missing')" :body="word('missingBody')">
    <template v-if="one">
      <SaidRecord :kind="labelOf(one.state, locale) ?? t(`strategy.rivals.words.response_states.${state}`)" :hue="HUES[state] ?? 'graphite'" :open="state !== 'looked_at'" :said="labelOf(one.chosen, locale)">
        <StageBar class="full" :steps="steps" :at="state === 'dropped' ? 'chosen' : state" :stopped="state === 'dropped'" />
        <FactList class="full" :facts="facts" />
        <template v-if="acts.length > 0" #acts><DecisionBar :acts="acts" :act="(to, body) => center.patch(`/rival-responses/${id}`, { state: to, ...body })" @done="answer.load()" /></template>
        <template v-if="outcome || one.tasks.length > 0" #beside>
          <CenterRegion v-if="outcome" :title="word('outcome')">
            <NothingYet v-if="outcome.why_none" :text="sentenceOf(outcome.why_none, locale)" />
            <template v-else>
              <p class="note">{{ word('outcomeOf', { metric: word(`metrics.${outcome.metric}`), before: daysOf(outcome.spans.before, locale), after: daysOf(outcome.spans.after, locale) }) }}</p>
              <DataTable :columns="columns" :rows="outcome.accounts.map((row, at) => ({ ...row, id: at, name: row.name ?? word('allTogether') }))">
                <template v-for="key in ['before', 'after']" :key="key" #[`cell-${key}`]="{ row }"><FigureValue :metric="row[key]" :kind="kind" /></template>
                <template #cell-percent="{ row }"><FigureValue :metric="row.percent" kind="percent" /></template>
              </DataTable>
            </template>
            <SaidLines :said="outcome.said" />
          </CenterRegion>
          <CenterRegion v-if="one.tasks.length > 0" :title="word('tasks')">
            <ul class="tasks"><li v-for="task in one.tasks" :key="task.id"><bdi>{{ task.title }}</bdi><span v-if="task.target_on">{{ word('dueOn', { day: day(task.target_on) }) }}</span></li></ul>
          </CenterRegion>
        </template>
      </SaidRecord>

      <NothingYet v-if="one.effect_is_withheld" :text="word('effectWithheld')" />
      <FoldedPart v-if="one.effect" :label="word('then')"><EffectFigures :effect="one.effect" /></FoldedPart>
    </template>
  </RecordState>
</template>

<style scoped>
.full { justify-self: stretch; }
.full + .full { margin-block-start: var(--space-2); }
.note { margin: 0 0 var(--space-2); max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); }
.tasks { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.tasks li { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-3); }
.tasks span { color: var(--text-3); }
</style>
