<script setup>
/*
 * One report that a product hurt somebody, and what follows from it: duties, letters, work, and what
 * was put right.
 *
 * What identifies the person is drawn only for a reader the server gave it to. Everybody else is told
 * that it exists and what it would take to read it.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import CaseFollows from '../../components/legal/products/CaseFollows.vue';
import CaseWork from '../../components/legal/products/CaseWork.vue';
import FactList from '../../components/legal/FactList.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import ProductTabs from '../../components/legal/products/ProductTabs.vue';
import RecordState from '../../components/legal/RecordState.vue';
import RecordTrail from '../../components/legal/RecordTrail.vue';
import StandingLead from '../../components/legal/StandingLead.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiButton from '../../components/UiButton.vue';
import { productFiles as api } from '../../api/endpoints.js';
import { useAuthStore } from '../../stores/auth.js';
import { SEVERITIES, SOURCES, useCaseActs } from '../../components/legal/products/useCaseActs.js';
import { useChoices } from '../../composables/useChoices.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useDialog } from '../../composables/useDialog.js';
import { formatDate } from '../../lib/format.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { said } from '../../lib/legalDuty.js';
import { recallTone, reportTone, severityTone } from '../../lib/legalProducts.js';
import { onRecord } from '../../lib/records.js';
import { useI18n } from '../../i18n/index.js';
import { useTerminologyStore } from '../../stores/terminology.js';

const { t, locale } = useI18n();
const terminology = useTerminologyStore();
terminology.load();
const auth = useAuthStore();
const route = useRoute();
const id = computed(() => Number(route.params.report));

const resource = useCompanyResource((signal) => api.report(id.value, signal), () => id.value);
const report = computed(() => resource.data.value?.data ?? null);
const dialog = useDialog(() => resource.load());
const { opening } = dialog;
const acts = useCaseActs(dialog);
const choices = useChoices();

/** Whoever may read about the person, because nobody else can judge a report or what is said of it. */
const mayJudge = computed(() => auth.can('legal.manage_obligations') && auth.can('legal.view_adverse_events'));
const mayMove = computed(() => mayJudge.value && report.value?.may_move_to.length > 0);
const mayWork = computed(() => mayJudge.value && report.value?.is_closed === false);
const mayLetter = computed(() => auth.can('legal.manage_documents') && auth.can('legal.view_adverse_events'));
const mayOpen = computed(() => auth.can('legal.manage_obligations'));

const date = (value) => (value ? formatDate(value, locale.value) : null);
const facts = computed(() => onRecord([
    { key: 'product', label: terminology.term('product', t('legal.products.product')), value: report.value.product },
    { key: 'market', label: t('legal.products.market'), value: inLocale(report.value, 'market', locale.value) },
    { key: 'batch', label: t('legal.products.one.batch'), value: report.value.batch },
    { key: 'source', label: t('legal.products.reports.source'), value: t(`legal.products.reports.kindOfSource.${report.value.source}`) },
    { key: 'reported', label: t('legal.products.reports.reported'), value: date(report.value.reported_on) },
    { key: 'occurred', label: t('legal.products.reports.occurred'), value: date(report.value.occurred_on) },
], { t, locale }));

const PERSONAL = { narrative: 'narrative', patient_description: 'patient', reporter_name: 'reporterName', reporter_contact: 'reporterContact', assessment: 'assessment' };
const person = computed(() => onRecord(Object.entries(PERSONAL).map(([key, name]) => ({
    key, label: t(`legal.products.reports.${name}`), value: report.value.personal[key],
})), { t, locale }));

const move = () => dialog.ask({
    title: t('legal.products.reports.move'),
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
  <LegalPage :title="report ? t('legal.products.reports.one', { reference: asWritten(report.reference) }) : t('legal.products.tabs.reports')" :subtitle="t('legal.products.reports.subtitle')">
    <template v-if="report" #actions>
      <UiButton v-if="mayWork" variant="ghost" :loading="opening === 'correct'" @click="correct">{{ t('legal.shared.correct') }}</UiButton>
      <UiButton v-if="mayOpen" :loading="opening === 'recall'" @click="acts.openRecall({ product: { id: report.product_id, name: report.product }, report })">{{ t('legal.products.recalls.add') }}</UiButton>
      <UiButton v-if="mayMove" variant="primary" @click="move">{{ t('legal.products.reports.move') }}</UiButton>
    </template>

    <ProductTabs />

    <RecordState :resource="resource" :title="t('legal.products.reports.missing')" :body="t('legal.products.reports.missingWhy')">
      <StandingLead :label="t('legal.shared.status')" :standing="t(`legal.products.reports.state.${report.state}`)" :tone="reportTone(report.state)">
        <template #answer>
          <StatusChip class="severity" :tone="severityTone(report.severity)" :label="t(`legal.products.reports.howSerious.${report.severity}`)" />
        </template>
        <FactList :facts="facts" />
      </StandingLead>

      <PageSection :title="t('legal.products.reports.person')">
        <NothingYet v-if="report.personal_withheld" :text="t('legal.products.reports.personWithheld')" />
        <div v-else class="person"><FactList :facts="person" /></div>
      </PageSection>

      <CaseFollows :record="report" :may-write="mayLetter" :prepare="(body) => api.addToReport(id, 'letters', body)" />
      <CaseWork :title="t('legal.products.reports.work')" :tasks="report.tasks" :may-write="mayWork" :opening="opening === 'task'" @add="addTask" @done="resource.load()" />

      <PageSection v-if="corrections.length > 0" :title="t('legal.products.reports.corrected')">
        <RecordTrail :rows="corrections" />
      </PageSection>

      <PageSection v-if="report.recalls.length > 0" :title="t('legal.products.reports.recallsFrom')">
        <ul class="cases">
          <li v-for="recall in report.recalls" :key="recall.id">
            <router-link :to="`/legal/products/recalls/${recall.id}`" class="num">{{ recall.reference }}</router-link>
            <StatusChip :tone="recallTone(recall.state)" :label="t(`legal.products.recalls.state.${recall.state}`)" />
          </li>
        </ul>
      </PageSection>
    </RecordState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.severity { margin-block-start: var(--space-3); }
.person { padding: var(--space-2) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.cases { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.cases li { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); }
.cases a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
</style>
