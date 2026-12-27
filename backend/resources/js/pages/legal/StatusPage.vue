<script setup>
/*
 * For one legal entity: what is met, on what evidence and how fresh that is, and what nobody knows.
 *
 * What is confirmed wrong stands above every figure and every filter. The share under it counts only
 * the duties accepted evidence shows were met, out of all those that apply.
 *
 * Over every company the reader may open, the duties are one list and each company keeps its own
 * share. What nobody has recorded and what no rule covers are read of one company at a time.
 */
import { computed, ref, shallowRef, watch } from 'vue';
import AddDuty from '../../components/legal/duty/AddDuty.vue';
import ConfirmedFindings from '../../components/legal/duty/ConfirmedFindings.vue';
import DataTable from '../../components/DataTable.vue';
import DutiesOfEach from '../../components/legal/duty/DutiesOfEach.vue';
import EarlierPeriods from '../../components/legal/duty/EarlierPeriods.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FigureStrip from '../../components/FigureStrip.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import OpenableName from '../../components/OpenableName.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import MissingPieces from '../../components/legal/duty/MissingPieces.vue';
import PageSection from '../../components/PageSection.vue';
import ReportLink from '../../components/legal/ReportLink.vue';
import ResourceState from '../../components/ResourceState.vue';
import RestsOn from '../../components/legal/duty/RestsOn.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import TablePager from '../../components/TablePager.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import UncoveredSubjects from '../../components/legal/duty/UncoveredSubjects.vue';
import { duties as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useCompanyResource, useLegalEntity } from '../../composables/useLegalScope.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { useI18n } from '../../i18n/index.js';
import { inLocale } from '../../lib/bilingual.js';
import { companyOf, EVERY, underItsCompany, withCompany } from '../../lib/everyCompany.js';
import { formatDate, formatNumber } from '../../lib/format.js';
import { counted, isUntold, optionsOf, placeAndPeriod, reasonOf, said, STATUS_TONES, STATUSES } from '../../lib/legalDuty.js';

const { t, tn, locale } = useI18n();
const { entityId, choose } = useLegalEntity();

const NARROWS = ['status', 'topic', 'due'];
const list = useLegalList(
    (whose, params, signal) => (whose === EVERY ? api.ofEvery(params, signal) : api.report(whose, params, signal)),
    NARROWS, ['place', 'activity', 'form'], { several: true },
);
const { filters, meta, every } = list;
/** Beside the duties of one company, a line for each of the others. Over all of them the list brings that itself. */
const everyone = useCompanyResource(
    async (signal) => (every.value ? { data: { entities: [] } } : api.entities(list.view.value, signal)),
    () => JSON.stringify([every.value, list.view.value]),
);

/** What is true of the entity whatever the list is narrowed to stays on screen while it is. */
const report = shallowRef(null);
watch(list.resource.data, (answer) => { if (answer) report.value = every.value ? answer.meta : answer.data; }, { immediate: true });
watch([entityId, every], () => { report.value = null; });

/* ── The share, and what it leaves out ─────────────────────────────────────────────────── */

const counts = computed(() => report.value.counts);
const method = computed(() => (every.value ? report.value.companies[0]?.counts.score : report.value.score)?.meta?.method ?? {});
/** Those the share is of: what nothing is recorded about since an earlier period is in neither part of it. */
const measured = computed(() => counts.value.applicable - (counts.value.nothing_recorded ?? 0));

const covers = computed(() => [
    measured.value > 0 && tn('legal.duty.metOf', measured.value, { met: formatNumber(counts.value.compliant, { locale: locale.value }) }),
    counts.value.not_applicable > 0 && tn('legal.duty.doesNotApply', counts.value.not_applicable),
    report.value.uncovered.subjects_uncovered > 0 && tn('legal.duty.noRuleFor', report.value.uncovered.subjects_uncovered),
    t('legal.duty.judgedOn', { date: formatDate(report.value.today, locale.value) }),
].filter(Boolean).map(isolateFigures));

const strip = computed(() => STATUSES.filter((status) => !['compliant', 'not_applicable'].includes(status)).map((status) => ({
    key: status,
    label: t(`legal.status.${status}`),
    metric: counted(counts.value[status]),
    kind: 'count',
    tone: { non_compliant: 'danger', at_risk: 'warning' }[status],
    to: counts.value[status] > 0 ? { ...list.address({ status, topic: undefined, due: undefined }), hash: '#duties' } : undefined,
})));

/* ── The duties ────────────────────────────────────────────────────────────────────────── */

const rows = computed(() => (every.value ? list.rows.value : list.resource.data.value?.data.rows) ?? []);
const total = computed(() => (every.value ? rows.value.length : list.resource.data.value?.data.total) ?? 0);
/** There are duties to list, whatever the list is narrowed to. */
const listed = computed(() => (every.value ? report.value.companies.some((one) => one.counts.counts.total > 0) : counts.value.total > 0));

const columns = computed(() => withCompany([
    { key: 'title', label: t('legal.duty.duty'), primary: true, prose: true },
    { key: 'due_on', label: t('legal.duty.due'), nowrap: true },
    { key: 'status', label: t('legal.duty.statusLabel') },
    { key: 'rests_on', label: t('legal.duty.restsOn') },
    { key: 'owner', label: t('legal.duty.heldBy') },
], every.value, t('legal.frame.company')));

const menus = computed(() => [
    { key: 'status', label: t('legal.duty.statusLabel'), options: [{ value: '', label: t('legal.duty.anyStatus') }, ...optionsOf(STATUSES, t, 'legal.status')] },
    { key: 'topic', label: t('legal.duty.subject'), options: [{ value: '', label: t('legal.duty.anySubject') }, ...optionsOf(report.value.topics, t, 'legal.topic')] },
    {
        key: 'due', label: t('legal.duty.due'),
        options: [
            { value: '', label: t('legal.duty.anyDay') },
            { value: 'overdue', label: t('legal.duty.pastItsDay') },
            { value: 'soon', label: t('legal.duty.withinDays', { days: meta.value?.due_soon_days ?? 30 }) },
            { value: 'nothing_recorded', label: t('legal.duty.earlier.filter') },
        ],
    },
]);

const addressOf = (row) => ({ name: 'legal.duty', params: { duty: row.id }, query: underItsCompany(row, every.value) });
/** Each company is judged by the day it is where that company is. */
const todayOf = (row) => (every.value ? report.value.companies.find((one) => one.legal_entity_id === row.legal_entity_id)?.counts.today : report.value.today);
const late = (row) => row.due_on !== null && row.due_on < todayOf(row) && !isUntold(row) && !['compliant', 'not_applicable'].includes(row.status);
/** What earlier periods asked for is left out of the list until somebody asks for it. */
const leftOut = computed(() => (every.value ? report.value.companies.map((one) => one.counts.counts) : [counts.value]).some((one) => one.nothing_recorded > 0));
const none = computed(() => t(list.narrowed(NARROWS) === 0 && leftOut.value ? 'legal.duty.earlier.nothingElse' : 'legal.duty.noneMatch'));
const where = (row) => placeAndPeriod(inLocale(row.jurisdiction, 'name', locale.value), row.period_key, { t, locale: locale.value });

/* ── Every entity ──────────────────────────────────────────────────────────────────────── */

const entities = computed(() => (every.value
    ? report.value.companies.map(({ legal_entity_id: id, legal_entity: name, legal_entity_ar: nameAr, counts: its }) => ({ id, name, name_ar: nameAr, ...its }))
    : everyone.data.value?.data.entities ?? []));
const off = computed(() => (every.value ? meta.value?.turned_off_for ?? 0 : 0));

const top = ref(null);
function open(id) {
    choose(id);
    top.value?.scrollIntoView?.({ block: 'start' });
}
</script>

<template>
  <LegalPage :title="t('legal.duty.title')" :subtitle="t('legal.duty.subtitle')" entity several :follows="['place', 'activity', 'form']">
    <template v-if="entityId && !every" #actions><AddDuty :entity="entityId" /></template>
    <ResourceState v-if="report === null" :resource="list.resource" :rows="6" />
    <template v-else>
      <div ref="top" class="head">
        <ConfirmedFindings :findings="report.confirmed_critical" :named="every" />

        <template v-if="every">
          <PageSection v-if="entities.length > 0" :title="t('legal.frame.eachCompany')" :subtitle="t('legal.frame.eachCompanyNote')" framed>
            <DutiesOfEach :entities="entities" @open="open" />
          </PageSection>
          <ListNotes :notes="off > 0 ? [tn('legal.frame.turnedOffFor', off)] : []" />
          <StateBlock v-if="!listed" state="empty" :body="t(list.viewed.value ? 'legal.view.nothing' : 'legal.duty.nothingYetEvery')" />
        </template>
        <StateBlock v-else-if="counts.total === 0 && list.viewed.value" state="empty" :body="t('legal.view.nothing')" />
        <StateBlock v-else-if="counts.total === 0" state="unknown" :title="t('legal.duty.nothingYet')" :body="t('legal.duty.nothingYetBody')" />
        <template v-else>
          <LeadFigure :label="t('legal.duty.met')" :metric="report.score" kind="percent">
            <ul class="covers figures"><li v-for="line in covers" :key="line">{{ line }}</li></ul>
          </LeadFigure>
          <FigureStrip :figures="strip" />
        </template>
      </div>

      <PageSection v-if="listed" id="duties" :title="t('legal.duty.list')">
        <template v-if="list.narrowed(NARROWS) > 0" #actions>
          <router-link :to="list.address(Object.fromEntries(NARROWS.map((name) => [name, undefined])))" class="clear">{{ t('legal.frame.clearFilters') }}</router-link>
        </template>
        <FilterBar class="menus">
          <UiField v-for="menu in menus" :key="menu.key" :label="menu.label" :for-id="`duties-${menu.key}`">
            <UiSelect :id="`duties-${menu.key}`" :model-value="filters[menu.key]" :options="menu.options" @update:model-value="list.set({ [menu.key]: $event })" />
          </UiField>
        </FilterBar>
        <ResourceState :resource="list.resource">
          <StateBlock v-if="rows.length === 0" state="empty" :body="none" :retryable="false" />
          <div v-else class="framed">
            <DataTable :columns="columns" :rows="rows" :row-to="addressOf">
              <template #cell-company="{ row }"><bdi>{{ companyOf(row, locale) }}</bdi></template>
              <template #cell-title="{ row }">
                <OpenableName :to="addressOf(row)" class="row__title" @click.stop>{{ said(row.title, locale) }}</OpenableName>
                <span class="row__under">{{ isolateFigures(where(row)) }}</span>
              </template>
              <template #cell-due_on="{ row }">
                <span v-if="row.due_on" class="row__cell">
                  <bdi>{{ formatDate(row.due_on, locale) }}</bdi>
                  <span v-if="late(row)" class="row__late">{{ t('legal.duty.passed') }}</span>
                </span>
                <span v-else class="row__quiet">{{ t('legal.duty.noDate') }}</span>
              </template>
              <template #cell-status="{ row }">
                <span class="row__cell">
                  <StatusChip :tone="STATUS_TONES[row.status]" :label="t(`legal.status.${row.status}`)" />
                  <span v-if="reasonOf(row, locale)" class="row__under row__why">{{ reasonOf(row, locale) }}</span>
                  <span v-if="row.override?.state === 'awaiting'" class="row__under row__why">{{ t('legal.duty.aRequest', { status: t(`legal.status.${row.override.status}`) }) }}</span>
                </span>
              </template>
              <template #cell-rests_on="{ row }"><RestsOn :duty="row" /></template>
              <template #cell-owner="{ value }">
                <bdi v-if="value">{{ value }}</bdi>
                <span v-else class="row__quiet">{{ t('legal.duty.nobody') }}</span>
              </template>
            </DataTable>
          </div>
          <TablePager v-if="every && meta?.last_page > 1" :meta="meta" @page="list.set({ page: $event })" @per-page="list.set({ per_page: $event })" />
          <p v-if="total > rows.length" class="more">{{ isolateFigures(t('legal.duty.firstOnly', { shown: rows.length, total })) }}</p>
        </ResourceState>
        <ReportLink report="legal_duties" :of="every ? 'every' : 'company'" />
      </PageSection>

      <EarlierPeriods
        v-if="!every && report.earlier"
        :earlier="report.earlier"
        :to="{ ...list.address({ status: undefined, topic: undefined, due: 'nothing_recorded' }), hash: '#duties' }"
      />

      <PageSection v-if="!every && report.missing.items.length > 0" :title="t('legal.duty.missing')" :subtitle="t('legal.duty.missingIntro')">
        <MissingPieces :pieces="report.missing.items" />
      </PageSection>

      <PageSection v-if="!every && report.uncovered.jurisdictions.length > 0" :title="t('legal.duty.uncovered')" :subtitle="said(report.uncovered.note, locale)">
        <UncoveredSubjects :places="report.uncovered.jurisdictions" />
      </PageSection>

      <PageSection v-if="!every && entities.length > 1" :title="t('legal.duty.entities')" framed>
        <DutiesOfEach :entities="entities" :picked="entityId" @open="open" />
      </PageSection>
      <ListNotes v-if="every" :notes="[t('legal.duty.oneByOne')]" />

      <ExplainNotes :notes="[said(method.how_this_was_measured, locale), said(meta?.boundary, locale), ...(meta?.steps ?? []).map((step) => said(step, locale))]" />
    </template>
  </LegalPage>
</template>

<style scoped>
.head { display: grid; gap: var(--space-3); }
.covers { margin: 0; padding: 0; list-style: none; }
.menus { max-width: 34rem; margin-block-end: var(--space-3); }
.menus :deep(.filters__row > :first-child) { grid-column: auto; }
.clear { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.row__cell { display: inline-block; }
.row__title { font-weight: 500; color: var(--text); text-decoration: none; }
.row__title:hover { color: var(--brand-ink); text-decoration: underline; }
.row__under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
.row__why { max-width: 20rem; white-space: normal; }
.row__late { display: block; font-size: var(--type-0); font-weight: 500; color: var(--danger-text); }
.row__quiet { color: var(--text-muted); }
.more { margin: var(--space-2) 0 0; font-size: var(--type-1); color: var(--text-muted); }
@media (max-width: 640px) {
    .row__cell { text-align: end; }
}
@media (min-width: 641px) {
    .framed { overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
}
</style>
