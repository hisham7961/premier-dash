<script setup>
/*
 * What has gone wrong or may, for one legal entity: what it could cost, where it is worst, and
 * every risk on the register. The register can be read over every company at once; what it could
 * cost and where it is worst are of one company, and are not added up.
 *
 * What an authority has imposed and what a rule might yet charge are two figures and never one:
 * the first is owed and the second may never be.
 */
import { computed, ref } from 'vue';
import CriticalBreaches from '../../components/legal/risk/CriticalBreaches.vue';
import DataTable from '../../components/DataTable.vue';
import EachCompany from '../../components/legal/EachCompany.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FigureStrip from '../../components/FigureStrip.vue';
import FigureValue from '../../components/FigureValue.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import PageSection from '../../components/PageSection.vue';
import PenaltyAmount from '../../components/legal/risk/PenaltyAmount.vue';
import PenaltyForecast from '../../components/legal/risk/PenaltyForecast.vue';
import ResourceState from '../../components/ResourceState.vue';
import RiskForm from '../../components/legal/risk/RiskForm.vue';
import RiskGrid from '../../components/legal/risk/RiskGrid.vue';
import RiskMarks from '../../components/legal/risk/RiskMarks.vue';
import StateBlock from '../../components/StateBlock.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import { risks as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useEntityResource } from '../../composables/useLegalScope.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { companyOf, EVERY, underItsCompany, withCompany } from '../../lib/everyCompany.js';
import { formatDate } from '../../lib/format.js';
import { choices, counted, foundFrom, inLanguage, LIKELIHOODS, nameIn, SEVERITIES, STANDINGS, titleOf, today } from '../../lib/legalRisk.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();

/* ── What is being looked at ───────────────────────────────────────────────────────────── */

const register = useLegalList(
    (entity, { show, found, passed, ...chosen }, signal) => api.list(entity, {
        ...chosen,
        ...(show === 'all' ? {} : { open: show !== 'closed' }),
        ...(passed ? { overdue: true } : {}),
        ...(found ? window(found) : {}),
    }, signal),
    ['found', 'show', 'severity', 'likelihood', 'determination', 'passed'],
    ['place', 'form'],
    { several: true },
);

const { filters, view, viewed, every } = register;
const page = (row) => ({ name: 'legal.risk', params: { risk: row.id }, query: underItsCompany(row, every.value) });
const found = computed(() => filters.value.found || 'any');

function window(key) {
    return { detected_from: foundFrom(key), detected_to: today() };
}

const inWindow = () => ({ ...view.value, from: foundFrom(found.value), to: today() });
const askedOf = () => JSON.stringify([view.value, found.value]);
const exposure = useEntityResource((entity, signal) => api.exposure(entity, inWindow(), signal), askedOf, { alone: true });
const grid = useEntityResource((entity, signal) => api.grid(entity, { ...inWindow(), open: true }, signal), askedOf, { alone: true });
/** What is open in each company, whatever the register below is narrowed to. One company has its own figures for it. */
const open = useEntityResource(async (entity, signal) => (entity === EVERY
    ? api.list(entity, { ...view.value, open: true, per_page: 1, ...(filters.value.found ? window(found.value) : {}) }, signal)
    : null), askedOf, { several: true });
const each = computed(() => [
    { key: 'open', label: t('legal.risk.openRisks'), opens: {} },
    { key: 'critical', label: t('legal.risk.criticalTitle'), tone: 'danger' },
    { key: 'proposals', label: t('legal.risk.proposals') },
]);

/* ── What it could cost ────────────────────────────────────────────────────────────────── */

const money = computed(() => exposure.data.value?.data ?? {});
const mayReadMoney = computed(() => money.value.may_read_financial_exposure !== false);
const cells = computed(() => grid.data.value?.data ?? null);
const openRisks = computed(() => counted(cells.value?.counted));

const facts = computed(() => [
    ...(mayReadMoney.value
        ? [{ key: 'imposed', label: t('legal.risk.imposed'), metric: money.value.imposed, tone: 'danger' }, { key: 'open', label: t('legal.risk.openRisks'), metric: openRisks.value, kind: 'count' }]
        : []),
    { key: 'late', label: t('legal.risk.pastDeadline'), metric: counted(cells.value?.overdue), kind: 'count', tone: 'danger', to: register.address({ passed: '1', show: undefined }) },
    { key: 'proposed', label: t('legal.risk.proposals'), metric: counted(cells.value?.proposed), kind: 'count' },
]);

/** How much of the register the figure stands on, and what it leaves out. */
const scope = computed(() => {
    const out = money.value.excluded ?? {};
    const { no_rate_rule_in_force: noRule = 0, ...unsaid } = out.no_amount ?? {};
    const notRecorded = Object.values(unsaid).reduce((sum, number) => sum + number, 0);

    return [
        money.value.counted !== undefined && tn('legal.risk.lookedAt', money.value.counted),
        noRule > 0 && tn('legal.risk.noAmountRule', noRule),
        notRecorded > 0 && tn('legal.risk.noAmountRecorded', notRecorded),
        out.unverified > 0 && tn('legal.risk.leftOutProposed', out.unverified),
        out.closed > 0 && tn('legal.risk.leftOutClosed', out.closed),
    ].filter(Boolean).map(isolateFigures);
});

/* Both are about how the amounts come together, and say nothing to a reader who may not see one. */
const alternatives = computed(() => (mayReadMoney.value ? money.value.excluded?.mutually_exclusive ?? [] : []));

const places = computed(() => (mayReadMoney.value ? money.value.by_jurisdiction ?? [] : []).map((row, index) => ({
    ...row, id: index, place: inLanguage(locale.value, row.jurisdiction, row.jurisdiction_ar) ?? t('legal.risk.placeUnknown'),
})));

const placeColumns = computed(() => [
    { key: 'place', label: t('legal.risk.place'), primary: true },
    { key: 'potential', label: t('legal.risk.potential'), numeric: true },
    { key: 'imposed', label: t('legal.risk.imposed'), numeric: true },
]);

/* ── The register ──────────────────────────────────────────────────────────────────────── */

const { meta, rows } = register;
const alwaysShown = computed(() => meta.value?.always_shown ?? []);
const elsewhere = computed(() => meta.value?.critical_elsewhere ?? []);
const withheld = computed(() => (meta.value === null ? null : [
    meta.value.may_read_financial_exposure === false && t('legal.risk.moneyWithheld'),
    meta.value.may_read_parties === false && t('legal.risk.partiesWithheld'),
].filter(Boolean).join(' ') || null));

const columns = computed(() => withCompany([
    { key: 'title', label: t('legal.risk.risk'), primary: true, prose: true },
    { key: 'marks', label: t('legal.risk.marks') },
    { key: 'penalty', label: t('legal.risk.penalty') },
    { key: 'deadline', label: t('legal.risk.deadline'), nowrap: true },
    { key: 'handling', label: t('legal.risk.handling') },
], every.value, t('legal.frame.company')));

const menus = computed(() => [
    { key: 'show', label: t('legal.risk.show.label'), options: [{ value: '', label: t('legal.risk.show.open') }, ...choices(['closed', 'all'], t, 'legal.risk.show')] },
    { key: 'severity', label: t('legal.risk.severityLabel'), options: [{ value: '', label: t('legal.risk.anySeverity') }, ...choices(SEVERITIES, t, 'legal.risk.severity')] },
    { key: 'likelihood', label: t('legal.risk.likelihoodLabel'), options: [{ value: '', label: t('legal.risk.anyLikelihood') }, ...choices(LIKELIHOODS, t, 'legal.risk.likelihood')] },
    { key: 'determination', label: t('legal.risk.standing'), options: [{ value: '', label: t('legal.risk.anyStanding') }, ...choices(STANDINGS, t, 'legal.risk.determination')] },
    { key: 'passed', label: t('legal.risk.deadline'), options: [{ value: '', label: t('legal.risk.anyDeadline') }, { value: '1', label: t('legal.risk.onlyPassed') }] },
]);

const NARROWS = ['show', 'severity', 'likelihood', 'determination', 'passed'];
const BEHIND = ['likelihood', 'passed'];
const narrowed = computed(() => register.narrowed(NARROWS) > 0);
const foundMenu = computed(() => choices(['any', 'months12', 'year', 'quarter'], t, 'legal.risk.foundWhen'));

function placeAndDay(risk) {
    const date = formatDate(risk.detected_on, locale.value);
    const place = inLanguage(locale.value, risk.jurisdiction, risk.jurisdiction_ar);

    return place ? t('legal.risk.foundIn', { place, date }) : t('legal.risk.foundOn', { date });
}

const list = ref(null);

/** A cell of the grid opens exactly the risks it counted. */
async function openCell({ severity, likelihood }) {
    await register.set({ severity, likelihood, show: undefined, determination: undefined, passed: undefined });
    list.value?.$el?.scrollIntoView?.({ block: 'start' });
}

/* ── Recording one ─────────────────────────────────────────────────────────────────────── */

const mayRecord = computed(() => auth.can('legal.manage_obligations'));
const recording = ref(false);

function recorded() {
    recording.value = false;
    [register.resource, exposure, grid].forEach((resource) => resource.load());
}
</script>

<template>
  <LegalPage :title="t('legal.risk.title')" :subtitle="t('legal.risk.subtitle')" entity several :follows="['place', 'form']">
    <template v-if="mayRecord && !every" #actions>
      <UiButton variant="primary" @click="recording = true">{{ t('legal.risk.record') }}</UiButton>
    </template>
    <template #choices>
      <UiField :label="t('legal.risk.found')" for-id="risks-found" class="found">
        <UiSelect id="risks-found" :model-value="found" :options="foundMenu" @update:model-value="register.set({ found: $event === 'any' ? undefined : $event })" />
      </UiField>
    </template>

    <CriticalBreaches :risks="alwaysShown" :elsewhere="elsewhere" :several="every" />

    <ResourceState v-if="every" :resource="open">
      <EachCompany :meta="open.data.value?.meta" :address="register.address" :figures="each" />
      <p class="none">{{ t('legal.risk.oneByOne') }}</p>
    </ResourceState>
    <ResourceState v-else :resource="exposure">
      <div class="cost">
        <LeadFigure v-if="mayReadMoney" :label="t('legal.risk.potential')" :metric="money.potential">
          <ul class="scope figures">
            <li v-for="line in scope" :key="line">{{ line }}</li>
          </ul>
        </LeadFigure>
        <LeadFigure v-else :label="t('legal.risk.openRisks')" :metric="openRisks" kind="count">
          <p class="scope">{{ t('legal.risk.moneyWithheld') }}</p>
        </LeadFigure>
        <FigureStrip :figures="facts" />
      </div>

      <PageSection v-for="group in alternatives" :key="group.group" :title="t('legal.risk.onlyOne')" :subtitle="t(`legal.risk.${group.because === 'undecided' ? 'undecided' : 'governed'}`)">
        <ul class="readings">
          <li v-for="reading in group.alternatives" :key="reading.risk_id">
            <router-link :to="{ name: 'legal.risk', params: { risk: reading.risk_id } }">{{ nameIn(titleOf(reading, locale) ?? t('legal.risk.titleWithheld')) }}</router-link>
            <FigureValue v-if="reading.penalty" :metric="reading.penalty" class="readings__figure" />
            <span v-else class="readings__quiet">{{ t('legal.risk.withheld') }}</span>
          </li>
        </ul>
      </PageSection>

      <PageSection v-if="places.length > 1" :title="t('legal.risk.byPlace')" framed>
        <DataTable :columns="placeColumns" :rows="places">
          <template #cell-potential="{ value }"><FigureValue :metric="value" /></template>
          <template #cell-imposed="{ value }"><FigureValue :metric="value" /></template>
        </DataTable>
      </PageSection>
    </ResourceState>

    <PageSection v-if="!every" :title="t('legal.risk.heat')">
      <ResourceState :resource="grid">
        <p v-if="cells.cells.length === 0" class="none">{{ t(viewed ? 'legal.view.nothing' : 'legal.risk.noneRecorded') }}</p>
        <RiskGrid v-else :grid="cells" @open="openCell" />
      </ResourceState>
    </PageSection>

    <PageSection ref="list" :title="t('legal.risk.register')" :subtitle="withheld">
      <template v-if="narrowed" #actions>
        <router-link :to="register.address(Object.fromEntries(NARROWS.map((name) => [name, undefined])))" class="clear">{{ t('legal.frame.clearFilters') }}</router-link>
      </template>
      <FilterBar :hidden="register.narrowed(BEHIND)" class="menus">
        <UiField v-for="menu in menus.filter(({ key }) => !BEHIND.includes(key))" :key="menu.key" :label="menu.label" :for-id="`risks-${menu.key}`">
          <UiSelect :id="`risks-${menu.key}`" :model-value="filters[menu.key]" :options="menu.options" @update:model-value="register.set({ [menu.key]: $event })" />
        </UiField>
        <template #more>
          <UiField v-for="menu in menus.filter(({ key }) => BEHIND.includes(key))" :key="menu.key" :label="menu.label" :for-id="`risks-${menu.key}`">
            <UiSelect :id="`risks-${menu.key}`" :model-value="filters[menu.key]" :options="menu.options" @update:model-value="register.set({ [menu.key]: $event })" />
          </UiField>
        </template>
      </FilterBar>
      <ResourceState :resource="register.resource">
        <StateBlock v-if="rows.length === 0" state="empty" :body="t(narrowed || viewed || found !== 'any' ? 'legal.risk.noneMatch' : 'legal.risk.noneRecorded')" :retryable="false" />
        <div v-else class="framed">
          <DataTable :columns="columns" :rows="rows" :row-to="page">
            <template #cell-company="{ row }"><bdi>{{ companyOf(row, locale) }}</bdi></template>
            <template #cell-title="{ row }">
              <router-link :to="page(row)" class="row__title" @click.stop>{{ nameIn(titleOf(row, locale) ?? t('legal.risk.titleWithheld')) }}</router-link>
              <span class="row__under">{{ isolateFigures(placeAndDay(row)) }}</span>
            </template>
            <template #cell-marks="{ row }"><RiskMarks :risk="row" /></template>
            <template #cell-penalty="{ row }"><PenaltyAmount :risk="row" /></template>
            <template #cell-deadline="{ row }">
              <span v-if="row.statutory_deadline" class="row__cell">
                <bdi>{{ formatDate(row.statutory_deadline, locale) }}</bdi>
                <span v-if="row.is_overdue" class="row__late">{{ t('legal.risk.passed') }}</span>
              </span>
              <span v-else class="row__quiet">{{ t('legal.risk.noDeadline') }}</span>
            </template>
            <template #cell-handling="{ row }">
              <span class="row__cell">
                {{ t(`legal.risk.remediation.${row.remediation_state}`) }}
                <span class="row__under">{{ row.responsible ?? t('legal.risk.unassigned') }}</span>
              </span>
            </template>
          </DataTable>
        </div>
        <TablePager v-if="meta?.last_page > 1" :meta="meta" @page="register.set({ page: $event })" @per-page="register.set({ per_page: $event })" />
      </ResourceState>
    </PageSection>

    <PageSection v-if="mayReadMoney && !every" :title="t('legal.risk.forecast')"><PenaltyForecast /></PageSection>

    <ExplainNotes :notes="[inLanguage(locale, meta?.note, meta?.note_ar), inLanguage(locale, money.caveat, money.caveat_ar), t('legal.risk.independentJudgements')]" />

    <RiskForm v-if="mayRecord && !every" :open="recording" @close="recording = false" @recorded="recorded" />
  </LegalPage>
</template>

<style scoped>
.found { flex: 0 1 220px; }
.cost { display: grid; gap: 12px; }
.scope { margin: 0; padding: 0; list-style: none; }
.none { margin: 0; font-size: 14px; line-height: 1.7; color: var(--text-muted); }
.menus { margin-block-end: 12px; }
.menus :deep(.filters__row > :first-child) { grid-column: auto; }
.clear { font-size: 13.5px; font-weight: 600; color: var(--brand-ink); }
.readings {
    margin: 0;
    padding: 0;
    list-style: none;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
}
.readings li {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    justify-content: space-between;
    gap: 4px 24px;
    padding: 12px 16px;
    font-size: 14px;
    line-height: 1.7;
}
.readings li + li { border-block-start: 1px solid var(--border); }
.readings a { flex: 1 1 18rem; min-width: 0; color: var(--text); text-decoration-color: var(--border-control); text-underline-offset: 4px; }
.readings__figure { font-weight: 600; }
.readings__quiet { color: var(--text-muted); }
.row__cell { display: inline-block; }
.row__title { font-weight: 600; color: var(--text); text-decoration: none; }
.row__title:hover { color: var(--brand-ink); text-decoration: underline; }
.row__under { display: block; margin-block-start: 2px; font-size: 12.5px; line-height: 1.6; color: var(--text-muted); }
.row__late { display: block; font-size: 12.5px; font-weight: 600; color: var(--danger-text); }
.row__quiet { color: var(--text-muted); }
@media (max-width: 640px) {
    .row__cell { text-align: end; }
}
@media (min-width: 641px) {
    .framed { overflow: hidden; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
}
</style>
