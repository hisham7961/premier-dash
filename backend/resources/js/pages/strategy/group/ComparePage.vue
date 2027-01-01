<script setup>
/*
 * Several companies over the same days: what each earned and how much of it was left leads, what it has in hand over what it owes stands beside it, each
 * in its own currency; then where each sells, what each expects, and what finished reports of a group add up.
 */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AheadBeside from '../../../components/strategy/group/AheadBeside.vue';
import AheadFilters from '../../../components/strategy/group/AheadFilters.vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import CompaniesEarn from '../../../components/strategy/group/CompaniesEarn.vue';
import CompaniesHold from '../../../components/strategy/group/CompaniesHold.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import GroupHead from '../../../components/strategy/group/GroupHead.vue';
import GroupNotes from '../../../components/strategy/group/GroupNotes.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import PageSection from '../../../components/PageSection.vue';
import PlainForm from '../../../components/legal/PlainForm.vue';
import RegionsBeside from '../../../components/strategy/group/RegionsBeside.vue';
import ReportsOfTheGroup from '../../../components/strategy/group/ReportsOfTheGroup.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import { SPANS, callsBy, daysIn } from '../../../lib/strategy/group.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { booksOf, lacksOf } from '../../../lib/strategy/performance.js';
import { formatDateRange, formatList } from '../../../lib/format.js';
import { refusalsOf } from '../../../lib/refusals.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const narrow = useNarrow('row');
const route = useRoute();
const router = useRouter();
const word = (key, values) => t(`strategy.group.compare.${key}`, values);
const set = (changes) => router.replace({ path: route.path, query: Object.fromEntries(Object.entries({ ...route.query, ...changes }).filter(([, value]) => value)) });

const mine = computed((before) => (route.name === 'strategy.portfolioCompare' || !before ? route.query : before));
const span = computed(() => (SPANS.includes(mine.value.span) ? mine.value.span : 'year'));
const days = computed(() => daysIn(mine.value));
const figure = computed(() => (mine.value.figure === 'net_profit' ? 'net_profit' : 'ledger_revenue'));
const months = computed(() => (['6', '12'].includes(mine.value.months) ? mine.value.months : '3'));

const performance = useStrategyResource((ask) => ask('/performance', days.value), { also: () => days.value });
const regions = useStrategyResource((ask) => ask('/regions', days.value), { also: () => days.value });
const ahead = useStrategyResource((ask) => ask('/ahead', { figure: figure.value, months: months.value }), { also: () => [figure.value, months.value] });
/** What each earns with, out of its profile. The figures stand without it as well. */
const ground = useStrategyResource((ask) => ask('/ground'));
const models = computed(() => ground.data.value?.data.groups.model ?? []);
const reports = useStrategyResource((ask) => ask('/reports'));
const scope = computed(() => [performance, regions, ahead, reports].map((one) => one.data.value?.scope).find(Boolean) ?? null);

const called = computed(() => callsBy(scope.value, locale.value));
/** Companies that earn in one way, chosen on the page and asked of nobody. */
const model = ref('');
const modelName = (one) => inLocale(one, 'name', locale.value);
const modelChoices = computed(() => [{ value: '', label: word('everyModel') }, ...models.value.map((one) => ({ value: one.key, label: modelName(one) }))]);
const rows = computed(() => {
    const only = models.value.find(({ key }) => key === model.value)?.company_ids;

    return (performance.data.value?.data ?? []).filter((one) => !only || only.includes(one.company_id));
});
const earnsWith = (id) => formatList(models.value.filter(({ company_ids: ids }) => ids.includes(id)).map(modelName), locale.value) || null;
const lacks = (one) => lacksOf(one, { label: (key) => word(`figures.${key}`), t, locale: locale.value });
/** Why a company has no figure at all stands where they would be. */
const whyOf = (one) => (one.state !== 'told' ? sentenceOf(one.said, locale.value) : lacks(one).map(({ text, labels, all }) => (all ? text : `${formatList(labels, locale.value)}: ${text}`)).join(' ') || null);
/** No company has figures of these days, and where they sold has none either for the same reason: what leads has said it for both. */
const isSaidAbove = computed(() => { const why = [...new Set([...rows.value.map((one) => (booksOf(one).length > 0 ? null : whyOf(one))), ...(regions.data.value?.data ?? []).map((one) => (one.state === 'told' ? null : sentenceOf(one.said, locale.value)))])]; return !regions.error.value && rows.value.length > 1 && why.length === 1 && why[0] !== null; });
const holds = computed(() => rows.value.some((one) => booksOf(one).length > 0));
const told = computed(() => performance.data.value?.data.find(({ state }) => state === 'told') ?? null);
/** What the figures are held against, and which figure of a company is missing where others are there. */
const notes = computed(() => [
    told.value?.before ? word('beforeDays', { days: formatDateRange(told.value.before.from, told.value.before.to, locale.value) }) : null,
    ...rows.value.filter((one) => booksOf(one).length > 0).flatMap((one) => lacks(one).map(({ text, labels, all }) => (all ? `${asWritten(called.value(one.company_id))}: ${text}` : `${asWritten(called.value(one.company_id))}, ${formatList(labels, locale.value)}: ${text}`))),
    word('marginNote'),
].filter(Boolean));
/** Days that are not over for every company are refused with a sentence, which is no failure of the page. */
const refused = computed(() => (performance.error.value?.status === 422 ? refusalsOf(performance.error.value, t, locale.value)[0] : null));
const spans = computed(() => SPANS.map((value) => ({ value, label: word(`spans.${value}`) })));
const own = computed(() => [{ key: 'from', type: 'date', label: word('from'), required: true }, { key: 'to', type: 'date', label: word('to'), required: true }]);
</script>

<template>
  <StrategyPage is-part :title="t('strategy.group.pages.portfolioCompare')" :subtitle="word('subtitle')">
    <GroupHead>
      <FilterBar slim class="asked">
        <UiField :label="word('days')" for-id="compare-span"><UiSelect id="compare-span" :options="spans" :model-value="span" @update:model-value="set({ span: $event === 'year' ? null : $event, from: null, to: null })" /></UiField>
        <UiField v-if="models.length > 0" :label="word('model')" for-id="compare-model"><UiSelect id="compare-model" v-model="model" :options="modelChoices" /></UiField>
      </FilterBar>
    </GroupHead>
    <PlainForm v-if="span === 'own'" class="own" :fields="own" :held="{ from: mine.from, to: mine.to }" :action="word('show')" :send="(body) => set({ from: body.from, to: body.to })" />
    <template v-if="refused"><PageSection :title="word('did')"><NothingYet :text="refused" /></PageSection><GroupNotes :scope="scope" /></template>
    <template v-else>
      <ResourceState :resource="performance" :rows="6">
        <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed ?? {}" form="plain" :wide="7" :rows="[460, 0]" @retry="again" /></template>
        <Gripping :form="holds ? 'step' : 'plain'" :wide="7" :rows="[460, 0]">
          <template #lead="{ grips }"><Tile rank="lead" :title="word('did')" :period="told ? formatDateRange(told.days.from, told.days.to, locale) : null" :wide="12" :grips="grips"><CompaniesEarn :rows="rows" :called="called" :note-of="earnsWith" :why-of="whyOf"><template v-if="span !== 'own'" #way><UiButton variant="primary" @click="set({ span: 'own' })">{{ word('chooseDays') }}</UiButton></template></CompaniesEarn></Tile></template>
          <template v-if="holds" #beside="{ grips }"><Tile :title="word('holds')" :wide="12" :grips="grips"><CompaniesHold :rows="rows" :called="called" /></Tile></template>
        </Gripping>
      </ResourceState>
      <GroupNotes :scope="scope" :also="notes" />
      <CenterRegion v-if="!isSaidAbove" :title="word('regions')" :subtitle="word('regionsNote')" :resource="regions"><template #default="{ answer }"><RegionsBeside :rows="answer.data" :called="called" /></template></CenterRegion>
    </template>
    <CenterRegion :title="word('ahead')" :subtitle="word('aheadNote')" :resource="ahead" :rows="6">
      <template v-if="!narrow" #actions><AheadFilters :figure="figure" :months="months" @choose="set" /></template>
      <AheadFilters v-if="narrow" class="which" :figure="figure" :months="months" @choose="set" />
      <AheadBeside :ahead="ahead.data.value.data" :called="called" />
    </CenterRegion>
    <CenterRegion :title="word('reports')" :resource="reports"><template #default="{ answer }"><ReportsOfTheGroup :told="answer.data" :called="called" /></template></CenterRegion>
  </StrategyPage>
</template>

<style scoped>
/* The two days and what shows them are one row on a desk; in a hand the days share theirs. */
.own { max-width: 48rem; grid-template-columns: minmax(0, 1fr) auto; align-items: end; }
.own :deep(> *) { grid-column: 1; }
.own :deep(> .plain__foot) { grid-area: 1 / 2; }
@media (max-width: 719px) {
    .own { grid-template-columns: minmax(0, 1fr); }
    .own :deep(> .plain__foot) { grid-area: auto; }
    .own :deep(.fields) { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-2); }
}
/* In a hand the choice of the days and of who is shown is one button at the end of the row of the pages; opened, or with a choice in sight, it has a row of its own. */
@media (max-width: 640px) {
    .asked.filters--folded:not(.is-open, :has(.filters__chosen)) { z-index: 1; place-content: end; block-size: 0; margin-block-start: calc(-1 * var(--space-3)); }
}
.which { margin-block-end: var(--space-4); }
</style>
