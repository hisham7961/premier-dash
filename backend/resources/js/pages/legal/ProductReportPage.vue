<script setup>
/*
 * One report that a product hurt somebody. How bad it was leads, over the way from the day it happened to the day it is closed; beside
 * it who has to be told next or the step it can take, and the recall it led to. Under them what happened, in the words it was told in.
 *
 * Who was hurt and who reported it are for those with that permission. Everybody else reads that the report exists and where it stands.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import CaseFollows from '../../components/legal/products/CaseFollows.vue';
import CaseNext from '../../components/legal/products/CaseNext.vue';
import CaseWork from '../../components/legal/products/CaseWork.vue';
import FactList from '../../components/legal/FactList.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NotYetRecorded from '../../components/legal/products/NotYetRecorded.vue';
import OpenableName from '../../components/OpenableName.vue';
import PageComing from '../../components/layout/PageComing.vue';
import RecordState from '../../components/legal/RecordState.vue';
import RecordTrail from '../../components/legal/RecordTrail.vue';
import Stations from '../../components/marks/Stations.vue';
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import UiButton from '../../components/UiButton.vue';
import { productFiles as api } from '../../api/endpoints.js';
import { useAuthStore } from '../../stores/auth.js';
import { SEVERITIES, SOURCES, useCaseActs } from '../../components/legal/products/useCaseActs.js';
import { useCaseFollows } from '../../components/legal/products/useCaseFollows.js';
import { useChoices } from '../../composables/useChoices.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useDialog } from '../../composables/useDialog.js';
import { formatDate } from '../../lib/format.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { said } from '../../lib/legalDuty.js';
import { onRecord } from '../../lib/records.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const route = useRoute();
const id = computed(() => Number(route.params.report));

const resource = useCompanyResource((signal) => api.report(id.value, signal), () => id.value);
const report = computed(() => resource.data.value?.data ?? null);
const dialog = useDialog(() => resource.load());
const { opening } = dialog;
const acts = useCaseActs(dialog);
/** What was told is a word, its product and its way: the first window is as high as that. */
const ROWS = [184, 152];
const choices = useChoices();
const follows = useCaseFollows(() => report.value, (body) => api.addToReport(id.value, 'letters', body));

/** Whoever may read about the person, because nobody else can judge a report or what is said of it. */
const mayJudge = computed(() => auth.can('legal.manage_obligations') && auth.can('legal.view_adverse_events'));
const mayMove = computed(() => mayJudge.value && report.value?.may_move_to.length > 0);
const mayWork = computed(() => mayJudge.value && report.value?.is_closed === false);
const mayLetter = computed(() => auth.can('legal.manage_documents') && auth.can('legal.view_adverse_events'));
const mayOpen = computed(() => auth.can('legal.manage_obligations'));

const date = (value) => (value ? formatDate(value, locale.value) : null);
const facts = computed(() => [
    { key: 'market', label: t('legal.products.market'), text: inLocale(report.value, 'market', locale.value) ?? t('legal.shared.notRecorded'), isWord: true },
    { key: 'batch', label: t('legal.products.one.batch'), text: report.value.batch ?? t('legal.shared.notRecorded'), isWord: true },
    { key: 'source', label: t('legal.products.reports.source'), text: t(`legal.products.reports.kindOfSource.${report.value.source}`), isWord: true },
]);

const state = (value) => t(`legal.products.reports.state.${value}`);
/** From the day it happened over the day it was told of to the end of it. What was never reached stays hatched. */
const STEPS = ['recorded', 'under_assessment', 'assessed', 'closed'];
const way = computed(() => {
    const { state: now, occurred_on: occurred, reported_on: reported, assessed_at: assessed } = report.value;
    const at = STEPS.indexOf(now);
    const days = { recorded: date(reported), assessed: date(assessed) };

    return [
        { key: 'occurred', name: t('legal.products.reports.happened'), when: date(occurred) ?? t('legal.shared.notRecorded'), state: occurred ? 'done' : 'unknown' },
        ...STEPS.map((one, n) => ({
            key: one, name: one === 'recorded' ? t('legal.products.reports.toldOf') : state(one), when: days[one] ?? null,
            state: one === now ? (now === 'closed' ? 'done' : 'now') : n === 0 || (n < at && (one !== 'assessed' || assessed)) ? 'done' : 'ahead',
        })),
    ];
});
const step = computed(() => ({ label: t('legal.products.reports.move'), to: report.value.may_move_to.map(state), may: mayMove.value }));
/** What was concluded is the end of a closed report, and stands there and not once more under what happened. */
const ended = computed(() => (report.value.is_closed ? { how: state('closed'), why: report.value.personal_withheld ? null : report.value.personal.assessment, when: null } : null));
const isToldFirst = computed(() => report.value !== null && follows.next.value !== null);

const PERSONAL = { patient_description: 'patient', reporter_name: 'reporterName', reporter_contact: 'reporterContact' };
/** Who was hurt and who told of it. What nobody wrote down is one line. */
const person = computed(() => onRecord([
    ...(report.value.personal.narrative ? [] : [{ key: 'narrative', label: t('legal.products.reports.narrative'), value: null }]),
    ...Object.entries(PERSONAL).map(([key, name]) => ({ key, label: t(`legal.products.reports.${name}`), value: report.value.personal[key] })),
    ...(report.value.personal.assessment ? [] : [{ key: 'assessment', label: t('legal.products.reports.assessment'), value: null }]),
], { t, locale }));

const hasWork = computed(() => report.value.tasks.length > 0);
const lacks = computed(() => [
    !hasWork.value && { key: 'work', name: t('legal.products.reports.work'), says: t('legal.products.recalls.workNone'), acts: mayWork.value ? [{ key: 'task', label: t('legal.products.recalls.addTask'), do: addTask }] : [] },
    ...follows.lacks(mayLetter.value),
].filter(Boolean));

/** Every window says which report it was opened for. */
const itself = () => ({ about: report.value.product, note: asWritten(report.value.reference) });

const move = () => dialog.ask({
    title: t('legal.products.reports.move'),
    ...itself(),
    fields: [
        { key: 'state', type: 'choice', label: t('legal.products.reports.moveTo'), options: report.value.may_move_to.map((value) => ({ value, label: t(`legal.products.reports.state.${value}`) })), required: true, wide: true },
        { key: 'assessment', type: 'long', label: t('legal.products.reports.assessment'), hint: t('legal.products.reports.assessmentHint'), when: ({ state }) => ['assessed', 'closed'].includes(state) },
    ],
    held: { assessment: report.value.personal.assessment },
    send: (body) => api.moveReport(id.value, body),
});

/* What was written about the person is not among these, and is not changed here. */
const correct = () => dialog.ask(async () => {
    const places = await choices.place({ label: t('legal.products.market') });
    const named = (values, family) => values.map((value) => ({ value, label: t(`legal.products.reports.${family}.${value}`) }));

    return {
        title: t('legal.products.reports.correct'),
        ...itself(),
        body: t('legal.products.reports.correctIntro'),
        fields: [
            { key: 'severity', type: 'choice', label: t('legal.products.reports.severity'), options: named(SEVERITIES, 'howSerious'), required: true },
            places,
            { key: 'reported_on', type: 'date', label: t('legal.products.reports.reported'), required: true },
            { key: 'occurred_on', type: 'date', label: t('legal.products.reports.occurred') },
            { key: 'source', type: 'choice', label: t('legal.products.reports.source'), options: named(SOURCES, 'kindOfSource'), required: true },
            { key: 'batch', type: 'text', label: t('legal.products.one.batch') },
            { key: 'reason', type: 'long', label: t('legal.shared.why'), required: true },
        ],
        held: {
            ...Object.fromEntries(['severity', 'reported_on', 'occurred_on', 'source', 'batch'].map((key) => [key, report.value[key]])),
            jurisdiction_id: report.value.jurisdiction_id === null ? null : String(report.value.jurisdiction_id),
        },
        send: (body) => api.addToReport(id.value, 'corrections', body),
    };
}, 'correct');

const addTask = () => acts.giveWork({ kind: 'report_action', record: report.value, send: (body) => api.addToReport(id.value, 'tasks', body) });

const particular = (value) => {
    if (value === null) return t('legal.shared.notRecorded');

    return value.kind === 'day' ? date(value.on) : said(value.text, locale.value);
};
const corrections = computed(() => report.value.corrections.map((row) => ({
    id: row.at,
    action: 'legal.product_adverse_event_corrected',
    actor_name: row.by,
    at: row.at,
    why: row.why_withheld ? t('legal.products.reports.whyWithheld') : row.why,
    about: row.said.map(({ label, now, was }) => `${said(label, locale.value)}: ${t('legal.frame.was', { now: particular(now), before: particular(was) })}`),
})));
</script>

<template>
  <LegalPage :title="report ? t('legal.products.reports.one', { reference: asWritten(report.reference) }) : t('legal.products.tabs.reports')" :purpose="t('legal.products.reports.subtitle')">
    <template v-if="report" #actions>
      <UiButton v-if="mayWork" variant="ghost" :loading="opening === 'correct'" @click="correct">{{ t('legal.shared.correct') }}</UiButton>
      <UiButton v-if="mayOpen" :loading="opening === 'recall'" @click="acts.openRecall({ product: { id: report.product_id, name: report.product }, report })">{{ t('legal.products.recalls.add') }}</UiButton>
      <UiButton v-if="mayMove && isToldFirst" @click="move">{{ t('legal.products.reports.move') }}</UiButton>
    </template>

    <RecordState :resource="resource" :title="t('legal.products.reports.missing')" :body="t('legal.products.reports.missingWhy')">
      <template #coming="{ state: how, closed }"><PageComing :state="how" :told="closed" form="step" :rows="ROWS" @retry="resource.load()" /></template>
      <LeadArea form="step" stacked :rows="ROWS" :beside-first="isToldFirst" class="harm" :label="t('legal.products.reports.severity')" :statement="t(`legal.products.reports.howSerious.${report.severity}`)" :facts="facts">
        <template #change><p class="of"><OpenableName :to="`/legal/products/${report.product_id}`"><bdi>{{ report.product }}</bdi></OpenableName></p></template>
        <Stations :items="way" :label="t('legal.shared.status')" :hue="report.is_closed ? 'teal' : 'coral'" />
        <template #beside="{ grips }"><CaseNext :follows="follows" :may-write="mayLetter" :step="step" :ended="ended" :grips="grips" @move="move" /></template>
        <template v-if="report.recalls.length > 0" #others>
          <Tile :title="t('legal.products.reports.recallsFrom')" hue="coral" :wide="12" :to="report.recalls.length === 1 ? `/legal/products/recalls/${report.recalls[0].id}` : null">
            <ul class="cases">
              <li v-for="recall in report.recalls" :key="recall.id">
                <OpenableName :to="`/legal/products/recalls/${recall.id}`" class="cases__to num">{{ recall.reference }}</OpenableName>
                <span>{{ t(`legal.products.recalls.state.${recall.state}`) }}</span>
              </li>
            </ul>
          </Tile>
        </template>
      </LeadArea>

      <TileGrid>
        <Tile :title="t('legal.products.reports.person')" :wide="hasWork ? 7 : 12">
          <p v-if="report.personal_withheld" class="withheld">{{ t('legal.products.reports.personWithheld') }}</p>
          <div v-else class="told">
            <div class="told__words">
              <template v-if="report.personal.narrative"><h3>{{ t('legal.products.reports.narrative') }}</h3><p dir="auto">{{ report.personal.narrative }}</p></template>
              <template v-if="report.personal.assessment && !report.is_closed"><h3>{{ t('legal.products.reports.assessment') }}</h3><p dir="auto">{{ report.personal.assessment }}</p></template>
            </div>
            <FactList :facts="person" />
          </div>
        </Tile>
        <CaseWork v-if="hasWork" :title="t('legal.products.reports.work')" :tasks="report.tasks" :may-write="mayWork" :opening="opening === 'task'" :wide="5" @add="addTask" @done="resource.load()" />
        <CaseFollows :follows="follows" :may-write="mayLetter" />
        <Tile v-if="corrections.length > 0" :title="t('legal.products.reports.corrected')" :wide="12"><RecordTrail :rows="corrections" /></Tile>
        <NotYetRecorded v-if="lacks.length > 0" :parts="lacks" :opening="opening ?? (follows.busy.value ? 'letter' : null)" />
      </TileGrid>
    </RecordState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
/* How bad it was is one word, and the page is opened for it. */
.harm :deep(.area__figure--words) { font-size: var(--type-6); line-height: var(--leading-tight); }
.of { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.of :deep(a) { color: inherit; text-underline-offset: 3px; }
.cases { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.cases li { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); font-size: var(--type-2); }
.cases__to { font-size: var(--type-4); font-weight: var(--weight-figure); color: inherit; text-decoration: none; }
.cases__to:hover { text-decoration: underline; text-underline-offset: 3px; }
.withheld { margin: 0; max-width: 60ch; font-size: var(--type-2); line-height: var(--leading-body); }
.told { display: flex; flex-wrap: wrap; gap: var(--space-5) var(--space-7); }
.told > * { flex: 1 1 16rem; min-width: 0; }
.told__words { flex-grow: 2; }
.told h3 { margin: 0; font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.told__words p { margin: 0; max-width: 60ch; font-size: var(--type-3); line-height: var(--leading-read); white-space: pre-line; overflow-wrap: anywhere; }
.told__words p + h3 { margin-block-start: var(--space-4); }
</style>
