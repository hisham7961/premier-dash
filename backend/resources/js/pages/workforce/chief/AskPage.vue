<script setup>
/*
 * Asking the Chief of Staff: one field in one's own words, and at once the plan it becomes: what was understood,
 * the one thing that is still to be said, who does what, what waits for what, what it may cost and what is missing.
 *
 * Nothing is kept until it is asked for. What somebody settled on the way goes with the request each time, and is
 * forgotten with the words it belonged to.
 */
import { computed, reactive, ref, useId } from 'vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import KeepPart from '../../../components/workforce/plan/KeepPart.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PlanPart from '../../../components/workforce/plan/PlanPart.vue';
import QuestionPart from '../../../components/workforce/plan/QuestionPart.vue';
import RefusalNote from '../../../components/legal/RefusalNote.vue';
import SaidLines from '../../../components/strategy/SaidLines.vue';
import StateBlock from '../../../components/StateBlock.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiTextArea from '../../../components/UiTextArea.vue';
import WaysPart from '../../../components/workforce/plan/WaysPart.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { andKnown } from '../../../lib/workforce/plans.js';
import { countryOptions } from '../../../lib/countries.js';
import { useAct } from '../../../composables/useAct.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.chief.ask.${key}`, values);
const id = useId();
const office = useWorkforceApi();
const ways = useWorkforceResource((ask) => ask('/playbooks'));
const may = computed(() => ways.data.value?.meta.may.includes('ask') === true);

const request = ref('');
const missing = ref(null);
/** The words the plan in view was made of, what was settled beside them, and the plan. */
const asked = reactive({ words: '', known: {} });
const plan = ref(null);
const { busy, refusals, run } = useAct();
const dialog = useDialog();

const isAnother = computed(() => plan.value !== null && request.value.trim() !== asked.words);
const understood = computed(() => plan.value?.understood ?? null);

/**
 * Sends the words with all that was settled. A plan that was there stays in view until the new one comes. What goes
 * along the next time is what the answer kept of it: a model that was asked once has answered.
 */
async function fetchPlan(words, known) {
    const { data } = await office.post('/ask', { request: words, ...(Object.keys(known).length > 0 ? { known } : {}) });
    Object.assign(asked, { words, known: data.understood.known ?? known });
    plan.value = data;
}

async function send() {
    const words = request.value.trim();
    missing.value = words.length < 3 ? word('missing') : null;
    if (missing.value === null) await run(() => fetchPlan(words, words === asked.words ? asked.known : {}));
}

const settle = (more) => run(() => fetchPlan(asked.words, andKnown(asked.known, more)));
const answer = (more) => fetchPlan(asked.words, andKnown(asked.known, more));
const afresh = () => run(() => fetchPlan(asked.words, {}));

function begin(words, known = {}) {
    request.value = words;
    missing.value = null;

    return run(() => fetchPlan(words, known));
}

const correct = () => dialog.ask(() => {
    const of = (key) => understood.value.inputs.find((one) => one.key === key)?.value;
    const way = ways.data.value.data.find(({ key }) => key === understood.value.playbook);
    const takes = (key) => way?.takes.some((one) => one.key === key);
    const label = (key) => t(`workforce.chief.understood.${key}`);
    const fields = [
        { key: 'playbook', type: 'choice', label: label('playbook'), wide: true, options: ways.data.value.data.map((one) => ({ value: one.key, label: inLocale(one, 'name', locale.value) })) },
        ...(takes('subject') ? [{ key: 'subject', type: 'text', label: label('takes.subject'), wide: true }] : []),
        ...(takes('country') ? [{ key: 'country', type: 'choice', label: label('takes.country'), options: countryOptions(locale.value), wide: true }] : []),
        ...(understood.value.period ? [{ key: 'from', type: 'date', label: label('byPeriod.from') }, { key: 'to', type: 'date', label: label('byPeriod.to') }] : []),
    ];

    return {
        title: label('correct'), body: label('correctBody'), action: word('again'), said: null, fields, held: { playbook: understood.value.playbook, subject: of('subject'), country: of('country'), from: understood.value.period?.from, to: understood.value.period?.to },
        after: () => {},
        send: ({ from, to, playbook, ...body }) => answer({
            ...body, ...(playbook && playbook !== understood.value.playbook ? { playbook } : {}),
            ...(from || to ? { period: { from: from ?? null, to: to ?? null } } : {}),
        }),
    };
}, 'correct');
</script>

<template>
  <WorkforcePage :title="t('workforce.chief.pages.ask')" :subtitle="word('subtitle')">
    <form v-if="may" class="ask" @submit.prevent="send">
      <UiField :label="word('what')" :hint="word('hint')" :error="missing" :for-id="id"><UiTextArea :id="id" v-model="request" class="ask__words" :rows="3" @input="missing = null" @keydown.enter.ctrl.prevent="send" @keydown.enter.meta.prevent="send" /></UiField>
      <div class="ask__foot">
        <UiButton type="submit" variant="primary" :loading="busy">{{ word(plan ? 'again' : 'send') }}</UiButton>
        <UiButton v-if="plan && !isAnother && Object.keys(asked.known).length > 0" variant="ghost" :disabled="busy" @click="afresh">{{ word('afresh') }}</UiButton>
        <p v-if="isAnother" role="status">{{ word('changed') }}</p>
      </div>
      <RefusalNote :reasons="refusals" />
      <div v-if="!plan && !busy" class="ask__examples">
        <span>{{ word('examples') }}</span>
        <UiButton v-for="one in ['launch', 'cash', 'order']" :key="one" size="sm" @click="begin(word(`example.${one}`))">{{ word(`example.${one}`) }}</UiButton>
      </div>
    </form>
    <p v-else-if="ways.data.value" class="ask__closed">{{ word('notYours') }}</p>

    <StateBlock v-if="busy && !plan" state="loading" :rows="6" />
    <div v-if="plan" class="answer" :class="{ 'answer--old': busy || isAnother }" aria-live="polite">
      <WorkforceRegion v-if="plan.question" :title="t('workforce.chief.question.title')"><QuestionPart :question="plan.question" may :send="answer" /></WorkforceRegion>
      <PlanPart :plan="plan" may :busy="busy" @settle="settle">
        <template #correct><UiButton v-if="ways.data.value" class="answer__correct" size="sm" @click="correct">{{ t('workforce.chief.understood.correct') }}</UiButton></template>
      </PlanPart>
      <div v-if="!understood.model" class="model">
        <SaidLines v-if="understood.why_no_model" :said="understood.why_no_model" />
        <template v-else>
          <p>{{ word('modelSays') }}</p>
          <UiButton size="sm" :disabled="busy" @click="settle({ model: true })">{{ word('model') }}</UiButton>
        </template>
      </div>
      <WorkforceRegion v-if="plan.can_begin" :title="t('workforce.chief.keep.title')"><KeepPart :request="asked.words" :known="asked.known" :held="isAnother || busy" /></WorkforceRegion>
    </div>

    <WorkforceRegion v-if="!plan" :title="word('ways')" :subtitle="word('waysSay')" :resource="ways" :rows="6">
      <WaysPart :ways="ways.data.value.data" :may="may" @use="(one) => begin(inLocale(one, 'name', locale), { playbook: one.key })" />
    </WorkforceRegion>
    <FoldedPart v-else-if="ways.data.value" :label="word('ways')"><WaysPart :ways="ways.data.value.data" :may="may" @use="(one) => begin(inLocale(one, 'name', locale), { playbook: one.key })" /></FoldedPart>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.ask { --control-ground: var(--up); display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); padding: var(--space-5); background: var(--tile); border-radius: var(--corner-tile); }
.ask__words { font-size: var(--type-4); line-height: var(--leading-body); }
.ask__foot, .ask__examples { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.ask__foot p { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
.ask__examples span { font-size: var(--type-1); color: var(--text-muted); }
.ask__closed { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.answer { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.answer__correct { margin-block-start: var(--space-3); }
.answer--old > :deep(.plan) { opacity: 0.55; }
.model { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); padding: var(--space-3) var(--space-4); background: var(--tile); border-radius: var(--corner-tile); }
.model p { flex: 1 1 280px; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
