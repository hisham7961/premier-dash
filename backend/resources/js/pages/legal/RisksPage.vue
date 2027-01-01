<script setup>
/*
 * What has gone wrong or may, for one legal entity: what it could cost, where it is worst, and
 * every risk on the register. The register can be read over every company at once; what it could
 * cost and where it is worst are of one company, and are not added up.
 *
 * What an authority has imposed and what a rule might yet charge are two figures and never one:
 * the first is owed and the second may never be. A critical breach that is confirmed stands beside the figure on the
 * signal, whatever the register is narrowed to.
 */
import { computed, ref } from 'vue';
import BarField from '../../components/frame/BarField.vue';
import CriticalBreaches from '../../components/legal/risk/CriticalBreaches.vue';
import DataTable from '../../components/DataTable.vue';
import ForecastTile from '../../components/legal/risk/PenaltyForecast.vue';
import EachCompany from '../../components/legal/EachCompany.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FigureValue from '../../components/FigureValue.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import OpenableName from '../../components/OpenableName.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import LegalRegister from '../../components/legal/LegalRegister.vue';
import PageComing from '../../components/layout/PageComing.vue';
import ResourceState from '../../components/ResourceState.vue';
import RiskForm from '../../components/legal/risk/RiskForm.vue';
import RiskGrid from '../../components/legal/risk/RiskGrid.vue';
import RiskTable from '../../components/legal/risk/RiskTable.vue';
import Tile from '../../components/layout/Tile.vue';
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
import NoteLine from '../../components/ui/NoteLine.vue';
import { whyMissing } from '../../lib/figureNotes.js';
import { useI18n } from '../../i18n/index.js';
import { useNarrow } from '../../composables/useNarrow.js';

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
/** Without an open risk there is nothing to lay out: the register under it says so once. */
const hasGrid = computed(() => (cells.value?.cells.length ?? 0) > 0);

const facts = computed(() => [
    ...(mayReadMoney.value
        ? [{ key: 'imposed', label: t('legal.risk.imposed'), metric: money.value.imposed ?? {} }, { key: 'open', label: t('legal.risk.openRisks'), metric: openRisks.value, kind: 'count' }]
        : []),
    { key: 'late', label: t('legal.risk.pastDeadline'), metric: counted(cells.value?.overdue), kind: 'count' },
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
    ].filter(Boolean).map((said) => `${isolateFigures(said)}.`).join(' ');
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

/** Why a place has no amount, each reason once under the table, unless the piece above it says it. */
const amountsOf = ({ place, potential, imposed }) => [potential, imposed].map((metric) => ({ label: place, metric }));
const placesSay = computed(() => whyMissing(places.value.flatMap(amountsOf), { t, locale: locale.value }, [money.value.potential, money.value.imposed]));

/* ── The register ──────────────────────────────────────────────────────────────────────── */

const { meta } = register;
const alwaysShown = computed(() => meta.value?.always_shown ?? []);
const elsewhere = computed(() => meta.value?.critical_elsewhere ?? []);
const withheld = computed(() => [
    meta.value?.may_read_financial_exposure === false && t('legal.risk.moneyWithheld'),
    meta.value?.may_read_parties === false && t('legal.risk.partiesWithheld'),
]);

/** With no critical breach beside the figure, those whose day has passed are the ones that want somebody. */
const breached = computed(() => alwaysShown.value.length > 0 || elsewhere.value.length > 0);
const late = computed(() => (every.value || breached.value ? null : { key: 'late', label: t('legal.risk.pastDeadline'), held: cells.value?.overdue ?? null, shows: { passed: '1' } }));
const lenses = computed(() => [
    { key: 'open', label: t('legal.risk.show.open'), shows: {} },
    { key: 'late', label: t('legal.risk.onlyPassed'), shows: { passed: '1' } },
    { key: 'closed', label: t('legal.risk.show.closed'), shows: { show: 'closed' } },
    { key: 'all', label: t('legal.risk.show.all'), shows: { show: 'all' } },
]);
const menus = computed(() => [
    { key: 'severity', label: t('legal.risk.severityLabel'), options: [{ value: '', label: t('legal.risk.anySeverity') }, ...choices(SEVERITIES, t, 'legal.risk.severity')] },
    { key: 'determination', label: t('legal.risk.standing'), options: [{ value: '', label: t('legal.risk.anyStanding') }, ...choices(STANDINGS, t, 'legal.risk.determination')] },
    { key: 'likelihood', label: t('legal.risk.likelihoodLabel'), options: [{ value: '', label: t('legal.risk.anyLikelihood') }, ...choices(LIKELIHOODS, t, 'legal.risk.likelihood')] },
]);

const BEHIND = ['likelihood'];
const narrowed = computed(() => register.narrowed(['show', 'severity', 'likelihood', 'determination', 'passed']) > 0);
const nothing = computed(() => t(narrowed.value || viewed.value || found.value !== 'any' ? 'legal.risk.noneMatch' : auth.isFromOutside ? 'legal.portal.assigned.none' : 'legal.risk.noneRecorded'));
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
const isNarrow = useNarrow();

function recorded() {
    recording.value = false;
    [register.resource, exposure, grid].forEach((resource) => resource.load());
}
/** What is confirmed and critical comes with the register and stands beside the figure, so the head waits for both and is laid out once. */
const isAwaited = computed(() => register.resource.data.value === null && ['idle', 'loading'].includes(register.resource.state.value));
const lead = {
    ...exposure,
    data: computed(() => (isAwaited.value ? null : exposure.data.value)),
    state: computed(() => (isAwaited.value && exposure.state.value === 'ready' ? 'loading' : exposure.state.value)),
};
/** Neither the head nor the list has an answer: that is said once, over the place of both, and asked again for both. */
const hasNone = (...all) => all.every((one) => one.data.value === null && !['idle', 'loading'].includes(one.state.value));
const isWithout = computed(() => hasNone(exposure, register.resource));
const askAgain = () => { exposure.load(); grid.load(); register.resource.load(); };
</script>

<template>
  <LegalPage :title="t('legal.risk.title')" :subtitle="t('legal.risk.subtitle')" entity several :follows="['place', 'form']">
    <template #choices>
      <BarField :label="t('legal.risk.found')" for-id="risks-found">
        <UiSelect id="risks-found" :model-value="found" :options="foundMenu" @update:model-value="register.set({ found: $event === 'any' ? undefined : $event })" />
      </BarField>
    </template>

    <!-- In reach all the way down on a desk. In a hand it stands over the rows, so that no row of the page comes before what it could cost. -->
    <template v-if="mayRecord && !every && !isNarrow" #actions><UiButton variant="secondary" @click="recording = true">{{ t('legal.risk.record') }}</UiButton></template>

    <!-- A confirmed breach is said over every answer, and over an entity with nothing in its register as well: it may be another's. -->
    <CriticalBreaches v-if="every || !together || register.isFirst.value" :risks="alwaysShown" :elsewhere="elsewhere" :several="every" />

    <ResourceState v-if="every" :resource="open">
      <EachCompany :meta="open.data.value?.meta" :address="register.address" :figures="each" />
      <p class="none">{{ t('legal.risk.oneByOne') }}</p>
    </ResourceState>
    <template v-else-if="together && !register.isFirst.value">
      <ResourceState :resource="lead">
        <template #coming="{ state, closed }"><PageComing style="--coming-lead: 380px" :state="state" :told="closed" form="plain" @retry="askAgain" /></template>
        <LeadArea
          class="cost"
          :class="{ 'cost--drawn': hasGrid }"
          :label="t(mayReadMoney ? 'legal.risk.potential' : 'legal.risk.openRisks')"
          :metric="mayReadMoney ? money.potential : openRisks"
          :kind="mayReadMoney ? 'money' : 'count'"
          :finding="mayReadMoney ? null : t('legal.risk.moneyWithheld')"
          :facts="facts"
          beside-first
        >
          <template v-if="mayReadMoney && scope" #change><p class="scope figures">{{ scope }}</p></template>
          <template v-if="hasGrid || grid.state.value === 'error'" #default>
            <ResourceState :resource="grid">
              <h3 class="heat">{{ t('legal.risk.heat') }}</h3>
              <RiskGrid :grid="cells" @open="openCell" />
            </ResourceState>
          </template>
          <template v-if="breached" #beside><CriticalBreaches :risks="alwaysShown" :elsewhere="elsewhere" /></template>
          <template v-if="places.length > 1 || alternatives.length > 0" #others>
            <Tile :title="t(alternatives.length > 0 ? 'legal.risk.onlyOne' : 'legal.risk.byPlace')">
              <div v-for="group in alternatives" :key="group.group" class="group">
                <p class="none">{{ t(`legal.risk.${group.because === 'undecided' ? 'undecided' : 'governed'}`) }}</p>
                <ul class="readings">
                  <li v-for="reading in group.alternatives" :key="reading.risk_id">
                    <OpenableName :to="{ name: 'legal.risk', params: { risk: reading.risk_id } }">{{ nameIn(titleOf(reading, locale) ?? t('legal.risk.titleWithheld')) }}</OpenableName>
                    <FigureValue v-if="reading.penalty" :metric="reading.penalty" />
                    <span v-else class="none">{{ t('legal.risk.withheld') }}</span>
                  </li>
                </ul>
              </div>
              <template v-if="places.length > 1">
                <h3 v-if="alternatives.length > 0" class="second">{{ t('legal.risk.byPlace') }}</h3>
                <DataTable :columns="placeColumns" :rows="places">
                  <template #cell-potential="{ value }"><FigureValue :metric="value" /></template>
                  <template #cell-imposed="{ value }"><FigureValue :metric="value" /></template>
                </DataTable>
                <NoteLine :notes="placesSay" />
              </template>
            </Tile>
          </template>
        </LeadArea>
      </ResourceState>
    </template>

    <LegalRegister
      v-if="!isWithout"
      ref="list"
      :list="register"
      :noun="t('legal.risk.register')"
      :notes="withheld"
      :exception="late"
      :lenses="lenses"
      :nothing="nothing"
      :opens-with="t('legal.risk.show.open')"
      opening="line"
    >
      <template v-if="mayRecord && !every && isNarrow" #acts><UiButton variant="secondary" @click="recording = true">{{ t('legal.risk.record') }}</UiButton></template>
      <template #bar>
        <FilterBar :hidden="register.narrowed(BEHIND)" :clear="narrowed ? () => register.clear() : null">
          <UiField v-for="menu in menus.filter(({ key }) => !BEHIND.includes(key))" :key="menu.key" :label="menu.label" :for-id="`risks-${menu.key}`">
            <UiSelect :id="`risks-${menu.key}`" :model-value="filters[menu.key]" :options="menu.options" @update:model-value="register.set({ [menu.key]: $event })" />
          </UiField>
          <template #more>
            <UiField v-for="menu in menus.filter(({ key }) => BEHIND.includes(key))" :key="menu.key" :label="menu.label" :for-id="`risks-${menu.key}`">
              <UiSelect :id="`risks-${menu.key}`" :model-value="filters[menu.key]" :options="menu.options" @update:model-value="register.set({ [menu.key]: $event })" />
            </UiField>
          </template>
        </FilterBar>
      </template>
      <template #default="{ rows }"><RiskTable :rows="rows" :every="every" /></template>
    </LegalRegister>

    <ForecastTile v-if="mayReadMoney && !register.isFirst.value && !every && together && !isWithout" />

    <ExplainNotes :notes="[inLanguage(locale, meta?.note, meta?.note_ar), inLanguage(locale, money.caveat, money.caveat_ar), t('legal.risk.independentJudgements')]" />

    <RiskForm v-if="mayRecord && !every" :open="recording" @close="recording = false" @done="recorded" />
  </LegalPage>
</template>

<style scoped>
.none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.scope { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.heat { margin: 0 0 var(--space-3); font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.group { display: grid; gap: var(--space-3); }
.second { margin: var(--space-6) 0 var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--text-2); }
.readings { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.readings li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-1) var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); }
.readings a { min-width: 0; color: var(--text); }
/* What cannot all fall at once stands under the breach, beside the lead. */
@media (min-width: 1100px) {
    .cost:not(.area--alone):has(> .gripping__others) :deep(> .gripping__lead) { grid-row: 1 / span 2; }
    .cost:not(.area--alone) :deep(> .gripping__others) { grid-column: 2; }
}
/* The figure and what it stands on down one side, where the risks lie by how bad and how likely down the other: one piece, one question. */
@media (min-width: 1240px) {
    .cost--drawn :deep(.area__lead > .tile__body) { display: grid; grid-template-columns: minmax(0, 5fr) minmax(0, 7fr); gap: var(--space-7); }
    .cost--drawn :deep(.area__top) { flex-direction: column; flex-wrap: nowrap; justify-content: space-between; }
    .cost--drawn :deep(.area__answer) { flex: 0 1 auto; }
    .cost--drawn :deep(.area__figure:not(.area__figure--words)) { font-size: var(--type-5); line-height: var(--leading-tight); }
    .cost--drawn :deep(.area__facts) { display: grid; grid-template-columns: repeat(2, auto); }
    .cost--drawn :deep(.area__drawing) { margin: 0; padding: 0; }
}
</style>
