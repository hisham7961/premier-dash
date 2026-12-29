<script setup>
/*
 * One statement about the company: what it says, who says so since when, what it rests on, what was said in
 * its place before, and what can be done about it. A correction takes its place and leaves it readable.
 */
import { computed } from 'vue';
import DecisionBar from '../DecisionBar.vue';
import FactList from '../../legal/FactList.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import OpenedRecord from './OpenedRecord.vue';
import PageSection from '../../PageSection.vue';
import RecordHead from './RecordHead.vue';
import RecordSides from './RecordSides.vue';
import RowList from '../../legal/RowList.vue';
import UiButton from '../../UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { countryName, languageName } from '../../../lib/countries.js';
import { formatDate, formatDateTime, formatFacts } from '../../../lib/format.js';
import { NEVER_OUTSIDE, WRITTEN } from '../../../lib/strategy/know.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useKnow } from '../../../composables/useKnow.js';
import { useStatementForm } from '../../../composables/useStatementForm.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({ id: { type: Number, required: true } });
const emit = defineEmits(['back', 'open', 'changed']);
const { t, locale } = useI18n();
const know = useKnow();
const api = useStrategyApi();
const fact = useStrategyResource((ask) => ask(`/facts/${props.id}`), { also: () => props.id });
const form = useStatementForm(know);

function again(answer) {
    emit('changed');
    // What took its place is the one to read now.
    if (answer?.data?.id && answer.data.id !== props.id) emit('open', answer.data.id);
    else fact.load();
}
const dialog = useDialog(again);

const word = (key, more) => t(`strategy.know.fact.${key}`, more);
const one = computed(() => fact.data.value?.data ?? null);
const said = computed(() => (one.value === null ? null : know.wordsOf(one.value)));
const mayBePublic = computed(() => !NEVER_OUTSIDE.includes(one.value.section));
const isPrice = computed(() => one.value.section === 'offers');

const facts = computed(() => [
    ...said.value.notes.map((note, index) => ({ key: `note-${index}`, label: word('also'), value: note, sentence: true })),
    { key: 'origin', label: word('origin'), value: know.nameOf('origins', one.value.origin) },
    { key: 'by', label: word('statedBy'), value: one.value.stated_by?.name },
    { key: 'on', label: word('saidOn'), value: formatDate(one.value.said_on, locale.value) },
    { key: 'again', label: word('foundAgain'), value: one.value.last_found_on === one.value.said_on ? null : formatDate(one.value.last_found_on, locale.value) },
    { key: 'decided', label: word('decided'), value: one.value.decided_by ? formatFacts([asWritten(one.value.decided_by.name), formatDateTime(one.value.decided_at, locale.value)], locale.value) : null, sentence: true },
    { key: 'because', label: word('because'), value: one.value.because },
    { key: 'market', label: word('market'), value: one.value.market ? countryName(one.value.market, locale.value) : null },
    { key: 'language', label: word('language'), value: one.value.language ? languageName(one.value.language, locale.value) : null },
    { key: 'public', label: word('public'), value: word(one.value.is_public ? 'isPublic' : mayBePublic.value ? 'isNotPublic' : 'neverPublic'), sentence: true },
]);

const acts = computed(() => {
    if (!know.may.value.profile) return [];
    const { state } = one.value;

    return [
        state === 'proposed' ? { key: 'confirm', label: t('strategy.know.decide.confirm'), main: true } : null,
        state === 'proposed' ? { key: 'refuse', label: t('strategy.know.decide.refuse'), danger: true, reason: true, body: word('refuseBody') } : null,
        state === 'confirmed' && mayBePublic.value && !isPrice.value ? { key: 'public', label: word(one.value.is_public ? 'closePublic' : 'openPublic') } : null,
        ['confirmed', 'proposed'].includes(state) ? {
            key: 'ask', label: word('ask'), title: word('askTitle'), body: word('askBody'), action: word('askAct'), said: word('asked'),
            fields: [{ key: 'text', type: 'long', required: true, label: word('askText') }, { key: 'target_on', type: 'date', label: word('askUntil') }],
        } : null,
        state === 'confirmed' ? { key: 'withdraw', label: word('withdraw'), danger: true, reason: true, body: word('withdrawBody') } : null,
    ].filter(Boolean);
});

const act = (key, body) => ({
    confirm: () => api.post('/facts/decisions', { decisions: [{ id: props.id, is_so: true }] }),
    refuse: () => api.post('/facts/decisions', { decisions: [{ id: props.id, is_so: false }], because: body.reason }),
    public: () => api.put(`/facts/${props.id}/public`, { is_public: !one.value.is_public }),
    ask: () => api.post(`/facts/${props.id}/ask`, body),
    withdraw: () => api.post(`/facts/${props.id}/withdraw`, { because: body.reason }),
})[key]();

const TONES = { proposed: 'warning', confirmed: 'positive' };
const history = computed(() => one.value.history.map((before) => {
    const words = know.wordsOf(before);

    return {
        key: before.id, id: before.id, name: words.text ?? t('strategy.parts.notKnown'), state: know.nameOf('fact_states', before.state), tone: TONES[before.state] ?? 'neutral',
        about: [formatFacts([know.nameOf('origins', before.origin), before.stated_by?.name ? asWritten(before.stated_by.name) : null, formatDate(before.said_on, locale.value)], locale.value)],
        quote: before.because,
    };
}));
const tasks = computed(() => one.value.tasks.map((task) => ({
    key: task.id, name: task.title, to: `/legal/inbox?task=${task.id}`,
    about: [task.assigned_to ? word('taskOf', { name: asWritten(task.assigned_to) }) : word('taskOfNobody'), task.target_on ? word('taskUntil', { day: formatDate(task.target_on, locale.value) }) : null],
})));
</script>

<template>
  <OpenedRecord :resource="fact" :back="word('back')" @back="emit('back')">
    <template v-if="one">
      <RecordSides :evidence="one.evidence">
        <RecordHead :name="said.text ?? t('strategy.parts.notKnown')" :about="said.title" :state="one.state" :state-name="know.nameOf('fact_states', one.state)" :standing="one.is_disputed ? 'conflicting' : one.standing" :why="one.found_as ? [one.found_as] : []">
          <template v-if="one.is_disputed" #draw><p class="disputed">{{ word('disputed') }}</p></template>
          <div class="acts">
            <UiButton v-if="know.may.value.profile && one.state === 'confirmed' && WRITTEN.includes(one.section)" class="acts__first" :loading="dialog.opening.value !== null" @click="dialog.ask(form.correct(one))">{{ word('correct') }}</UiButton>
            <DecisionBar :acts="acts" :act="act" @done="again(null)" />
          </div>
        </RecordHead>
        <PageSection :title="word('about')"><FactList :facts="facts" /></PageSection>
        <PageSection v-if="history.length > 0" :title="word('history')" :subtitle="word('historyNote')">
          <RowList :rows="history"><template #acts="{ row }"><UiButton size="sm" variant="ghost" @click="emit('open', row.id)">{{ word('open') }}</UiButton></template></RowList>
        </PageSection>
        <template v-if="tasks.length > 0" #beside><PageSection :title="word('tasks')"><RowList :rows="tasks" /></PageSection></template>
      </RecordSides>
    </template>
    <LegalDialog :dialog="dialog" />
  </OpenedRecord>
</template>

<style scoped>
.disputed { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.acts { display: flex; flex-wrap: wrap; align-items: flex-start; gap: var(--space-2); }
@media (pointer: coarse) { .acts__first { min-height: 44px; } }
</style>
