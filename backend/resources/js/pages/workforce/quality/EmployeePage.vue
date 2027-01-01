<script setup>
/*
 * How good the work of one AI employee is: its measures drawn on the piece that leads, beside it what it did and what it cost, then what cannot be said yet.
 * While nothing could be counted all of it is one piece, for a block beside it would hold noughts alone. Side by side with like work, the months and what reviews found follow where there are any; how each measure is counted stands under the work where nothing is unknown, and is folded elsewhere.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import BesidePart from '../../../components/workforce/quality/BesidePart.vue';
import FactList from '../../../components/legal/FactList.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import HowCounted from '../../../components/workforce/quality/HowCounted.vue';
import MeasureTable from '../../../components/workforce/quality/MeasureTable.vue';
import MeasuresDrawn from '../../../components/workforce/quality/MeasuresDrawn.vue';
import MonthsPart from '../../../components/workforce/quality/MonthsPart.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import ReviewList from '../../../components/workforce/quality/ReviewList.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import Untold from '../../../components/ui/Untold.vue';
import VersionLines from '../../../components/workforce/quality/VersionLines.vue';
import WhoLine from '../../../components/workforce/shared/WhoLine.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { asLength, written } from '../../../lib/workforce/cost.js';
import { daysOf } from '../../../lib/strategy/words.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { inLocale, inOneLine, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { measured, tooFewFor } from '../../../lib/workforce/quality.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.employee.${key}`, values);
const id = String(useRoute().params.deployment);
const list = useWorkforceList((ask, params) => ask(`/performance/${id}`, params), ['days', 'version', 'with', 'with_version']);
const now = computed(() => list.resource.data.value?.data ?? null);
const count = (value) => formatNumber(value, { locale: locale.value });
const versionName = (number) => word('version', { n: count(number) });

const lengths = computed(() => [30, 90, 180, 365].map((n) => ({ value: n === 90 ? '' : String(n), label: tn('workforce.quality.performance.last', n) })));
const versions = computed(() => [{ value: '', label: word('everyVersion') }, ...now.value.versions.map((one) => ({ value: String(one.id), label: versionName(one.number) }))]);
/** Another version of its own as `v7`, somebody with the same role as `d12`. */
const others = computed(() => [
    { value: '', label: word('nobody') },
    ...now.value.versions.filter((one) => String(one.id) !== list.filters.value.version).map((one) => ({ value: `v${one.id}`, label: versionName(one.number) })),
    ...now.value.others.map((one) => ({ value: one.id, label: inLocale(one, 'name', locale.value) })),
]);
const other = computed(() => list.filters.value.with || (list.filters.value.with_version ? `v${list.filters.value.with_version}` : ''));
const layBeside = (value) => list.set(value.startsWith('v') ? { with: '', with_version: value.slice(1) } : { with: value, with_version: '' });
const names = computed(() => [
    now.value.version === null ? inLocale(now.value.who, 'name', locale.value) : versionName(now.value.version),
    others.value.find(({ value }) => value === other.value)?.label ?? inLocale(now.value.beside?.who, 'name', locale.value),
]);

/** What is only a part of it is said to be at least that, and where no run is known there is nothing to say. */
const costOf = (spent, unknown) => {
    if (spent.length === 0) return unknown > 0 ? t('strategy.parts.notKnown') : word('costNothing');

    return unknown > 0 ? spent.map((amount) => word('costAtLeast', { amount })).join('. ') : spent.join('. ');
};
/** Its one version is told with the work; more of them have their own piece. */
const isOneVersion = computed(() => now.value.versions.length === 1);
const facts = computed(() => {
    const { cost, findings, load, median_seconds: median, models } = now.value;
    const spent = (cost?.spent ?? []).map((one) => [written(one.amount, one.currency, locale.value), one.per_result === null ? null : word('perResult', { amount: written(one.per_result, one.currency, locale.value) })].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', '));

    return [
        { key: 'open', isNone: load.open === 0 && load.late === 0 && load.stuck === 0, label: word('open'), value: [tn('workforce.quality.measures.open', load.open), load.late > 0 ? tn('workforce.quality.measures.late', load.late) : null, load.stuck > 0 ? tn('workforce.quality.measures.stuck', load.stuck) : null].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', '), sentence: true },
        { key: 'median', label: word('median'), value: median === null ? t('strategy.parts.notKnown') : asLength(median, tn), sentence: true },
        { key: 'models', isNone: models.length === 0, label: word('models'), value: models.length > 0 ? formatList(models.map((one) => word('modelRuns', { model: `\u2068${one.model}\u2069`, n: count(one.results) })), locale.value) : word('noModel'), sentence: true },
        ...(cost === null ? [] : [{
            key: 'cost', isNone: spent.length === 0 && cost.unknown === 0, label: word('cost'), sentence: true, value: costOf(spent, cost.unknown),
            note: cost.unknown > 0 ? tn('workforce.quality.employee.costUnknown', cost.unknown) : null,
        }]),
        ...(isOneVersion.value ? [{ key: 'versions', label: word('versions'), value: inOneLine([versionName(now.value.versions[0].number), t(`workforce.quality.versionStates.${now.value.versions[0].state}`)], locale.value), sentence: true }] : []),
        { key: 'months', isNone: now.value.months.length === 0, label: word('months'), value: now.value.months.length === 0 ? word('noMonths') + monthsLeftOut.value : null, sentence: true },
        { key: 'found', isNone: findings.length === 0, label: word('found'), value: findings.length === 0 ? word('noneFound') : null, sentence: true },
    ];
});
/** What there is stands by name; what there is none of is said in full words, all of it in one paragraph. */
const told = computed(() => facts.value.filter(({ isNone }) => !isNone).map(({ isNone, ...fact }) => fact));
const noneOf = computed(() => facts.value.filter(({ isNone }) => isNone).map(({ value }) => `${value.replace(/\.$/, '')}.`).join(' '));
/** What cannot be said yet, each reason once. */
const untold = computed(() => [...Map.groupBy(now.value.measures.filter((one) => measured(one, t, locale.value) === null), (one) => saidIn(one.why ?? one.state, locale.value))].map(([why, ones]) => ({ why, names: ones.map((one) => inLocale(one, 'name', locale.value)) })));
const isCounted = computed(() => untold.value.reduce((sum, { names: some }) => sum + some.length, 0) < now.value.measures.length);
/** Where nothing is unknown and its one version is told with the work, how each is counted stands open under the work, and nothing of it is folded. */
const isHowBeside = computed(() => isCounted.value && untold.value.length === 0 && isOneVersion.value);
/** What its reader may not open is not counted for them, and that is said beside what is. */
const fewer = computed(() => { const n = tooFewFor(now.value?.measures ?? []); return n === null ? '' : ` ${isolateFigures(word('fewer', { n: count(n) }))}`; });
const leftOut = (n, said) => (n > 0 ? ` ${isolateFigures(said(n))}` : '');
const monthsLeftOut = computed(() => leftOut(now.value.months_left_out?.length, (n) => tn('workforce.quality.employee.monthsLeftOut', n)));
</script>

<template>
  <WorkforcePage :title="now ? inLocale(now.who, 'name', locale) : t('workforce.quality.pages.employee')">
    <template v-if="now" #narrow>
      <FilterBar>
        <UiField :label="t('workforce.quality.performance.days')" for-id="employee-days"><UiSelect id="employee-days" :model-value="list.filters.value.days" :options="lengths" @update:model-value="(days) => list.set({ days })" /></UiField>
        <UiField :label="word('whichVersion')" for-id="employee-version"><UiSelect id="employee-version" :model-value="list.filters.value.version" :options="versions" @update:model-value="(version) => list.set({ version })" /></UiField>
        <UiField :label="word('beside')" for-id="employee-beside"><UiSelect id="employee-beside" :model-value="other" :options="others" @update:model-value="layBeside" /></UiField>
      </FilterBar>
    </template>
    <RecordState :resource="list.resource" :title="word('notThere')" :body="word('notThereBody')">
      <div v-if="now" class="parts">
        <Tile v-if="!isCounted" class="parts__whole" rank="lead" :title="word('measures')" :period="isolateFigures(daysOf({ start: now.from, end: now.until }, locale))">
          <div class="bare">
            <div class="leads">
              <div class="leads__who"><WhoLine :who="now.who" :size="44" /></div>
              <p class="leads__none">{{ word('nothingYet') }}</p>
              <Untold :groups="untold" />
            </div>
            <div class="did">
              <h3>{{ word('work') }}</h3>
              <FactList :facts="[{ key: 'results', label: word('results'), value: count(now.results) }, ...told]" />
              <p v-if="noneOf" class="did__none">{{ isolateFigures(noneOf) }}</p>
              <div class="leads__foot"><p v-if="fewer || now.left_out > 0" class="note">{{ fewer }}{{ leftOut(now.left_out, (n) => tn('workforce.quality.measures.leftOut', n)) }}</p><OpenableLink v-if="now.who.to" class="way" :to="now.who.to">{{ word('toEmployee') }}</OpenableLink></div>
            </div>
          </div>
        </Tile>
        <Gripping v-else form="step" stacked>
          <template #lead="{ grips }">
            <Tile rank="lead" :title="word('measures')" :period="isolateFigures(daysOf({ start: now.from, end: now.until }, locale))" :grips="grips">
              <div class="leads">
                <div class="leads__who"><WhoLine :who="now.who" :size="44" /></div>
                <MeasuresDrawn :measures="now.measures" />
                <div class="leads__foot"><p v-if="fewer || now.left_out > 0" class="note">{{ fewer }}{{ leftOut(now.left_out, (n) => tn('workforce.quality.measures.leftOut', n)) }}</p><OpenableLink v-if="now.who.to" class="way" :to="now.who.to">{{ word('toEmployee') }}</OpenableLink></div>
              </div>
            </Tile>
          </template>
          <template #beside="{ grips }">
            <Tile hue="sky" :title="word('work')" :grips="grips">
              <div class="did"><p class="did__results"><strong class="big">{{ count(now.results) }}</strong> <span>{{ word('results') }}</span></p><FactList :facts="told" /><p v-if="noneOf" class="did__none">{{ isolateFigures(noneOf) }}</p></div>
            </Tile>
          </template>
          <Tile v-if="untold.length > 0" :title="t('workforce.work.result.unknown')"><Untold :groups="untold" /></Tile>
          <WorkforceRegion v-else-if="!isOneVersion" :title="word('versions')" :is-empty="() => now.versions.length === 0" :empty="word('noVersions')"><VersionLines :versions="now.versions" /></WorkforceRegion>
          <Tile v-else :title="word('how')"><HowCounted :measures="now.measures" /></Tile>
        </Gripping>
        <WorkforceRegion v-if="now.beside" :title="word('besideTitle')" :subtitle="now.beside.comparable ? isolateFigures(tn('workforce.quality.beside.works', now.beside.works.length)) : word('besideHow')"><BesidePart :beside="now.beside" :names="names" /></WorkforceRegion>
        <WorkforceRegion v-if="now.months.length > 0" :title="word('months')" :subtitle="word('monthsHow') + monthsLeftOut"><MonthsPart :months="now.months" /></WorkforceRegion>
        <WorkforceRegion v-if="now.findings.length > 0" :title="word('found')">
          <template #actions><OpenableLink class="way" :to="`/workforce/quality/reviews?made_by=d${id}`">{{ word('allReviews') }}</OpenableLink></template>
          <ReviewList :reviews="now.findings" />
        </WorkforceRegion>
        <WorkforceRegion v-if="(!isCounted || untold.length > 0) && !isOneVersion" :title="word('versions')" :is-empty="() => now.versions.length === 0" :empty="word('noVersions')"><VersionLines :versions="now.versions" /></WorkforceRegion>
        <FoldedPart v-if="!isHowBeside" :label="word('how')" :says="t('workforce.quality.performance.how')"><MeasureTable :measures="now.measures" /></FoldedPart>
      </div>
    </RecordState>
  </WorkforcePage>
</template>

<style scoped>
.parts { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.parts > .parts__whole { grid-column: 1; }
.leads { display: flex; flex-direction: column; gap: var(--space-5); flex: 1 1 auto; min-width: 0; }
.leads__who, .leads__foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.leads__foot { margin-block-start: auto; }
.leads__none { margin: 0; font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-name); }
/* While nothing was counted: what cannot be said, and beside it what is known of the work. */
.bare { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 380px), 1fr)); gap: var(--space-5) var(--space-7); }
.did h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.did { display: grid; gap: var(--space-4); align-content: start; flex: 1 1 auto; }
.did__results { display: flex; align-items: baseline; gap: var(--space-3); margin: 0; font-size: var(--type-3); }
.did__results strong { font-size: var(--type-6); font-weight: var(--weight-lead); }
.did__none { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: var(--weight-name); color: inherit; }
@media (max-width: 640px) { .leads { gap: var(--space-3); } }
</style>
