<script setup>
/*
 * One scenario: what it would bring, what was supposed to say so, and what is still not known.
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
import FactList from '../../components/legal/FactList.vue';
import FigureStrip from '../../components/FigureStrip.vue';
import FigureTable from '../../components/legal/scenario/FigureTable.vue';
import IfDifferent from '../../components/legal/scenario/IfDifferent.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import PageSection from '../../components/PageSection.vue';
import PlanStanding from '../../components/legal/scenario/PlanStanding.vue';
import RecordState from '../../components/legal/RecordState.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import ReliefsAndFindings from '../../components/legal/scenario/ReliefsAndFindings.vue';
import ResourceState from '../../components/ResourceState.vue';
import ScenarioForm from '../../components/legal/scenario/ScenarioForm.vue';
import ScenarioRuns from '../../components/legal/scenario/ScenarioRuns.vue';
import StatusChip from '../../components/StatusChip.vue';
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
import { aboutWhom, answerInWords, leverInWords, placeCalled, questionInWords, questionsAsked, restated, standingOf, STANDING_TONES, supposedInWords } from '../../lib/legalScenario.js';
import { unavailableText } from '../../lib/metric.js';
import { formatDecimal } from '../../lib/money.js';
import { differences, scenarioTables, whyNoFigures } from '../../lib/scenarioTables.js';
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
const tables = computed(() => scenarioTables(answer.value, reader.value));

// What stands beside the lead, unless a table below holds the same figures.
const beside = computed(() => (tables.value.some(({ key }) => key === 'border') ? [] : lead.value.beside.map((one, at) => ({ key: at, label: words(one, 'label'), metric: one.figure }))));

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
const standing = computed(() => standingOf(scenario.value));
const mayEdit = computed(() => mayWrite.value && scenario.value?.may_edit === true);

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
    <template v-if="scenario && catalogue && mayWrite && !runId" #actions>
      <UiButton v-if="mayEdit" variant="secondary" @click="doing = 'change'">{{ t('legal.scenario.form.change') }}</UiButton>
      <UiButton :variant="mayEdit ? 'ghost' : 'secondary'" @click="doing = 'copy'">{{ t(isMine ? 'legal.scenario.form.copy' : 'legal.scenario.form.copyTheirs') }}</UiButton>
    </template>

    <RecordState :resource="record" :title="t('legal.scenario.notHere')" :body="t('legal.scenario.notHereBody')">
      <p v-if="scenario.description" class="words" dir="auto">{{ scenario.description }}</p>

      <AlertBanner v-if="problems.length > 0 && !runId" :title="t('legal.scenario.blocked')">
        <ul class="problems">
          <li v-for="problem in problems" :key="problem.en">{{ isolateFigures(inLanguage(locale, problem.en, problem.ar)) }}</li>
        </ul>
        <div v-if="mayEdit" class="again">
          <UiButton size="sm" :loading="again.busy.value" @click="askToday">{{ t('legal.scenario.askToday') }}</UiButton>
          <span>{{ t('legal.scenario.askTodayNote') }}</span>
        </div>
        <RefusalNote :reasons="again.refusals.value" />
      </AlertBanner>

      <AlertBanner
        v-if="runId && past.data.value"
        tone="info"
        :title="isolateFigures(t('legal.scenario.runs.of', { date: formatDateTime(past.data.value.meta.run.last_ran_at, locale) }))"
        :body="t(`legal.scenario.runs.${cameToTheSame}`)"
      >
        <router-link :to="{ query: {} }" class="link">{{ t('legal.scenario.runs.now') }}</router-link>
      </AlertBanner>
      <ResourceState v-if="runId && !past.isReady.value" :resource="past" :rows="6" />

      <ResourceState v-if="answer" :resource="kinds" :rows="6">
        <LeadFigure :label="words(lead, 'label')" :metric="lead.figure" :statement="words(lead, 'statement')">
          <FactList :facts="facts" />
          <div v-if="taken.length > 0" class="taken">
            <ListNotes :notes="taken" />
            <UiButton v-if="answer.assumed_answers.length > 0 && mayEdit && !runId" size="sm" variant="ghost" @click="doing = 'answer'">{{ t('legal.scenario.answer.instead') }}</UiButton>
          </div>
          <template #answer>
            <p v-for="line in also" :key="line" class="also">{{ isolateFigures(line) }}</p>
            <p class="supposed">
              <StatusChip tone="info" :label="t('legal.scenario.simulated')" />
              <StatusChip v-if="standing !== 'not_asked' && !runId" :tone="STANDING_TONES[standing]" :label="t(`legal.scenario.standing.${standing}`)" />
              <span>{{ t('legal.scenario.supposedNote') }}</span>
            </p>
          </template>
        </LeadFigure>
        <FigureStrip v-if="beside.length > 0" :figures="beside" />

        <p v-if="noFigures" class="quiet">{{ noFigures }}</p>
        <WhatItDoes :answer="answer" :reader="reader" :may-change="mayEdit && !runId" @change="doing = 'change'" />
        <WhatDiffers v-for="one in differing" :key="one.key" :difference="one" />
        <PageSection v-for="table in tables" :key="table.key" :title="table.title"><FigureTable :table="table" /></PageSection>

        <ContestedRules :rules="answer.contested_rules" />
        <PageSection v-if="open.length > 0" :title="t('legal.scenario.openQuestions')" :subtitle="t('legal.scenario.openQuestionsNote')">
          <template v-if="mayEdit && !runId" #actions>
            <UiButton size="sm" variant="primary" @click="doing = 'answer'">{{ t('legal.scenario.answer.title') }}</UiButton>
          </template>
          <ul class="questions">
            <li v-for="one in open" :key="one.input">
              <strong>{{ questionInWords(one, { t, locale }) }}</strong>
              <span>{{ isolateFigures(t('legal.scenario.askedBy', { rules: formatList(one.asked_by.map((rule) => nameIn(words(rule, 'title') ?? rule.rule_key)), locale) })) }}</span>
            </li>
          </ul>
        </PageSection>

        <DutiesAsked :answer="answer" :catalogue="catalogue" :reader="reader" />
        <CostsAndDates :answer="answer" :scenario="scenario" :reader="reader" :is-past="Boolean(runId)" />
        <WhatCouldGoWrong :answer="answer" :reader="reader" />
        <IfDifferent :answer="answer" :reader="reader" />
        <ReliefsAndFindings :answer="answer" :reader="reader" />
      </ResourceState>

      <PageSection v-if="isMine && !runId" :title="t('legal.scenario.plan.title')">
        <PlanStanding :scenario="scenario" :may-write="mayEdit" @changed="record.load()" @removed="router.push({ name: 'legal.simulator' })" />
      </PageSection>
      <PageSection v-if="scenario.last_run_at" :title="t('legal.scenario.runs.title')">
        <ScenarioRuns :scenario="scenario" :open="runId" />
      </PageSection>

      <ExplainNotes v-if="answer" :notes="explained" />

      <template v-if="mayWrite && catalogue">
        <ScenarioForm :open="doing === 'change' || doing === 'copy'" :catalogue="catalogue" :scenario="scenario" :copy="doing === 'copy'" @close="doing = null" @done="written" />
        <AnswerForm v-if="answer" :open="doing === 'answer'" :scenario="scenario" :questions="[...answer.assumed_answers, ...answer.open_questions]" :answered="answer.answered" @close="doing = null" @done="record.load()" />
      </template>
    </RecordState>
  </LegalPage>
</template>

<style scoped>
.link { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.link { font-size: var(--type-1); }
.words { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); overflow-wrap: anywhere; }
.problems { display: grid; gap: var(--space-1); margin: var(--space-2) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.again { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin-block: var(--space-2) var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.taken { display: grid; justify-items: start; gap: var(--space-1); }
.also { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.supposed { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); margin: var(--space-3) 0 0; max-width: 34rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.quiet { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-muted); }
.questions { display: grid; margin: 0; padding: var(--space-1) var(--space-4); list-style: none; background: var(--surface); border-radius: var(--radius-lg); }
.questions li { padding-block: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.questions li + li { border-block-start: 1px solid var(--border); }
.questions strong { display: block; font-weight: 500; }
.questions span { font-size: var(--type-1); color: var(--text-muted); }
</style>
