<script setup>
/*
 * Asking the Chief of Staff: the request in one's own words, in large letters on ink, and beside it a few that can be asked with one press.
 * Then the plan answers in their place: with the one thing it still has to know, or with who does it, what it costs and the way to ask for
 * it. What was understood stands under the words it was taken from; what is missing, the limits and the parts follow.
 *
 * Nothing is kept until it is asked for. What somebody settled on the way goes with the request each time, and is
 * forgotten with the words it belonged to.
 */
import { computed, reactive, ref, useId } from 'vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import MissingPart from '../../../components/workforce/plan/MissingPart.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import PlanAnswer from '../../../components/workforce/plan/PlanAnswer.vue';
import PlanSteps from '../../../components/workforce/plan/PlanSteps.vue';
import RefusalNote from '../../../components/legal/RefusalNote.vue';
import SaidLines from '../../../components/strategy/SaidLines.vue';
import TermsPart from '../../../components/workforce/plan/TermsPart.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiTextArea from '../../../components/UiTextArea.vue';
import UnderstoodPart from '../../../components/workforce/plan/UnderstoodPart.vue';
import WaysAtOnce from '../../../components/workforce/plan/WaysAtOnce.vue';
import WaysPart from '../../../components/workforce/plan/WaysPart.vue';
import WayTo from '../../../components/workforce/shared/WayTo.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { atOnce, EXAMPLES } from '../../../lib/workforce/ways.js';
import { andKnown } from '../../../lib/workforce/plans.js';
import { countryOptions } from '../../../lib/countries.js';
import { useAct } from '../../../composables/useAct.js';
import { useComing } from '../../../composables/useComing.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.chief.ask.${key}`, values);
const id = useId();
const office = useWorkforceApi();
const ways = useWorkforceResource((ask) => ask('/playbooks'));
const isComing = useComing(ways);
const may = computed(() => ways.data.value?.meta.may.includes('ask') === true);

const request = ref('');
const missing = ref(null);
/** The words the plan in view was made of, what was settled beside them, and the plan. */
const asked = reactive({ words: '', known: {} });
const plan = ref(null);
const { busy, refusals, run } = useAct();
const dialog = useDialog();

const isAnother = computed(() => plan.value !== null && request.value.trim() !== asked.words);
/** On a phone the answer stands under the words at once, and what was understood waits behind its name. */
const isRoomy = globalThis.matchMedia?.('(min-width: 900px)').matches ?? true;
const few = computed(() => (may.value ? atOnce(ways.data.value.data) : []));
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

const use = (one) => begin(inLocale(one, 'name', locale.value), { playbook: one.key });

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
    <Gripping v-if="may" form="step" :rows="[200, 160]">
      <template #lead="{ grips }">
        <Tile rank="lead" :wide="12" :title="word('what')" :grips="grips">
          <form class="ask" @submit.prevent="send">
            <UiField class="ask__field" :label="word('what')" :error="missing" :for-id="id"><UiTextArea :id="id" v-model="request" class="ask__words" :rows="plan ? 1 : 3" :placeholder="word('hint')" :dir="request !== '' ? 'auto' : locale === 'ar' ? 'rtl' : 'ltr'" @input="missing = null" @keydown.enter.ctrl.prevent="send" @keydown.enter.meta.prevent="send" /></UiField>
            <div class="ask__foot">
              <UiButton type="submit" :variant="plan && !isAnother ? 'secondary' : 'signal'" :loading="busy">{{ word(plan ? 'again' : 'send') }}</UiButton>
              <UiButton v-if="plan && !isAnother && Object.keys(asked.known).length > 0" variant="ghost" :disabled="busy" @click="afresh">{{ word('afresh') }}</UiButton>
              <p v-if="isAnother" role="status">{{ word('changed') }}</p>
            </div>
            <RefusalNote :reasons="refusals" />
          </form>
          <div v-if="!plan && !busy" class="examples">
            <p>{{ word('examples') }}</p>
            <UiButton v-for="one in Object.keys(EXAMPLES)" :key="one" size="sm" @click="begin(word(`example.${one}`))">{{ word(`example.${one}`) }}</UiButton>
          </div>
          <details v-if="plan" class="taken" :class="{ 'is-past': busy || isAnother }" :open="isRoomy || understood.outside.length > 0">
            <summary><h3>{{ t('workforce.chief.understood.title') }}</h3></summary>
            <div class="taken__in">
              <UnderstoodPart v-if="understood.purpose || understood.outside.length > 0" :plan="plan" />
              <UiButton v-if="ways.data.value" size="sm" @click="correct">{{ t('workforce.chief.understood.correct') }}</UiButton>
              <div v-if="!understood.model" class="model">
                <SaidLines v-if="understood.why_no_model" :said="understood.why_no_model" />
                <template v-else>
                  <p>{{ word('modelSays') }}</p>
                  <UiButton size="sm" variant="ghost" :disabled="busy" @click="settle({ model: true })">{{ word('model') }}</UiButton>
                </template>
              </div>
            </div>
          </details>
        </Tile>
      </template>
      <template v-if="plan || busy || few.length > 0" #beside="{ grips }">
        <PlanAnswer v-if="plan" aria-live="polite" :plan="plan" :request="asked.words" :known="asked.known" :held="isAnother || busy" :past="isAnother" :answer="answer" :grips="grips" />
        <Tile v-else-if="busy" :wide="12" :title="t('workforce.chief.plan.title')" :grips="grips" loading />
        <WaysAtOnce v-else :ways="few" :grips="grips" @use="use" />
      </template>
      <Tile v-if="plan && plan.steps.length > 0" :class="{ 'is-past': busy || isAnother }" :wide="12" :title="t('workforce.chief.terms.limits')"><TermsPart :plan="plan" rest /></Tile>
    </Gripping>
    <Tile v-else-if="ways.data.value" rank="lead" :wide="12" :title="word('what')">
      <p class="closed">{{ word('notYours') }}</p>
      <WayTo class="closed__way" to="/workforce/projects">{{ t('workforce.chief.pages.projects') }}</WayTo>
    </Tile>
    <PageComing v-else-if="isComing" state="loading" form="lead" :rows="[410]" />

    <div v-if="plan && plan.steps.length > 0" class="rest" :class="{ 'is-past': busy || isAnother }">
      <Tile :wide="12" :title="t('workforce.chief.missing.title')"><MissingPart :plan="plan" may :busy="busy" @settle="settle" /></Tile>
      <Tile :wide="12" :title="t('workforce.chief.plan.title')"><PlanSteps :plan="plan" /></Tile>
    </div>

    <WorkforceRegion v-if="!plan" plain :title="word('ways')" :subtitle="word('waysSay')" :resource="ways" :rows="6">
      <WaysPart :ways="ways.data.value.data" :may="may" @use="use" />
    </WorkforceRegion>
    <FoldedPart v-else-if="ways.data.value" :label="word('ways')"><WaysPart :ways="ways.data.value.data" :may="may" @use="use" /></FoldedPart>
    <LegalDialog :dialog="dialog" />
  </WorkforcePage>
</template>

<style scoped>
.ask { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
/* The name of the piece is the name of the box. */
.ask__field > :deep(.field__label) { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); }
/* The words are what leads: large, on the ink itself, over one line that says where to write. */
.ask__words { padding: 0 0 var(--space-3); border: 0; border-block-end: 1px solid var(--well-rim); border-radius: 0; background: none; box-shadow: none; font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-name); field-sizing: content; resize: none; }
.ask__words[rows='3'] { min-block-size: calc(2lh + var(--space-3)); }
.ask__words:hover:not(:disabled) { background: none; }
.ask__words:focus { outline: 0; border-color: var(--signal); border-radius: 0; box-shadow: 0 1px 0 0 var(--signal); }
.ask__words::placeholder { color: var(--text-3); font-weight: var(--weight-text); }
.ask__foot { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.ask__foot p, .model p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.examples { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-5); }
.examples p { flex: 1 0 100%; margin: 0; font-size: var(--type-1); color: var(--text-2); }
.taken { margin-block-start: var(--space-4); }
.taken summary { display: flex; align-items: center; gap: var(--space-2); min-block-size: 44px; cursor: pointer; }
.taken__in { display: grid; grid-template-columns: minmax(0, 1fr); justify-items: start; gap: var(--space-3); margin-block-start: var(--space-2); }
.taken h3 { margin: 0; font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); }
.taken__in > :deep(.facts) { inline-size: 100%; }
.model { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); }
.model p { flex: 1 1 280px; }
.closed { max-inline-size: 36ch; margin: 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); }
.closed__way { align-self: start; margin-block-start: var(--space-4); }
.rest > :deep(*) { grid-column: auto; }
.rest { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.is-past { opacity: 0.55; }
@media (max-width: 640px) { .ask__words { font-size: var(--type-4); } }
</style>
