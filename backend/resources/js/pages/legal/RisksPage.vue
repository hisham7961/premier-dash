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
import OpenableName from '../../components/OpenableName.vue';
import HiddenByOpening from '../../components/legal/HiddenByOpening.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import PageSection from '../../components/PageSection.vue';
import PenaltyForecast from '../../components/legal/risk/PenaltyForecast.vue';
import ResourceState from '../../components/ResourceState.vue';
import RiskForm from '../../components/legal/risk/RiskForm.vue';
import RiskGrid from '../../components/legal/risk/RiskGrid.vue';
import RiskTable from '../../components/legal/risk/RiskTable.vue';
import StateBlock from '../../components/StateBlock.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import { risks as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useEntityResource } from '../../composables/useLegalScope.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { EVERY } from '../../lib/everyCompany.js';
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
    { several: true, opens: { show: 'all' } },
);

const { filters, view, viewed, every } = register;
const found = computed(() => filters.value.found || 'any');

function window(key) {
    return { detected_from: foundFrom(key), detected_to: today() };
}

const inWindow = () => ({ ...view.value, from: foundFrom(found.value), to: today() });
const askedOf = () => JSON.stringify([view.value, found.value]);
/** All risks together are a page of their own to an adviser. Without it they read the ones they were given. */
const together = computed(() => auth.opensWhole('risk_picture'));
const exposure = useEntityResource(async (entity, signal) => (together.value ? api.exposure(entity, inWindow(), signal) : null), askedOf, { alone: true });
const grid = useEntityResource(async (entity, signal) => (together.value ? api.grid(entity, { ...inWindow(), open: true }, signal) : null), askedOf, { alone: true });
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
    <ResourceState v-else-if="together" :resource="exposure">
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
            <OpenableName :to="{ name: 'legal.risk', params: { risk: reading.risk_id } }">{{ nameIn(titleOf(reading, locale) ?? t('legal.risk.titleWithheld')) }}</OpenableName>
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

    <PageSection v-if="!every && together" :title="t('legal.risk.heat')">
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
        <HiddenByOpening v-if="register.hidden.value > 0" :list="register" :opens-with="t('legal.risk.show.open')" />
        <StateBlock v-else-if="rows.length === 0" state="empty" :body="t(narrowed || viewed || found !== 'any' ? 'legal.risk.noneMatch' : auth.isFromOutside ? 'legal.portal.assigned.none' : 'legal.risk.noneRecorded')" :retryable="false" />
        <RiskTable v-else :rows="rows" :every="every" />
        <TablePager v-if="meta?.last_page > 1" :meta="meta" @page="register.set({ page: $event })" @per-page="register.set({ per_page: $event })" />
      </ResourceState>
    </PageSection>

    <PageSection v-if="mayReadMoney && !every && together" :title="t('legal.risk.forecast')"><PenaltyForecast /></PageSection>

    <ExplainNotes :notes="[inLanguage(locale, meta?.note, meta?.note_ar), inLanguage(locale, money.caveat, money.caveat_ar), t('legal.risk.independentJudgements')]" />

    <RiskForm v-if="mayRecord && !every" :open="recording" @close="recording = false" @done="recorded" />
  </LegalPage>
</template>

<style scoped>
.found { flex: 0 1 220px; }
.cost { display: grid; gap: var(--space-3); }
.scope { margin: 0; padding: 0; list-style: none; }
.none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.menus { margin-block-end: var(--space-3); }
.menus :deep(.filters__row > :first-child) { grid-column: auto; }
.clear { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.readings {
    margin: 0;
    padding: 0;
    list-style: none;
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.readings li {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    justify-content: space-between;
    gap: var(--space-1) var(--space-5);
    padding: var(--space-3) var(--space-4);
    font-size: var(--type-1);
    line-height: var(--leading-body);
}
.readings li + li { border-block-start: 1px solid var(--border); }
.readings a { flex: 1 1 18rem; min-width: 0; color: var(--text); text-decoration-color: var(--border-control); text-underline-offset: 4px; }
.readings__figure { font-weight: 500; }
.readings__quiet { color: var(--text-muted); }
</style>
