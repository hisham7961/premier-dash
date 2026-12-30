<script setup>
/*
 * For one legal entity: what is met, on what evidence and how fresh that is, and what nobody knows.
 *
 * The share counts only the duties accepted evidence shows were met, out of all those that apply. What is confirmed wrong
 * stands beside it on the signal, outside every filter, and the duties under them lead with the day each is due.
 *
 * Over every company the reader may open, the duties are one list and each company keeps its own
 * share. What nobody has recorded and what no rule covers are read of one company at a time.
 */
import { computed, ref, shallowRef, watch } from 'vue';
import { useRouter } from 'vue-router';
import AddDuty from '../../components/legal/duty/AddDuty.vue';
import Beads from '../../components/records/Beads.vue';
import ConfirmedFindings from '../../components/legal/duty/ConfirmedFindings.vue';
import DataTable from '../../components/DataTable.vue';
import DueDay from '../../components/legal/DueDay.vue';
import DutiesOfEach from '../../components/legal/duty/DutiesOfEach.vue';
import EarlierPeriods from '../../components/legal/duty/EarlierPeriods.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import LegalRegister from '../../components/legal/LegalRegister.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import MissingPieces from '../../components/legal/duty/MissingPieces.vue';
import NameCell from '../../components/legal/NameCell.vue';
import PageSection from '../../components/PageSection.vue';
import PageComing from '../../components/layout/PageComing.vue';
import ResourceState from '../../components/ResourceState.vue';
import RestsOn from '../../components/legal/duty/RestsOn.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import StateBlock from '../../components/StateBlock.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import UncoveredSubjects from '../../components/legal/duty/UncoveredSubjects.vue';
import { duties as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useCompanyResource, useLegalEntity } from '../../composables/useLegalScope.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { useQuietColumns } from '../../composables/useQuietColumns.js';
import { useI18n } from '../../i18n/index.js';
import { inLocale } from '../../lib/bilingual.js';
import { companyOf, EVERY, underItsCompany, withCompany } from '../../lib/everyCompany.js';
import { formatDate, formatNumber } from '../../lib/format.js';
import { isUntold, optionsOf, placeAndPeriod, reasonOf, said, STATUS_TONES, STATUSES } from '../../lib/legalDuty.js';

const { t, tn, locale } = useI18n();
const { entityId, choose } = useLegalEntity();
const router = useRouter();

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

/** Every duty that applies as one bead under how it stands. Pressed, a standing brings its duties. */
const HUES = { compliant: 'teal', non_compliant: 'coral', at_risk: 'amber', under_review: 'sky', unknown: 'graphite', pending: 'chalk' };
const stands = computed(() => STATUSES.filter((status) => status !== 'not_applicable').map((status) => ({
    key: status, name: t(`legal.status.${status}`), held: counts.value[status], hue: HUES[status] ?? 'graphite', isOpen: ['unknown', 'pending'].includes(status),
})));
const standing = computed({
    get: () => filters.value.status || null,
    set: (status) => router.push({ ...list.address({ status: status ?? undefined, topic: undefined, due: undefined }), hash: '#duties' }),
});

/* ── The duties ────────────────────────────────────────────────────────────────────────── */

const rows = computed(() => (every.value ? list.rows.value : list.resource.data.value?.data.rows) ?? []);
const total = computed(() => (every.value ? rows.value.length : list.resource.data.value?.data.total) ?? 0);
/** There are duties to list, whatever the list is narrowed to. */
const listed = computed(() => (every.value ? report.value.companies.some((one) => one.counts.counts.total > 0) : counts.value.total > 0));

/** What the register reads: over one company its duties come inside the report, and over all of them as the list itself. */
const register = { ...list, rows, meta: computed(() => ({ ...meta.value, total: every.value ? meta.value?.total ?? total.value : total.value })) };

const { columns, same, isUsual } = useQuietColumns(() => withCompany([
    { key: 'title', label: t('legal.duty.duty'), primary: true, prose: true },
    { key: 'status', label: t('legal.duty.statusLabel') },
    { key: 'rests_on', label: t('legal.duty.restsOn'), prose: true, usual: true, of: (row) => (row.rests_on || row.evidence_awaiting > 0 || row.status === 'not_applicable' ? row.id : t('legal.duty.nothingAccepted')) },
    { key: 'owner', label: t('legal.duty.heldBy'), usual: true, of: (row) => row.owner ?? t('legal.duty.nobody') },
    { key: 'due_on', label: t('legal.duty.due'), align: 'end', nowrap: true, figure: true },
], every.value, t('legal.frame.company')), () => rows.value);

/** A reason two duties or more share is said once under the list, with the status it belongs to. */
const shared = computed(() => {
    const times = new Map();
    rows.value.forEach((row) => {
        const why = reasonOf(row, locale.value);
        if (why) times.set(why, { status: row.status, count: (times.get(why)?.count ?? 0) + 1 });
    });

    return new Map([...times].filter(([, { count }]) => count >= 2));
});
const reasons = computed(() => [...shared.value].map(([why, { status }]) => `${t(`legal.status.${status}`)}: ${why}`));

/** The days are what the list is looked at by; the status and the subject narrow it further. */
const lenses = computed(() => [
    { key: 'any', label: t('legal.duty.anyDay'), shows: {} },
    { key: 'overdue', label: t('legal.duty.pastItsDay'), shows: { due: 'overdue' } },
    { key: 'soon', label: t('legal.duty.withinDays', { days: meta.value?.due_soon_days ?? 30 }), shows: { due: 'soon' } },
    { key: 'nothing_recorded', label: t('legal.duty.earlier.filter'), shows: { due: 'nothing_recorded' } },
]);
const menus = computed(() => [
    { key: 'status', label: t('legal.duty.statusLabel'), options: [{ value: '', label: t('legal.duty.anyStatus') }, ...optionsOf(STATUSES, t, 'legal.status')] },
    { key: 'topic', label: t('legal.duty.subject'), options: [{ value: '', label: t('legal.duty.anySubject') }, ...optionsOf(report.value.topics, t, 'legal.topic')] },
]);
const notes = computed(() => (total.value > rows.value.length ? [isolateFigures(t('legal.duty.firstOnly', { shown: rows.value.length, total: total.value }))] : []));

const addressOf = (row) => ({ name: 'legal.duty', params: { duty: row.id }, query: underItsCompany(row, every.value) });
/** Each company is judged by the day it is where that company is. */
const todayOf = (row) => (every.value ? report.value.companies.find((one) => one.legal_entity_id === row.legal_entity_id)?.counts.today : report.value.today);
const isSettled = (row) => isUntold(row) || ['compliant', 'not_applicable'].includes(row.status);
const late = (row) => row.due_on !== null && row.due_on < todayOf(row) && !isSettled(row);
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
    <ResourceState v-if="report === null" :resource="list.resource">
      <template #coming="{ state, closed, again }"><PageComing style="--coming-lead: 330px" :state="state" :told="closed" form="plain" :rows="[232, 236]" @retry="again" /></template>
    </ResourceState>
    <template v-else>
      <div ref="top" class="head">
        <template v-if="every">
          <ConfirmedFindings :findings="report.confirmed_critical" named />
          <PageSection v-if="entities.length > 0" :title="t('legal.frame.eachCompany')" :subtitle="t('legal.frame.eachCompanyNote')" framed>
            <DutiesOfEach :entities="entities" @open="open" />
          </PageSection>
          <ListNotes :notes="off > 0 ? [tn('legal.frame.turnedOffFor', off)] : []" />
          <StateBlock v-if="!listed" state="empty" :body="t(list.viewed.value ? 'legal.view.nothing' : 'legal.duty.nothingYetEvery')" />
        </template>
        <template v-else-if="counts.total === 0">
          <ConfirmedFindings :findings="report.confirmed_critical" />
          <StateBlock v-if="list.viewed.value" state="empty" :body="t('legal.view.nothing')" />
          <StateBlock v-else state="unknown" :title="t('legal.duty.nothingYet')" :body="t('legal.duty.nothingYetBody')" />
        </template>
        <LeadArea v-else :label="t('legal.duty.met')" :metric="report.score" kind="percent" beside-first>
          <template #change><ul class="covers figures"><li v-for="line in covers" :key="line">{{ line }}</li></ul></template>
          <Beads v-model="standing" :label="t('legal.duty.statusLabel')" :groups="stands" picks />
          <template v-if="report.confirmed_critical?.count > 0" #beside><ConfirmedFindings :findings="report.confirmed_critical" /></template>
        </LeadArea>
      </div>

      <LegalRegister v-if="listed" id="duties" :list="register" :noun="t('legal.duty.list')" :notes="notes" :lenses="lenses" :nothing="none" opening="line" report="legal_duties">
        <template #bar>
          <FilterBar :clear="list.narrowed(NARROWS) > 0 ? () => list.clear() : null">
            <UiField v-for="menu in menus" :key="menu.key" :label="menu.label" :for-id="`duties-${menu.key}`">
              <UiSelect :id="`duties-${menu.key}`" :model-value="filters[menu.key]" :options="menu.options" @update:model-value="list.set({ [menu.key]: $event })" />
            </UiField>
          </FilterBar>
        </template>
        <template #default="{ rows: duties }">
          <DataTable :columns="columns" :rows="duties" :row-to="addressOf">
            <template #cell-company="{ row }"><bdi>{{ companyOf(row, locale) }}</bdi></template>
            <template #cell-title="{ row }"><NameCell :to="addressOf(row)" :name="said(row.title, locale)" :under="[where(row)]" /></template>
            <template #cell-status="{ row }">
              <span class="stands">
                <StatusChip :tone="STATUS_TONES[row.status]" :label="t(`legal.status.${row.status}`)" />
                <span v-if="reasonOf(row, locale)" :class="shared.has(reasonOf(row, locale)) ? 'sr-only' : 'quiet'">{{ reasonOf(row, locale) }}</span>
                <span v-if="row.override?.state === 'awaiting'" class="quiet">{{ t('legal.duty.aRequest', { status: t(`legal.status.${row.override.status}`) }) }}</span>
              </span>
            </template>
            <template #cell-rests_on="{ row }"><RestsOn :duty="row" :class="{ 'sr-only': isUsual('rests_on', row) }" /></template>
            <template #cell-owner="{ row, value }"><bdi v-if="value">{{ value }}</bdi><span v-else :class="isUsual('owner', row) ? 'sr-only' : 'quiet'">{{ t('legal.duty.nobody') }}</span></template>
            <template #cell-due_on="{ row }"><DueDay :on="row.due_on" :over="!late(row) && isSettled(row)">{{ t('legal.duty.noDate') }}</DueDay></template>
          </DataTable>
          <ListNotes :notes="[...reasons, ...same]" />
        </template>
      </LegalRegister>

      <Sheet v-if="!every && (report.missing.items.length > 0 || report.earlier || report.uncovered.jurisdictions.length > 0)">
        <SheetPart v-if="report.missing.items.length > 0" :title="t('legal.duty.missing')" :note="t('legal.duty.missingIntro')" beside><MissingPieces :pieces="report.missing.items" /></SheetPart>
        <EarlierPeriods
          v-if="report.earlier"
          :earlier="report.earlier"
          :to="{ ...list.address({ status: undefined, topic: undefined, due: 'nothing_recorded' }), hash: '#duties' }"
        />
        <SheetPart v-if="report.uncovered.jurisdictions.length > 0" :title="t('legal.duty.uncovered')" :note="said(report.uncovered.note, locale)" beside><UncoveredSubjects :places="report.uncovered.jurisdictions" /></SheetPart>
      </Sheet>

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
.covers { margin: 0; padding: 0; list-style: none; line-height: var(--leading-body); color: var(--text-3); }
.stands { display: inline-grid; justify-items: start; max-width: 24rem; }
.quiet { font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text-3); }
</style>
