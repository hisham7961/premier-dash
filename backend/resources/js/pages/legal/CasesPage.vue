<script setup>
/*
 * The case file of one legal entity, or of every one the reader may open: which matter has to be
 * answered first, and every one there is.
 */
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import CaseForm from '../../components/legal/case/CaseForm.vue';
import DataTable from '../../components/DataTable.vue';
import DayLine from '../../components/DayLine.vue';
import DayLead from '../../components/legal/DayLead.vue';
import DueDay from '../../components/legal/DueDay.vue';
import EachCompany from '../../components/legal/EachCompany.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import LegalRegister from '../../components/legal/LegalRegister.vue';
import NameCell from '../../components/legal/NameCell.vue';
import PageComing from '../../components/layout/PageComing.vue';
import ResourceState from '../../components/ResourceState.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import { cases as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useEntityResource } from '../../composables/useLegalScope.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { companyOf, underItsCompany, withCompany } from '../../lib/everyCompany.js';
import { daysTo } from '../../lib/entityWords.js';
import { formatDate } from '../../lib/format.js';
import { CASE_TYPES, FORUMS, SIDES, STAGES, stageTone } from '../../lib/legalCase.js';
import { choices, counted, inLanguage, nameIn, titleOf, today } from '../../lib/legalRisk.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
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
const { filters, meta, view, viewed, every } = list;
const page = (row) => ({ name: 'legal.case', params: { case: row.id }, query: underItsCompany(row, every.value) });

/* ── What has to be answered first, whatever is chosen below ───────────────────────────── */

const waiting = useEntityResource((entity, signal) => api.list(entity, { ...view.value, open: true }, signal), () => JSON.stringify(view.value), { several: true });
const count = computed(() => waiting.data.value?.meta ?? {});
const nothingOpen = computed(() => (every.value ? (count.value.companies ?? []).every(({ counts }) => counts.open === 0) : count.value.open === 0));
/** The server lists open cases by the day each has to be answered. */
const first = computed(() => waiting.data.value?.data.find(({ action_deadline: day }) => day !== null) ?? null);

/** Every day a case has to be answered by, along one line: the first of them is the day over it. */
const dated = computed(() => (waiting.data.value?.data ?? []).filter(({ action_deadline: day }) => day !== null));
const days = computed(() => dated.value.map((one) => ({ key: one.id, name: nameIn(titled(one)), days: daysTo(one.action_deadline, today()) })));
const far = (n) => (n === 0 ? t('legal.frame.dueToday') : tn(n > 0 ? 'legal.frame.dueIn' : 'legal.frame.dueAgo', Math.abs(n)));

const facts = computed(() => (every.value ? [] : [
    { key: 'undated', label: t('legal.case.withoutDeadline'), metric: counted(count.value.no_deadline) },
    { key: 'proposed', label: t('legal.case.proposals'), metric: counted(count.value.proposals) },
]));
const about = computed(() => (first.value
    ? [every.value && companyOf(first.value, locale.value), `${t(`legal.risk.caseType.${first.value.type}`)}: ${t(`legal.risk.caseStage.${first.value.stage}`)}`, heardBy(first.value)]
    : [t('legal.case.nothingOpenNote')]));
/** The same, company by company, where the file is of them all. */
const each = computed(() => [
    { key: 'open', label: t('legal.case.openCases'), opens: {} },
    { key: 'overdue', label: t('legal.case.late'), tone: 'danger', opens: { passed: '1' } },
    { key: 'no_deadline', label: t('legal.case.withoutDeadline') },
    { key: 'proposals', label: t('legal.case.proposals') },
]);

/* ── The register ──────────────────────────────────────────────────────────────────────── */

/** Those whose day has passed are the ones somebody has to do something about. Counted by the server, where it counts them. */
const late = computed(() => (every.value ? null : { key: 'late', label: t('legal.case.late'), held: count.value.overdue ?? null, shows: { passed: '1' } }));
const lenses = computed(() => [
    { key: 'open', label: t('legal.risk.show.open'), shows: {} },
    { key: 'late', label: t('legal.risk.onlyPassed'), shows: { passed: '1' } },
    { key: 'closed', label: t('legal.risk.show.closed'), shows: { show: 'closed' } },
    { key: 'all', label: t('legal.risk.show.all'), shows: { show: 'all' } },
]);
const narrowed = computed(() => list.narrowed(['show', 'type', 'stage', 'posture', 'forum', 'passed']) > 0);
const nothing = computed(() => t(narrowed.value || viewed.value ? 'legal.case.noneMatch' : auth.isFromOutside ? 'legal.portal.assigned.none' : 'legal.case.noneRecorded'));

/** What it rests on is told where nothing else is: a notice nobody entered is not here. */
const none = computed(() => (list.isFirst.value ? `${nothing.value} ${t('legal.case.nothingOpenNote')}` : nothing.value));

const BEHIND = ['posture', 'forum'];
const menus = computed(() => [
    { key: 'type', label: t('legal.case.kind'), options: [{ value: '', label: t('legal.case.anyKind') }, ...choices(CASE_TYPES, t, 'legal.risk.caseType')] },
    { key: 'stage', label: t('legal.case.stage'), options: [{ value: '', label: t('legal.case.anyStage') }, ...choices(STAGES, t, 'legal.risk.caseStage')] },
    { key: 'posture', label: t('legal.case.side'), options: [{ value: '', label: t('legal.case.anySide') }, ...choices(SIDES, t, 'legal.risk.casePosture')] },
    { key: 'forum', label: t('legal.case.heardBy'), options: [{ value: '', label: t('legal.case.anyForum') }, ...choices(FORUMS, t, 'legal.risk.caseForumKind')] },
]);

const columns = computed(() => withCompany([
    { key: 'title', label: t('legal.case.one'), primary: true, prose: true },
    { key: 'stage', label: t('legal.case.stage') },
    { key: 'responsible', label: t('legal.risk.responsibleLabel') },
    { key: 'next', label: t('legal.case.nextDate'), align: 'end', nowrap: true, figure: true },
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
/** Neither the head nor the list has an answer: that is said once, over the place of both, and asked again for both. */
const hasNone = (...all) => all.every((one) => one.data.value === null && !['idle', 'loading'].includes(one.state.value));
const isWithout = computed(() => hasNone(waiting, list.resource));
const askAgain = () => { waiting.load(); list.resource.load(); };
</script>

<template>
  <LegalPage :title="t('legal.case.title')" :subtitle="t('legal.case.subtitle')" entity several :follows="['place', 'form']">
    <!-- Where neither the days nor the list came, the page is one sentence, and a case can be opened all the same. -->
    <template v-if="mayWrite && !every && isWithout" #actions>
      <UiButton variant="primary" @click="opening = true">{{ t('legal.case.open') }}</UiButton>
    </template>
    <ResourceState :resource="waiting">
      <template #coming="{ state, closed }"><PageComing style="--coming-lead: 300px" :state="state" :told="closed" form="plain" @retry="askAgain" /></template>
      <DayLead
        v-if="!list.isFirst.value"
        :label="t(first?.is_overdue ? 'legal.case.passedDeadline' : 'legal.case.nextDeadline')"
        :on="first?.action_deadline ?? null"
        :statement="t(nothingOpen ? 'legal.case.nothingOpen' : 'legal.case.noDeadlines')"
        :title="first ? nameIn(titled(first)) : null"
        :to="first ? page(first) : null"
        :lines="about"
        :facts="facts"
      >
        <template v-if="days.length > 1" #drawing><DayLine :items="days" :label="t('legal.case.nextDate')" :today="t('legal.when.today')" :write="far" :height="146" @choose="(key) => router.push(page(dated.find(({ id }) => id === key)))" /></template>
      </DayLead>
      <EachCompany v-if="every" :meta="count" :address="list.address" :figures="each" />
    </ResourceState>

    <LegalRegister
      v-if="!isWithout"
      :list="list"
      :noun="t('legal.case.list')"
      :notes="[meta?.may_read_parties === false && t('legal.risk.partiesWithheld')]"
      :exception="late"
      :lenses="lenses"
      :nothing="none"
      :opens-with="t('legal.risk.show.open')"
      opening="line"
      report="legal_cases"
    >
      <template v-if="mayWrite && !every" #acts>
        <UiButton variant="secondary" @click="opening = true">{{ t('legal.case.open') }}</UiButton>
      </template>
      <template #bar>
        <FilterBar :hidden="list.narrowed(BEHIND)" :clear="narrowed ? () => list.clear() : null">
          <UiField v-for="menu in menus.filter(({ key }) => !BEHIND.includes(key))" :key="menu.key" :label="menu.label" :for-id="`cases-${menu.key}`">
            <UiSelect :id="`cases-${menu.key}`" :model-value="filters[menu.key]" :options="menu.options" @update:model-value="list.set({ [menu.key]: $event })" />
          </UiField>
          <template #more>
            <UiField v-for="menu in menus.filter(({ key }) => BEHIND.includes(key))" :key="menu.key" :label="menu.label" :for-id="`cases-${menu.key}`">
              <UiSelect :id="`cases-${menu.key}`" :model-value="filters[menu.key]" :options="menu.options" @update:model-value="list.set({ [menu.key]: $event })" />
            </UiField>
          </template>
        </FilterBar>
      </template>
      <template #default="{ rows }">
        <DataTable :columns="columns" :rows="rows" :row-to="page">
          <template #cell-company="{ row }"><bdi>{{ companyOf(row, locale) }}</bdi></template>
          <template #cell-title="{ row }">
            <NameCell :to="page(row)" :name="nameIn(titled(row))" :under="[t(`legal.risk.caseType.${row.type}`), sideOf(row), heardBy(row)]" />
          </template>
          <template #cell-stage="{ row }">
            <StatusChip v-if="row.is_proposal" tone="brand" :label="t('legal.risk.proposed')" />
            <StatusChip v-else :tone="stageTone(row)" :label="t(`legal.risk.caseStage.${row.stage}`)" />
          </template>
          <template #cell-responsible="{ row }"><bdi>{{ row.responsible ?? t('legal.risk.unassigned') }}</bdi></template>
          <template #cell-next="{ row }">
            <span v-if="row.is_closed" class="quiet">{{ row.decision_on ? on('decidedOn', row.decision_on) : t(`legal.risk.caseStage.${row.stage}`) }}</span>
            <template v-else>
              <DueDay :on="row.action_deadline">{{ t('legal.case.noDeadline') }}</DueDay>
              <span v-if="row.hearing_on" class="quiet quiet--under">{{ on('hearingOn', row.hearing_on) }}</span>
            </template>
          </template>
        </DataTable>
      </template>
    </LegalRegister>

    <CaseForm v-if="mayWrite && !every" :open="opening" @close="opening = false" @done="opened" />
  </LegalPage>
</template>

<style scoped>
.quiet { font-size: var(--type-1); color: var(--text-3); }
.quiet--under { display: block; }
</style>
