<script setup>
/*
 * The case file of one legal entity, or of every one the reader may open: which matter has to be
 * answered first, and every one there is.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import CaseForm from '../../components/legal/case/CaseForm.vue';
import DataTable from '../../components/DataTable.vue';
import EachCompany from '../../components/legal/EachCompany.vue';
import FigureStrip from '../../components/FigureStrip.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import OpenableName from '../../components/OpenableName.vue';
import HiddenByOpening from '../../components/legal/HiddenByOpening.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import PageSection from '../../components/PageSection.vue';
import ReportLink from '../../components/legal/ReportLink.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import { cases as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useEntityResource } from '../../composables/useLegalScope.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { companyOf, underItsCompany, withCompany } from '../../lib/everyCompany.js';
import { formatDate } from '../../lib/format.js';
import { CASE_TYPES, FORUMS, SIDES, STAGES, stageTone } from '../../lib/legalCase.js';
import { choices, counted, inLanguage, nameIn, titleOf } from '../../lib/legalRisk.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const router = useRouter();
const auth = useAuthStore();
const mayWrite = computed(() => auth.can('legal.manage_obligations'));

/* ── The file ──────────────────────────────────────────────────────────────────────────── */

const list = useLegalList(
    (entity, { show, passed, ...chosen }, signal) => api.list(entity, {
        ...chosen,
        ...(show === 'all' ? {} : { open: show !== 'closed' }),
        ...(passed ? { overdue: true } : {}),
    }, signal),
    ['show', 'type', 'stage', 'posture', 'forum', 'passed'],
    ['place', 'form'],
    { several: true, opens: { show: 'all' } },
);
const { filters, meta, rows, view, viewed, every } = list;
const page = (row) => ({ name: 'legal.case', params: { case: row.id }, query: underItsCompany(row, every.value) });

/* ── What has to be answered first, whatever is chosen below ───────────────────────────── */

const waiting = useEntityResource((entity, signal) => api.list(entity, { ...view.value, open: true }, signal), () => JSON.stringify(view.value), { several: true });
const count = computed(() => waiting.data.value?.meta ?? {});
const nothingOpen = computed(() => (every.value ? (count.value.companies ?? []).every(({ counts }) => counts.open === 0) : count.value.open === 0));
/** The server lists open cases by the day each has to be answered. */
const first = computed(() => waiting.data.value?.data.find(({ action_deadline: day }) => day !== null) ?? null);

const lead = computed(() => {
    if (first.value) return formatDate(first.value.action_deadline, locale.value);

    return t(nothingOpen.value ? 'legal.case.nothingOpen' : 'legal.case.noDeadlines');
});

const facts = computed(() => [
    { key: 'open', label: t('legal.case.openCases'), metric: counted(count.value.open), kind: 'count' },
    { key: 'late', label: t('legal.case.late'), metric: counted(count.value.overdue), kind: 'count', tone: 'danger', to: list.address({ passed: '1', show: undefined }) },
    { key: 'undated', label: t('legal.case.withoutDeadline'), metric: counted(count.value.no_deadline), kind: 'count' },
    { key: 'proposed', label: t('legal.case.proposals'), metric: counted(count.value.proposals), kind: 'count' },
]);
/** The same, company by company, where the file is of them all. */
const each = computed(() => [
    { key: 'open', label: t('legal.case.openCases'), opens: {} },
    { key: 'overdue', label: t('legal.case.late'), tone: 'danger', opens: { passed: '1' } },
    { key: 'no_deadline', label: t('legal.case.withoutDeadline') },
    { key: 'proposals', label: t('legal.case.proposals') },
]);

const NARROWS = ['show', 'type', 'stage', 'posture', 'forum', 'passed'];
const BEHIND = ['posture', 'forum', 'passed'];
const narrowed = computed(() => list.narrowed(NARROWS) > 0);

const menus = computed(() => [
    { key: 'show', label: t('legal.risk.show.label'), options: [{ value: '', label: t('legal.risk.show.open') }, ...choices(['closed', 'all'], t, 'legal.risk.show')] },
    { key: 'type', label: t('legal.case.kind'), options: [{ value: '', label: t('legal.case.anyKind') }, ...choices(CASE_TYPES, t, 'legal.risk.caseType')] },
    { key: 'stage', label: t('legal.case.stage'), options: [{ value: '', label: t('legal.case.anyStage') }, ...choices(STAGES, t, 'legal.risk.caseStage')] },
    { key: 'posture', label: t('legal.case.side'), options: [{ value: '', label: t('legal.case.anySide') }, ...choices(SIDES, t, 'legal.risk.casePosture')] },
    { key: 'forum', label: t('legal.case.heardBy'), options: [{ value: '', label: t('legal.case.anyForum') }, ...choices(FORUMS, t, 'legal.risk.caseForumKind')] },
    { key: 'passed', label: t('legal.case.nextDate'), options: [{ value: '', label: t('legal.risk.anyDeadline') }, { value: '1', label: t('legal.risk.onlyPassed') }] },
]);

const columns = computed(() => withCompany([
    { key: 'title', label: t('legal.case.one'), primary: true, prose: true },
    { key: 'stage', label: t('legal.case.kindAndStage') },
    { key: 'heard', label: t('legal.case.heardBy') },
    { key: 'next', label: t('legal.case.nextDate'), nowrap: true },
    { key: 'responsible', label: t('legal.risk.responsibleLabel') },
], every.value, t('legal.frame.company')));

const titled = (row) => titleOf(row, locale.value) ?? t('legal.risk.titleWithheld');
const sideOf = (row) => (row.counterparty
    ? t(`legal.case.sideWith.${row.posture}`, { name: nameIn(row.counterparty) })
    : t(`legal.risk.casePosture.${row.posture}`));
const heardBy = (row) => row.forum_name ?? inLanguage(locale.value, row.authority, row.authority_ar) ?? t(`legal.risk.caseForumKind.${row.forum}`);
const on = (key, date) => isolateFigures(t(`legal.case.${key}`, { date: formatDate(date, locale.value) }));

/* ── Opening one ───────────────────────────────────────────────────────────────────────── */

const opening = ref(false);
const opened = (one) => router.push({ name: 'legal.case', params: { case: one.id } });
</script>

<template>
  <LegalPage :title="t('legal.case.title')" :subtitle="t('legal.case.subtitle')" entity several :follows="['place', 'form']">
    <template v-if="mayWrite && !every" #actions>
      <UiButton variant="primary" @click="opening = true">{{ t('legal.case.open') }}</UiButton>
    </template>

    <ResourceState :resource="waiting">
      <div class="first">
        <LeadFigure :label="t(first?.is_overdue ? 'legal.case.passedDeadline' : 'legal.case.nextDeadline')" :statement="lead">
          <template v-if="first">
            <OpenableName :to="page(first)" class="first__title">{{ nameIn(titled(first)) }}</OpenableName>
            <p v-if="every"><bdi>{{ companyOf(first, locale) }}</bdi></p>
            <p>{{ t(`legal.risk.caseType.${first.type}`) }}: {{ t(`legal.risk.caseStage.${first.stage}`) }}</p>
            <p><bdi>{{ heardBy(first) }}</bdi></p>
          </template>
          <p v-else>{{ t('legal.case.nothingOpenNote') }}</p>
        </LeadFigure>
        <FigureStrip v-if="!every" :figures="facts" />
        <EachCompany v-else :meta="count" :address="list.address" :figures="each" />
      </div>
    </ResourceState>

    <PageSection :title="t('legal.case.list')" :subtitle="meta?.may_read_parties === false ? t('legal.risk.partiesWithheld') : null">
      <template v-if="narrowed" #actions>
        <router-link :to="list.address(Object.fromEntries(NARROWS.map((name) => [name, undefined])))" class="clear">{{ t('legal.frame.clearFilters') }}</router-link>
      </template>
      <FilterBar :hidden="list.narrowed(BEHIND)" class="menus">
        <UiField v-for="menu in menus.filter(({ key }) => !BEHIND.includes(key))" :key="menu.key" :label="menu.label" :for-id="`cases-${menu.key}`">
          <UiSelect :id="`cases-${menu.key}`" :model-value="filters[menu.key]" :options="menu.options" @update:model-value="list.set({ [menu.key]: $event })" />
        </UiField>
        <template #more>
          <UiField v-for="menu in menus.filter(({ key }) => BEHIND.includes(key))" :key="menu.key" :label="menu.label" :for-id="`cases-${menu.key}`">
            <UiSelect :id="`cases-${menu.key}`" :model-value="filters[menu.key]" :options="menu.options" @update:model-value="list.set({ [menu.key]: $event })" />
          </UiField>
        </template>
      </FilterBar>
      <ResourceState :resource="list.resource">
        <HiddenByOpening v-if="list.hidden.value > 0" :list="list" :opens-with="t('legal.risk.show.open')" />
        <StateBlock v-else-if="rows.length === 0" state="empty" :body="t(narrowed || viewed ? 'legal.case.noneMatch' : auth.isFromOutside ? 'legal.portal.assigned.none' : 'legal.case.noneRecorded')" :retryable="false" />
        <div v-else class="framed">
          <DataTable :columns="columns" :rows="rows" :row-to="page">
            <template #cell-company="{ row }"><bdi>{{ companyOf(row, locale) }}</bdi></template>
            <template #cell-title="{ row }">
              <OpenableName :to="page(row)" class="row__title" @click.stop>{{ nameIn(titled(row)) }}</OpenableName>
              <span class="row__under">{{ sideOf(row) }}</span>
            </template>
            <template #cell-stage="{ row }">
              <span class="row__cell">
                <span class="row__kind">{{ t(`legal.risk.caseType.${row.type}`) }}</span>
                <StatusChip v-if="row.is_proposal" tone="brand" :label="t('legal.risk.proposed')" />
                <StatusChip v-else :tone="stageTone(row)" :label="t(`legal.risk.caseStage.${row.stage}`)" />
              </span>
            </template>
            <template #cell-heard="{ row }"><bdi>{{ heardBy(row) }}</bdi></template>
            <template #cell-next="{ row }">
              <span v-if="row.is_closed" class="row__quiet">{{ row.decision_on ? on('decidedOn', row.decision_on) : t(`legal.risk.caseStage.${row.stage}`) }}</span>
              <span v-else class="row__cell">
                <bdi v-if="row.action_deadline">{{ formatDate(row.action_deadline, locale) }}</bdi>
                <span v-else class="row__quiet">{{ t('legal.case.noDeadline') }}</span>
                <span v-if="row.is_overdue" class="row__late">{{ t('legal.risk.passed') }}</span>
                <span v-if="row.hearing_on" class="row__under">{{ on('hearingOn', row.hearing_on) }}</span>
              </span>
            </template>
            <template #cell-responsible="{ row }"><bdi>{{ row.responsible ?? t('legal.risk.unassigned') }}</bdi></template>
          </DataTable>
        </div>
        <TablePager v-if="meta?.last_page > 1" :meta="meta" @page="list.set({ page: $event })" @per-page="list.set({ per_page: $event })" />
      </ResourceState>
      <ReportLink report="legal_cases" :of="every ? 'every' : 'company'" />
    </PageSection>

    <CaseForm v-if="mayWrite && !every" :open="opening" @close="opening = false" @done="opened" />
  </LegalPage>
</template>

<style scoped>
.first { display: grid; gap: var(--space-3); }
.first p { margin: 0; }
.first__title { font-size: var(--type-2); font-weight: 500; color: var(--text); text-decoration-color: var(--border-control); text-underline-offset: 4px; }
.first__title:hover { color: var(--brand-ink); }
.clear { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.menus { margin-block-end: var(--space-3); }
.menus :deep(.filters__row > :first-child) { grid-column: auto; }
.row__cell { display: inline-block; }
.row__kind { display: block; margin-block-end: var(--space-1); }
.row__title { font-weight: 500; color: var(--text); text-decoration: none; }
.row__title:hover { color: var(--brand-ink); text-decoration: underline; }
.row__under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.row__late { display: block; font-size: var(--type-0); font-weight: 500; color: var(--danger-text); }
.row__quiet { color: var(--text-muted); }
@media (max-width: 640px) {
    .row__cell { text-align: end; }
    .row__kind { display: inline; margin-inline-end: var(--space-2); }
}
@media (min-width: 641px) {
    .framed { overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
}
</style>
