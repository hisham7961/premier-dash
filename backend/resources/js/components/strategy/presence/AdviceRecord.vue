<script setup>
/* One piece of advice: why, what is supposed to come of it, how somebody would see whether it did, its steps, its draft, and the work that came of it. */
import { computed } from 'vue';
import AdviceDraft from './AdviceDraft.vue';
import CenterRegion from '../CenterRegion.vue';
import ConfidenceNote from '../ConfidenceNote.vue';
import DecisionBar from '../DecisionBar.vue';
import FactList from '../../legal/FactList.vue';
import FormerAnswers from '../FormerAnswers.vue';
import LawLink from '../LawLink.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import OpenedRecord from '../know/OpenedRecord.vue';
import RowList from '../../legal/RowList.vue';
import SaidLines from '../SaidLines.vue';
import SaidRecord from '../SaidRecord.vue';
import UiButton from '../../UiButton.vue';
import { calledApart } from '../../../lib/bilingual.js';
import { calledOf, dayOf, labelOf } from '../../../lib/strategy/presence.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf, sentencesOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({ id: { type: Number, required: true } });
const emit = defineEmits(['back']);
const { t, locale } = useI18n();
const center = useStrategyApi();
const word = (key, values) => t(`strategy.presence.advice.${key}`, values);
const day = (value) => dayOf(value, locale.value);
const at = computed(() => `/presence/advice/${props.id}`);
const advice = useStrategyResource((ask) => ask(at.value), { also: () => at.value });
const one = computed(() => advice.data.value?.data ?? null);
const HUES = { proposed: 'amber', taken: 'teal', done: 'teal' };
const state = computed(() => one.value.state.value);
const may = computed(() => useAuthStore().can('strategy.prepare'));
const isLive = computed(() => ['proposed', 'taken'].includes(state.value));
const dialog = useDialog(() => advice.load());

const acts = computed(() => {
    if (!may.value) return [];
    const drop = { key: 'dropped', label: word('drop'), title: word('dropTitle'), reason: true, said: word('isDropped') };
    const take = (label) => ({ key: 'taken', label: word(label), main: true, said: word('isTaken') });

    return {
        proposed: [take('take'), drop], taken: [{ key: 'done', label: word('doneAct'), main: true, said: word('isDone') }, drop], done: [take('takeAgain')], dropped: [take('takeAgain')],
    }[state.value] ?? [];
});
const act = (to, { reason }) => center.post(`${at.value}/state`, { state: to, ...(reason ? { because: reason } : {}) });
const place = computed(() => one.value.place && { label: one.value.place.host, to: one.value.place.kind === 'site' ? `/strategy/presence/${one.value.place.id}` : `/strategy/channels?channel=${one.value.place.id}` });
const facts = computed(() => [
    { key: 'effect', label: word('effect'), value: sentenceOf(one.value.supposed_effect, locale.value), sentence: true, note: word('effectNote') },
    { key: 'measure', label: word('measure'), value: sentenceOf(one.value.how_to_measure, locale.value), sentence: true },
    { key: 'for', label: word('for'), value: place.value?.label ?? null, to: place.value?.to },
    { key: 'products', label: word('products'), value: formatList(calledOf(one.value.offers, advice.data.value.meta?.called, locale.value), locale.value) || null, sentence: true },
]);
const findings = computed(() => one.value.findings.map((row) => ({ key: row.id, name: sentenceOf(row.said, locale.value), to: row.link, about: [row.state.value === 'open' ? null : labelOf(row.state, locale.value)] })));
const tasks = computed(() => one.value.tasks.map((task) => ({
    key: task.id, name: task.title, to: `/legal/inbox?task=${task.id}`,
    about: [task.assigned_to ? word('holds', { name: task.assigned_to }) : word('unheld'), task.target_on ? word('due', { day: day(task.target_on) }) : null],
})));
const give = () => dialog.ask(async () => {
    const people = (await center.get(`${at.value}/people`)).data;

    return {
        title: word('giveTitle'), about: sentenceOf(one.value.said, locale.value), action: word('give'), said: word('given'),
        fields: [{ key: 'assigned_to', type: 'choice', label: word('givenTo'), placeholder: word('nobody'), options: people.map((person) => ({ value: person.id, label: calledApart(person) })) }, { key: 'until', type: 'date', label: word('until') }],
        send: (body) => center.post(`${at.value}/task`, body),
    };
}, 'give');
</script>

<template>
  <OpenedRecord :resource="advice" :back="word('back')" @back="emit('back')">
    <SaidRecord :kind="word('priority', { n: formatNumber(one.priority, { locale }) })" :hue="HUES[state] ?? 'graphite'" :open="state !== 'taken' && state !== 'done'" :said="sentenceOf(one.said, locale)" :line="[labelOf(one.state, locale), labelOf(one.effort, locale)]">
      <p v-if="one.decided_by && ['taken', 'done', 'dropped'].includes(state)" class="said">{{ t('strategy.presence.decidedBy', { state: labelOf(one.state, locale), name: one.decided_by, day: day(one.decided_at) }) }}</p>
      <p v-if="one.because" class="said"><bdi>{{ one.because }}</bdi></p>
      <FormerAnswers :answers="one.answered_before" />
      <SaidLines :said="one.why" :title="word('why')" />
      <ConfidenceNote :confidence="one.confidence" />
      <template v-if="acts.length > 0" #acts><DecisionBar :acts="acts" :act="act" :about="sentenceOf(one.said, locale)" @done="advice.load()" /></template>
      <template #beside>
        <CenterRegion :title="word('steps')">
          <ol class="steps"><li v-for="(step, at) in sentencesOf(one.steps, locale)" :key="step"><b class="num">{{ formatNumber(at + 1, { locale }) }}</b><span>{{ isolateFigures(step) }}</span></li></ol>
          <FactList :facts="facts" />
        </CenterRegion>
      </template>
    </SaidRecord>
    <div class="rest">
    <LawLink v-if="one.asks_the_law || one.law_link" :link="one.law_link" :may="may" :keep="(link) => center.put(`${at}/law-link`, { link })" @done="advice.load()" />
    <AdviceDraft :id="id" :draft="one.draft" @done="advice.load()" />
    <CenterRegion v-if="findings.length > 0 || one.mention_id" :title="word('findings')">
      <RowList v-if="findings.length > 0" :rows="findings" />
      <OpenableLink v-if="one.mention_id" class="way" :to="`/strategy/reputation?mention=${one.mention_id}`">{{ word('toMention') }}</OpenableLink>
    </CenterRegion>
    <CenterRegion :title="word('work')" :is-empty="() => tasks.length === 0" :empty="word('noWork')">
      <template v-if="may && isLive" #actions><UiButton size="sm" :loading="dialog.opening.value === 'give'" @click="give">{{ word('give') }}</UiButton></template>
      <RowList :rows="tasks" />
    </CenterRegion>
    </div>
    <LegalDialog :dialog="dialog" />
  </OpenedRecord>
</template>

<style scoped>
/* What is left of it, two and two. */
.rest { display: grid; gap: var(--space-2); }
@media (min-width: 1080px) { .rest { grid-template-columns: repeat(2, minmax(0, 1fr)); } .rest > :last-child:nth-child(odd) { grid-column: 1 / -1; } }
.said { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
/* What is done one after the other: the number stands large before each. */
.steps { display: grid; gap: var(--space-3); margin: 0 0 var(--space-4); padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text); }
.steps li { display: grid; grid-template-columns: 34px minmax(0, 1fr); align-items: center; gap: var(--space-3); }
.steps b { display: grid; place-items: center; block-size: 34px; border-radius: 50%; background: var(--ring-rest); font-weight: var(--weight-figure); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); }
</style>
