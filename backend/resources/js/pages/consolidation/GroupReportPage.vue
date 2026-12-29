<script setup>
/*
 * One report on a group, as it was worked out and kept. A change made afterwards to what it rests on
 * leaves it as it is, and the same question can be asked again.
 *
 * What is wrong with it stands with its figures: that it does not reconcile over them, and what it lacks in the block that grips into
 * them. While it is worked out, and where it has no figures, the page says how far it is and what has to be settled first.
 */
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import AlertBanner from '../../components/AlertBanner.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FactList from '../../components/legal/FactList.vue';
import GroupPage from '../../components/consolidation/GroupPage.vue';
import GroupReasons from '../../components/consolidation/GroupReasons.vue';
import GroupRecord from '../../components/consolidation/GroupRecord.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import ReportAgreement from '../../components/consolidation/ReportAgreement.vue';
import ReportBasis from '../../components/consolidation/ReportBasis.vue';
import ReportLead from '../../components/consolidation/ReportLead.vue';
import Tile from '../../components/layout/Tile.vue';
import Way from '../../components/records/Way.vue';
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
const { id: group, group: about, may, reload } = useGroup();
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

/* ── What it is of ── */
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

/** What makes it incomplete. A company that is not in the figures can be what they lack. */
const lacking = computed(() => report.value.companies.flatMap((one) => one.reasons));

const VIEWS = { statement: ReportStatement, agreement: ReportAgreement, companies: ReportCompanies, basis: ReportBasis };
const view = computed(() => (filters.value.view in VIEWS ? filters.value.view : 'statement'));
const views = computed(() => Object.keys(VIEWS).map((value) => ({ value, label: word(`views.${value}`) })));
const notes = computed(() => [
    ...(report.value.coverage?.notes ?? []).map((note) => said(note, locale.value)),
    report.value.currency ? word('rounded', { currency: report.value.currency }) : null,
]);

/** The parts of the report stand under its first window, and what it lacks is told company by company in one of them. */
const parts = ref(null);
async function showLacks() {
    set({ view: 'companies' });
    await nextTick();
    parts.value?.scrollIntoView({ block: 'start' });
}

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

/** How far it has come: asked for, being worked out, ready. One that ended without figures ended at the second. */
const way = computed(() => {
    const code = report.value.state.code;
    const step = (key, label, at) => ({ key, label, at });

    return [
        step('asked', word('steps.asked'), code === 'queued' ? 'here' : 'done'),
        step('running', word('steps.running'), code === 'running' ? 'here' : code === 'queued' ? 'none' : 'late'),
        step('ready', word('steps.ready'), 'none'),
    ];
});

const title = computed(() => (report.value ? said(report.value.kind, locale.value) : t('consolidation.tabs.reports')));
const subtitle = computed(() => (report.value ? formatFacts([
    formatDateRange(report.value.period.from, report.value.period.to, locale.value), said(report.value.reach, locale.value),
    report.value.chosen.length > 0 ? formatList(report.value.chosen.map(asWritten), locale.value) : companies.value, report.value.currency,
], locale.value) : null));
</script>

<template>
  <GroupPage :title="title" :subtitle="subtitle">
    <template #actions>
      <UiButton v-if="report?.is_over && may.see_figures && !about.archived_at" size="sm" :loading="busy" @click="again">{{ word('again') }}</UiButton>
      <UiButton v-if="isDone && may.export" size="sm" @click="save">{{ word('save') }}</UiButton>
    </template>

    <RefusalNote :reasons="refusals" />
    <GroupRecord :resource="opened" form="bay" :reach="176">
      <template v-if="isDone">
        <AlertBanner v-if="!report.is_reconciled" tone="danger" :title="word('unreconciledTitle')" :body="word('unreconciledBody')">
          <template #actions><UiButton v-if="view !== 'agreement'" size="sm" @click="set({ view: 'agreement' })">{{ word('seeDifferences') }}</UiButton></template>
        </AlertBanner>
        <ReportLead :report="report" :lacking="lacking" @lacks="showLacks" />

        <div ref="parts" class="views">
          <SegmentedTabs :model-value="view" :options="views" :aria-label="word('view')" @update:model-value="set({ view: $event === 'statement' ? null : $event })" />
          <ExplainNotes :notes="notes" />
        </div>
        <component :is="VIEWS[view]" :report="report" />
      </template>

      <Tile v-else rank="lead" :wide="12" :title="word('standing')">
        <p class="stands big">{{ said(report.state, locale) }}</p>
        <Way class="stands__way" :label="word('standing')" :steps="way" hue="azure" />
        <p v-if="!report.is_over" class="is" role="status">{{ word('working') }}</p>
        <p v-else-if="report.failure" class="is">{{ said(report.failure, locale) }}</p>
        <template v-else-if="report.withheld.length > 0">
          <p class="is">{{ word('withheld') }}</p>
          <GroupReasons :reasons="report.withheld" class="lacking" />
        </template>
        <template #foot><FactList :facts="facts" /></template>
      </Tile>
    </GroupRecord>
    <LegalDialog :dialog="dialog" />
  </GroupPage>
</template>

<style scoped>
.is { margin: var(--space-4) 0 0; max-inline-size: 62ch; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.stands { margin: 0; font-size: var(--type-6); font-weight: var(--weight-lead); }
.stands__way { max-inline-size: 640px; margin-block-start: var(--space-5); }
.lacking { margin-block-start: var(--space-4); }
.views { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-3); scroll-margin-block-start: 72px; }
</style>
