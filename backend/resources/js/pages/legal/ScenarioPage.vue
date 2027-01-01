<script setup>
/*
 * One scenario: what it would bring leads, laid out as what it is made of or as the duties it brings. Beside it stands the
 * one thing it waits for, on the signal: what the rules still ask, or the step to the plan. What was supposed and what
 * nobody has stated follow with the way to change them, and one sheet holds the rest.
 *
 * Nothing here has happened. The page says so once, at its head, and nothing on it can be filed,
 * paid or written into a company's record.
 */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AlertBanner from '../../components/AlertBanner.vue';
import AnswerForm from '../../components/legal/scenario/AnswerForm.vue';
import ContestedRules from '../../components/legal/ContestedRules.vue';
import CostsAndDates from '../../components/legal/scenario/CostsAndDates.vue';
import DutiesAsked from '../../components/legal/scenario/DutiesAsked.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import Gripping from '../../components/layout/Gripping.vue';
import FigureTable from '../../components/legal/scenario/FigureTable.vue';
import IfDifferent from '../../components/legal/scenario/IfDifferent.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import PageComing from '../../components/layout/PageComing.vue';
import RecordState from '../../components/legal/RecordState.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import ReliefsAndFindings from '../../components/legal/scenario/ReliefsAndFindings.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import ScenarioAnswer from '../../components/legal/scenario/ScenarioAnswer.vue';
import ScenarioForm from '../../components/legal/scenario/ScenarioForm.vue';
import ScenarioPieces from '../../components/legal/scenario/ScenarioPieces.vue';
import ScenarioRuns from '../../components/legal/scenario/ScenarioRuns.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import UiButton from '../../components/UiButton.vue';
import WhatCouldGoWrong from '../../components/legal/scenario/WhatCouldGoWrong.vue';
import WhatDiffers from '../../components/legal/scenario/WhatDiffers.vue';
import WhatItDoes from '../../components/legal/scenario/WhatItDoes.vue';
import { simulations as api } from '../../api/endpoints.js';
import { figure, isolateFigures } from '../../components/figureText.js';
import { useAct } from '../../composables/useAct.js';
import { sayFiguresAreSupposed, sayReasonAbove } from '../../composables/useEstimates.js';
import { useCompanyResource, useRecordId } from '../../composables/useLegalScope.js';
import { useResource } from '../../composables/useResource.js';
import { formatDate, formatDateTime, formatList } from '../../lib/format.js';
import { inLanguage, nameIn, today } from '../../lib/legalRisk.js';
import { placeName } from '../../lib/legalPlaces.js';
import { aboutWhom, answerInWords, leverInWords, placeCalled, questionInWords, questionsAsked, restated, supposedInWords } from '../../lib/legalScenario.js';
import { unavailableText } from '../../lib/metric.js';
import { formatDecimal } from '../../lib/money.js';
import { barsOf } from '../../lib/scenarioDrawing.js';
import { differences, scenarioTables, whatItDoes, whyNoFigures } from '../../lib/scenarioTables.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();
const id = useRecordId('scenario');
sayFiguresAreSupposed();

const kinds = useResource((signal) => api.kinds(signal), { immediate: true });
const catalogue = computed(() => kinds.data.value);

/* A question that cannot be answered as it stands is still a page: what was asked, and why not. */
const record = useCompanyResource(async (signal) => {
    try {
        return await api.outcome(id.value, signal);
    } catch (cause) {
        const scenario = cause.payload?.data?.scenario;
        if (!scenario) throw cause;

        return { data: null, meta: { scenario }, problems: cause.payload.problems };
    }
}, () => id.value);

const runId = computed(() => Number(route.query.run) || null);
const past = useCompanyResource((signal) => (runId.value ? api.run(id.value, runId.value, signal) : Promise.resolve(null)), () => [id.value, runId.value].join());

const scenario = computed(() => record.data.value?.meta.scenario ?? null);
const answer = computed(() => (runId.value ? past.data.value?.data : record.data.value?.data) ?? null);
const problems = computed(() => record.data.value?.problems ?? []);
const words = (row, key) => inLanguage(locale.value, row?.[key], row?.[`${key}_ar`]);

/* ── What the parts of the page read a figure with ─────────────────────────────────────── */

const named = computed(() => ({ places: [...scenario.value.places, ...(past.data.value?.meta.places ?? [])] }));
const reader = computed(() => ({
    t,
    tn,
    locale: locale.value,
    placeOf: placeCalled(named.value, locale.value),
    companyOf: (company) => words((answer.value?.legs ?? []).find(({ legal_entity_id: one }) => one === company), 'name'),
    money: (metric) => figure(formatDecimal(metric.value, { decimals: metric.decimals, locale: locale.value }), metric.currency),
    charged: (rate) => {
        // An answer from before its words were kept with it is read by the catalogue.
        const listed = catalogue.value.meta.charged_on[rate.charged_on];
        const said = inLanguage(locale.value, rate.charged_on_label ?? listed?.en, rate.charged_on_label_ar ?? listed?.ar);

        // Worded to stand inside a sentence, and here it is a cell.
        return said ? said.charAt(0).toUpperCase() + said.slice(1) : null;
    },
}));

/* ── The answer, and what was supposed to reach it ─────────────────────────────────────── */

const lead = computed(() => answer.value.headline);
const also = computed(() => [
    ...lead.value.also.map((line) => inLanguage(locale.value, line.en, line.ar)),
    // An approved relief is listed further down and in no figure: whether it applies is for a person to decide.
    ...(answer.value.optimization.options.length > 0 ? [t('legal.scenario.reliefs.notTakenOff')] : []),
]);
const isLaidOut = computed(() => barsOf(answer.value, reader.value).length > 0);
/* What is charged at the border is the drawing of the lead, with its rates: it is no table as well. */
const tables = computed(() => scenarioTables(answer.value, reader.value).filter(({ key }) => key !== 'border' || !isLaidOut.value));
const does = computed(() => whatItDoes(answer.value, reader.value));

const facts = computed(() => {
    const { assumptions, answered, as_of: asOf } = answer.value;
    const changes = assumptions.filter(({ kind }) => kind === 'change');
    const currency = assumptions.find(({ kind }) => kind === 'currency')?.value ?? null;
    const has = (kind) => assumptions.some((one) => one.kind === kind);
    const amounts = has('decimal') || has('bands') || has('amounts_by_jurisdiction');

    return [
        { key: 'about', label: t('legal.scenario.about'), value: aboutWhom(scenario.value, { t, locale: locale.value }) },
        { key: 'where', label: t('legal.scenario.where'), value: formatList(scenario.value.places.map((place) => nameIn(placeName(place, locale.value))), locale.value), sentence: true },
        ...(changes.length > 0 ? [{ key: 'levers', label: t('legal.scenario.supposed'), value: formatList(changes.map((one) => leverInWords(one, { t, locale: locale.value })), locale.value), sentence: true }] : []),
        ...assumptions
            .filter(({ kind }) => kind !== 'change' && (kind !== 'currency' || !amounts))
            .map((one) => ({ key: one.input, label: words(one, 'label'), value: supposedInWords(one, { ...reader.value, currency }), sentence: true })),
        ...questionsAsked(answered).map((one) => ({ key: `said-${one.input}`, label: questionInWords(one, { t, locale: locale.value }), value: answerInWords(one, { t, locale: locale.value }), sentence: true })),
        { key: 'rules', label: t('legal.scenario.rulesOn'), value: formatDate(asOf, locale.value) },
    ];
});
const taken = computed(() => {
    const unread = answer.value.answers_nobody_asked_for;

    return [
        ...answer.value.taken_as.map((one) => inLanguage(locale.value, one.en, one.ar)),
        unread.length > 0 && t('legal.scenario.unasked', { answers: formatList(unread.map((one) => nameIn(words(one, 'label'))), locale.value) }),
    ].filter(Boolean);
});

const differing = computed(() => differences(answer.value, reader.value));

/* Why the figure the page leads with is missing is said there, and once. */
const whyNoLead = computed(() => (answer.value?.headline.figure?.state === 'unavailable' ? unavailableText(answer.value.headline.figure, t, locale.value) : null));
sayReasonAbove(whyNoLead);
const noFigures = computed(() => {
    const why = whyNoFigures(answer.value, { t, locale: locale.value });

    return why === whyNoLead.value ? null : why;
});

const open = computed(() => questionsAsked(answer.value.open_questions));

const explained = computed(() => {
    const { coverage } = answer.value.optimization;

    return [
        words(answer.value, 'basis'),
        coverage && unavailableText(coverage, t, locale.value),
        words(scenario.value, 'planning_note'),
        catalogue.value && words(catalogue.value.meta, 'note'),
    ];
});

/* ── What can be done about it ─────────────────────────────────────────────────────────── */

const doing = ref(null);
const mayWrite = computed(() => auth.can('legal.manage_entities'));
const isMine = computed(() => scenario.value?.is_mine === true);
const mayEdit = computed(() => mayWrite.value && scenario.value?.may_edit === true);

/* ── What stands round the answer ──────────────────────────────────────────────────────── */

const mayAct = computed(() => mayEdit.value && !runId.value);
const stepsOn = computed(() => mayAct.value && scenario.value.runnable && ['not_asked', 'rejected', 'approved'].includes(scenario.value.adoption.state));
/** In the order they are taken: the first two stand beside the answer, the others under it. */
const pieces = computed(() => [open.value.length > 0 && 'questions', isMine.value && !runId.value && 'plan', 'supposed', does.value.unknown.length > 0 && 'unknown'].filter(Boolean));
/** The one of them that waits for this reader. */
const signal = computed(() => (open.value.length > 0 && mayAct.value ? 'questions' : pieces.value.includes('plan') && stepsOn.value ? 'plan' : null));
const following = computed(() => pieces.value.slice(2));
const wide = computed(() => (following.value.length === 2 ? { supposed: 7, unknown: 5 } : Object.fromEntries(following.value.map((name) => [name, 12]))));
const round = computed(() => ({
    scenario: scenario.value, signal: signal.value, questions: open.value, facts: facts.value, taken: taken.value, unknown: does.value.unknown, mayEdit: mayEdit.value,
    acts: catalogue.value && mayWrite.value && !runId.value ? {
        change: mayEdit.value,
        copy: t(isMine.value ? 'legal.scenario.form.copy' : 'legal.scenario.form.copyTheirs'),
        instead: answer.value.assumed_answers.length > 0 && mayEdit.value,
    } : {},
}));
const gone = () => router.push({ name: 'legal.simulator' });

/* A run kept before an answer said what happens to profit has nothing to be compared with word for word. */
const cameToTheSame = computed(() => ({ true: 'same', false: 'different' }[past.data.value?.meta.reproduced_exactly] ?? 'earlierForm'));

const again = useAct();
const askToday = () => again.run(async () => {
    await api.save(restated(scenario.value, { asOf: today() }));
    await record.load();
});

function written(saved) {
    if (saved.id === scenario.value.id) record.load();
    else router.push({ name: 'legal.scenario', params: { scenario: saved.id } });
}
</script>

<template>
  <LegalPage :title="isolateFigures(scenario?.name ?? t('legal.scenario.one'))" :subtitle="scenario ? words(scenario, 'scenario_type_label') : null">
    <template v-if="scenario && catalogue && mayWrite && !runId && !answer" #actions>
      <UiButton v-if="mayEdit" variant="secondary" @click="doing = 'change'">{{ t('legal.scenario.form.change') }}</UiButton>
      <UiButton :variant="mayEdit ? 'ghost' : 'secondary'" @click="doing = 'copy'">{{ t(isMine ? 'legal.scenario.form.copy' : 'legal.scenario.form.copyTheirs') }}</UiButton>
    </template>

    <RecordState :resource="record" :title="t('legal.scenario.notHere')" :body="t('legal.scenario.notHereBody')">
      <p v-if="scenario.description" class="words" dir="auto">{{ scenario.description }}</p>

      <!-- A question that cannot be answered as it stands: why, and the way to ask it again. -->
      <Gripping v-if="problems.length > 0 && !runId" form="step">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="t('legal.scenario.blocked')" :wide="12" :grips="grips">
            <ul class="problems"><li v-for="problem in problems" :key="problem.en">{{ isolateFigures(inLanguage(locale, problem.en, problem.ar)) }}</li></ul>
          </Tile>
        </template>
        <template v-if="mayEdit" #beside="{ grips }">
          <Tile rank="signal" :title="t('legal.scenario.plan.askAgain')" :grips="grips">
            <p class="again">{{ t('legal.scenario.askTodayNote') }}</p>
            <div class="acts"><UiButton variant="primary" :loading="again.busy.value" @click="askToday">{{ t('legal.scenario.askToday') }}</UiButton></div>
            <RefusalNote :reasons="again.refusals.value" />
          </Tile>
        </template>
        <ScenarioPieces v-if="isMine" :names="['plan']" :scenario="scenario" :may-edit="mayEdit" @do="doing = $event" @changed="record.load()" @removed="gone" />
      </Gripping>

      <AlertBanner
        v-if="runId && past.data.value"
        tone="info"
        :title="isolateFigures(t('legal.scenario.runs.of', { date: formatDateTime(past.data.value.meta.run.last_ran_at, locale) }))"
        :body="t(`legal.scenario.runs.${cameToTheSame}`)"
      >
        <router-link :to="{ query: {} }" class="link">{{ t('legal.scenario.runs.now') }}</router-link>
      </AlertBanner>
      <StateBlock v-if="runId && past.error.value?.status === 404" state="empty" :title="t('legal.scenario.runs.notHere')" :body="t('legal.place.notHereBody')" :retryable="false">
        <router-link :to="{ query: {} }" class="link">{{ t('legal.scenario.runs.now') }}</router-link>
      </StateBlock>
      <ResourceState v-else-if="runId && !past.isReady.value" :resource="past" :rows="6" />

      <ResourceState v-if="answer" :resource="kinds" :rows="6">
        <template #coming="{ state, closed, again: retry }"><PageComing :state="state" :told="closed" form="step" @retry="retry" /></template>
        <Gripping form="step" :wide="7">
          <template #lead="{ grips }"><ScenarioAnswer :answer="answer" :catalogue="catalogue" :reader="reader" :also="also" :grips="grips" /></template>
          <template #beside="{ grips }"><ScenarioPieces :names="pieces.slice(0, 1)" v-bind="round" :grips="grips" @do="doing = $event" @changed="record.load()" @removed="gone" /></template>
          <template v-if="pieces.length > 1" #default><ScenarioPieces :names="pieces.slice(1, 2)" v-bind="round" @do="doing = $event" @changed="record.load()" @removed="gone" /></template>
        </Gripping>
        <TileGrid v-if="following.length > 0"><ScenarioPieces :names="following" v-bind="round" :wide="wide" @do="doing = $event" @changed="record.load()" @removed="gone" /></TileGrid>

        <p v-if="noFigures" class="quiet">{{ noFigures }}</p>
        <ContestedRules :rules="answer.contested_rules" />
        <Sheet>
          <WhatItDoes :does="does" />
          <WhatDiffers v-for="one in differing" :key="one.key" :difference="one" />
          <SheetPart v-for="table in tables" :key="table.key" :title="table.title" :flush="table.columns.length > 2" :beside="table.columns.length < 3"><FigureTable :table="table" /></SheetPart>
          <DutiesAsked :answer="answer" :catalogue="catalogue" :reader="reader" />
          <CostsAndDates :answer="answer" :scenario="scenario" :reader="reader" :is-past="Boolean(runId)" />
          <WhatCouldGoWrong :answer="answer" :reader="reader" />
          <IfDifferent :answer="answer" :reader="reader" />
          <ReliefsAndFindings :answer="answer" :reader="reader" />
          <SheetPart v-if="scenario.last_run_at" beside :title="t('legal.scenario.runs.title')"><ScenarioRuns :scenario="scenario" :open="runId" /></SheetPart>
        </Sheet>
      </ResourceState>
      <Sheet v-else-if="scenario.last_run_at"><SheetPart beside :title="t('legal.scenario.runs.title')"><ScenarioRuns :scenario="scenario" :open="runId" /></SheetPart></Sheet>

      <!-- The words its answer is read by do not come: what was planned with it and when it was asked stand all the same. -->
      <template v-if="answer && !catalogue && kinds.error.value">
        <TileGrid v-if="isMine && !runId"><ScenarioPieces :names="['plan']" :scenario="scenario" :may-edit="mayEdit" :wide="{ plan: 12 }" @changed="record.load()" @removed="gone" /></TileGrid>
        <Sheet v-if="scenario.last_run_at"><SheetPart beside :title="t('legal.scenario.runs.title')"><ScenarioRuns :scenario="scenario" :open="runId" /></SheetPart></Sheet>
      </template>

      <ExplainNotes v-if="answer" :notes="explained" />

      <template v-if="mayWrite && catalogue">
        <ScenarioForm :open="doing === 'change' || doing === 'copy'" :catalogue="catalogue" :scenario="scenario" :copy="doing === 'copy'" @close="doing = null" @done="written" />
        <AnswerForm v-if="answer" :open="doing === 'answer'" :scenario="scenario" :questions="[...answer.assumed_answers, ...answer.open_questions]" :answered="answer.answered" @close="doing = null" @done="record.load()" />
      </template>
    </RecordState>
  </LegalPage>
</template>

<style scoped>
.link { font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text); text-underline-offset: 4px; }
.words { margin: 0; max-width: 46rem; font-size: var(--type-2); line-height: var(--leading-read); overflow-wrap: anywhere; }
.problems { display: grid; gap: var(--space-3); max-width: 44ch; margin: 0; padding: 0; list-style: none; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.again { max-width: 44ch; margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.acts { margin-block-start: auto; padding-block-start: var(--space-4); }
.quiet { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
</style>
