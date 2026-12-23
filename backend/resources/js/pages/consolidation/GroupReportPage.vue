<script setup>
/*
 * One report on a group, as it was worked out and kept. A change made afterwards to what it rests on
 * leaves it as it is, and the same question can be asked again.
 *
 * What is wrong with it stands over its figures: a figure read first and doubted later has done its
 * harm by then.
 */
import { computed, onBeforeUnmount, watch } from 'vue';
import AlertBanner from '../../components/AlertBanner.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FactList from '../../components/legal/FactList.vue';
import FigureStrip from '../../components/FigureStrip.vue';
import GroupPage from '../../components/consolidation/GroupPage.vue';
import GroupReasons from '../../components/consolidation/GroupReasons.vue';
import GroupRecord from '../../components/consolidation/GroupRecord.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import ReportAgreement from '../../components/consolidation/ReportAgreement.vue';
import ReportBasis from '../../components/consolidation/ReportBasis.vue';
import ReportCompanies from '../../components/consolidation/ReportCompanies.vue';
import ReportStatement from '../../components/consolidation/ReportStatement.vue';
import SegmentedTabs from '../../components/SegmentedTabs.vue';
import UiButton from '../../components/UiButton.vue';
import { consolidation as api, exportsApi } from '../../api/endpoints.js';
import { asWritten } from '../../lib/bilingual.js';
import { said } from '../../lib/consolidation.js';
import { saveResponse, tokenOf } from '../../lib/download.js';
import { formatDateRange, formatDateTime, formatFacts, formatList, formatNumber } from '../../lib/format.js';
import { useAct } from '../../composables/useAct.js';
import { useAddressFilters } from '../../composables/useAddressFilters.js';
import { useDialog } from '../../composables/useDialog.js';
import { useGroup } from '../../composables/useGroup.js';
import { useRecordId } from '../../composables/useLegalScope.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';
import { useRouter } from 'vue-router';

const { t, tn, locale } = useI18n();
const router = useRouter();
const { id: group, may, reload } = useGroup();
const id = useRecordId('report');
const { filters, set } = useAddressFilters(['view']);
const { busy, refusals, run: act } = useAct();
const dialog = useDialog();

const word = (key, params) => t(`consolidation.report.${key}`, params);
const number = (n) => formatNumber(n, { locale: locale.value });

const opened = useResource((signal) => api.report(group.value, id.value, signal), { immediate: true });
const report = computed(() => opened.data.value?.data ?? null);
const isDone = computed(() => report.value?.state.code === 'completed');

/* ── While it is worked out the page asks again by itself ── */
const EVERY = 4000;
let asking = null;
const stopAsking = () => {
    if (asking) window.clearInterval(asking);
    asking = null;
};
watch(() => report.value?.is_over, (isOver, before) => {
    if (isOver === false && !asking) asking = window.setInterval(() => opened.load(), EVERY);
    if (isOver) stopAsking();
    if (isOver && before === false) reload();
}, { immediate: true });
onBeforeUnmount(stopAsking);

/* ── What it comes to ── */
const totalOf = (what) => report.value.totals?.find((total) => total.what.code === what);
const figures = computed(() => ['income', 'gross_profit', 'expenses', 'assets', 'liabilities', 'net_worth'].map(totalOf).filter(Boolean)
    .map((total) => ({ key: total.what.code, label: said(total.what, locale.value), metric: total.all })));
/** How many counted. Without figures none did, and what matters is how many were asked about. */
const companies = computed(() => {
    const n = report.value.companies.filter((one) => one.counts || !isDone.value).length;

    return n > 0 ? tn('consolidation.report.companies', n, { n: number(n) }) : null;
});
const facts = computed(() => [
    { key: 'of', label: word('of'), value: formatFacts([said(report.value.reach, locale.value), companies.value], locale.value), note: report.value.chosen.length > 0 ? formatList(report.value.chosen.map(asWritten), locale.value) : null, sentence: true },
    { key: 'currency', label: word('currency'), value: report.value.currency, note: report.value.rests_on.policy ? word('byPolicy', { n: number(report.value.rests_on.policy.version) }) : null },
    { key: 'asked', label: word('asked'), value: word('askedBy', { name: asWritten(report.value.asked_by), on: formatDateTime(report.value.finished_at ?? report.value.asked_at, locale.value) }), sentence: true },
]);
const ours = computed(() => (report.value.owners ? [
    { key: 'ours', label: word('ours'), metric: report.value.owners.result.group },
    { key: 'theirs', label: word('theirs'), metric: report.value.owners.result.outside },
] : []));

/** What makes it incomplete, over every company, each reason once. */
const lacking = computed(() => {
    const reasons = [...report.value.companies.flatMap((one) => (one.is_complete || !one.counts ? [] : one.reasons)), ...report.value.withheld];

    return [...new Map(reasons.map((reason) => [reason.en, reason])).values()];
});

const VIEWS = { statement: ReportStatement, agreement: ReportAgreement, companies: ReportCompanies, basis: ReportBasis };
const view = computed(() => (filters.value.view in VIEWS ? filters.value.view : 'statement'));
const views = computed(() => Object.keys(VIEWS).map((value) => ({ value, label: word(`views.${value}`) })));
const notes = computed(() => [
    ...(report.value.coverage?.notes ?? []).map((note) => said(note, locale.value)),
    report.value.currency ? word('rounded', { currency: report.value.currency }) : null,
]);

/* ── What may be done with it ── */
const again = () => act(async () => {
    const { kind, reach, period, chosen_ids: ids } = report.value;
    const { data } = await api.ask(group.value, { kind: kind.code, reach: reach.code, ...(ids.length > 0 ? { ids } : {}), from: period.from, to: period.to });

    reload();
    router.push({ name: 'consolidation.report', params: { group: group.value, report: data.id } });
});

const save = () => dialog.ask({
    title: word('save'),
    action: word('saveAction'),
    body: word('saveBody'),
    held: { format: 'xlsx' },
    fields: [{ key: 'format', type: 'choice', label: word('format'), required: true, wide: true, options: [
        { value: 'xlsx', label: word('formats.xlsx') }, { value: 'csv', label: word('formats.csv') }, { value: 'pdf', label: word('formats.pdf') },
    ] }],
    said: word('saved'),
    async send({ format }) {
        const { data } = await api.export(group.value, id.value, format);

        await saveResponse(await exportsApi.download(tokenOf(data.download_url)), `consolidation-${id.value}.${format}`);
    },
});

const title = computed(() => (report.value ? said(report.value.kind, locale.value) : t('consolidation.tabs.reports')));
const subtitle = computed(() => (report.value ? formatDateRange(report.value.period.from, report.value.period.to, locale.value) : null));
</script>

<template>
  <GroupPage :title="title" :subtitle="subtitle">
    <template #actions>
      <UiButton v-if="report?.is_over && may.see_figures" size="sm" :loading="busy" @click="again">{{ word('again') }}</UiButton>
      <UiButton v-if="isDone && may.export" size="sm" @click="save">{{ word('save') }}</UiButton>
    </template>

    <RefusalNote :reasons="refusals" />
    <GroupRecord :resource="opened" :rows="9">
      <template v-if="isDone">
        <AlertBanner v-if="!report.is_reconciled" tone="danger" :title="word('unreconciledTitle')" :body="word('unreconciledBody')">
          <template #actions><UiButton v-if="view !== 'agreement'" size="sm" @click="set({ view: 'agreement' })">{{ word('seeDifferences') }}</UiButton></template>
        </AlertBanner>
        <AlertBanner v-if="!report.is_complete" tone="warning" :title="word('incompleteTitle')" :body="lacking.length === 0 ? word('incompleteBody') : null">
          <GroupReasons v-if="lacking.length > 0" :reasons="lacking" class="lacking" />
        </AlertBanner>

        <LeadFigure :label="word('result')" :metric="totalOf('result')?.all">
          <template #answer><p class="is">{{ word(`is.${report.kind.code}`) }}</p></template>
          <FactList :facts="facts" />
        </LeadFigure>
        <FigureStrip v-if="figures.length > 0" :figures="figures" />
        <FigureStrip v-if="ours.length > 0" :figures="ours" />

        <SegmentedTabs :model-value="view" :options="views" :aria-label="word('view')" class="views" @update:model-value="set({ view: $event === 'statement' ? null : $event })" />
        <component :is="VIEWS[view]" :report="report" />
        <ExplainNotes :notes="notes" />
      </template>

      <LeadFigure v-else :label="word('standing')" :statement="said(report.state, locale)">
        <template #answer>
          <p v-if="!report.is_over" class="is" role="status">{{ word('working') }}</p>
          <p v-else-if="report.failure" class="is">{{ said(report.failure, locale) }}</p>
          <template v-else>
            <p class="is">{{ word('withheld') }}</p>
            <GroupReasons :reasons="report.withheld" class="lacking" />
          </template>
        </template>
        <FactList :facts="facts" />
      </LeadFigure>
    </GroupRecord>
    <LegalDialog :dialog="dialog" />
  </GroupPage>
</template>

<style scoped>
.is { margin: 8px 0 0; max-width: 34rem; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
.lacking { margin-block-start: 8px; }
.views { align-self: flex-start; }
</style>
