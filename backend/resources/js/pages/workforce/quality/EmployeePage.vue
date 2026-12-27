<script setup>
/* The performance of one AI employee: its measures, version by version and month by month, what it cost, what was found, and side by side with like work. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import BesidePart from '../../../components/workforce/quality/BesidePart.vue';
import DataTable from '../../../components/DataTable.vue';
import FactList from '../../../components/legal/FactList.vue';
import MeasureTable from '../../../components/workforce/quality/MeasureTable.vue';
import MonthsPart from '../../../components/workforce/quality/MonthsPart.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import ReviewList from '../../../components/workforce/quality/ReviewList.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import WhoLine from '../../../components/workforce/shared/WhoLine.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { asLength, written } from '../../../lib/workforce/cost.js';
import { daysOf } from '../../../lib/strategy/words.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { tooFewFor } from '../../../lib/workforce/quality.js';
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
const facts = computed(() => {
    const { cost, load, median_seconds: median, models, results } = now.value;
    const spent = (cost?.spent ?? []).map((one) => [written(one.amount, one.currency, locale.value), one.per_result === null ? null : word('perResult', { amount: written(one.per_result, one.currency, locale.value) })].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', '));

    return [
        { key: 'results', label: word('results'), value: count(results) },
        { key: 'open', label: word('open'), value: [tn('workforce.quality.measures.open', load.open), load.late > 0 ? tn('workforce.quality.measures.late', load.late) : null, load.stuck > 0 ? tn('workforce.quality.measures.stuck', load.stuck) : null].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', '), sentence: true },
        { key: 'median', label: word('median'), value: median === null ? t('strategy.parts.notKnown') : asLength(median, tn), sentence: true },
        { key: 'models', label: word('models'), value: models.length > 0 ? formatList(models.map((one) => word('modelRuns', { model: `\u2068${one.model}\u2069`, n: count(one.results) })), locale.value) : word('noModel'), sentence: true },
        ...(cost === null ? [] : [{
            key: 'cost', label: word('cost'), sentence: true, value: costOf(spent, cost.unknown),
            note: cost.unknown > 0 ? tn('workforce.quality.employee.costUnknown', cost.unknown) : null,
        }]),
    ];
});
/** What its reader may not open is not counted for them, and that is said beside what is. */
const fewer = computed(() => { const n = tooFewFor(now.value?.measures ?? []); return n === null ? '' : ` ${isolateFigures(t('workforce.quality.performance.fewer', { n: count(n) }))}`; });
const leftOut = (n, said) => (n > 0 ? ` ${isolateFigures(said(n))}` : '');
const versionColumns = computed(() => [{ key: 'number', label: word('versionNumber') }, { key: 'state', label: word('standing') }, { key: 'results', label: word('results'), numeric: true, align: 'end' }]);
</script>

<template>
  <WorkforcePage :title="now ? inLocale(now.who, 'name', locale) : t('workforce.quality.pages.employee')" :subtitle="t('workforce.quality.pages.performance')">
    <RecordState :resource="list.resource" :title="word('notThere')" :body="word('notThereBody')">
      <div v-if="now" class="parts">
        <div class="head">
          <div class="head__who"><WhoLine :who="now.who" :size="44" /><OpenableLink v-if="now.who.to" class="way" :to="now.who.to">{{ word('toEmployee') }}</OpenableLink></div>
          <div class="head__narrow">
            <UiField :label="t('workforce.quality.performance.days')" for-id="employee-days"><UiSelect id="employee-days" :model-value="list.filters.value.days" :options="lengths" @update:model-value="(days) => list.set({ days })" /></UiField>
            <UiField :label="word('whichVersion')" for-id="employee-version"><UiSelect id="employee-version" :model-value="list.filters.value.version" :options="versions" @update:model-value="(version) => list.set({ version })" /></UiField>
            <UiField :label="word('beside')" for-id="employee-beside"><UiSelect id="employee-beside" :model-value="other" :options="others" @update:model-value="layBeside" /></UiField>
          </div>
        </div>
        <WorkforceRegion v-if="now.beside" :title="word('besideTitle')" :subtitle="now.beside.comparable ? isolateFigures(tn('workforce.quality.beside.works', now.beside.works.length)) : word('besideHow')"><BesidePart :beside="now.beside" :names="names" /></WorkforceRegion>
        <WorkforceRegion :title="word('measures')" :subtitle="`${isolateFigures(daysOf({ start: now.from, end: now.until }, locale))}. ${t('workforce.quality.performance.how')}${fewer}${leftOut(now.left_out, (n) => tn('workforce.quality.measures.leftOut', n))}`"><MeasureTable :measures="now.measures" /></WorkforceRegion>
        <WorkforceRegion :title="word('months')" :subtitle="word('monthsHow') + leftOut(now.months_left_out?.length, (n) => tn('workforce.quality.employee.monthsLeftOut', n))" :is-empty="() => now.months.length === 0" :empty="word('noMonths')"><MonthsPart :months="now.months" /></WorkforceRegion>
        <WorkforceRegion :title="word('found')" :is-empty="() => now.findings.length === 0" :empty="word('noneFound')">
          <template v-if="now.findings.length > 0" #actions><OpenableLink class="way" :to="`/workforce/quality/reviews?made_by=d${id}`">{{ word('allReviews') }}</OpenableLink></template>
          <ReviewList :reviews="now.findings" />
        </WorkforceRegion>
        <WorkforceRegion :title="word('work')"><FactList :facts="facts" /></WorkforceRegion>
        <WorkforceRegion :title="word('versions')" :is-empty="() => now.versions.length === 0" :empty="word('noVersions')">
          <DataTable :columns="versionColumns" :rows="now.versions" framed>
            <template #cell-number="{ row }">{{ isolateFigures(versionName(row.number)) }}</template>
            <template #cell-state="{ row }">{{ t(`workforce.quality.versionStates.${row.state}`) }}</template>
            <template #cell-results="{ row }">{{ count(row.results) }}</template>
          </DataTable>
        </WorkforceRegion>
      </div>
    </RecordState>
  </WorkforcePage>
</template>

<style scoped>
.parts { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.head { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: var(--space-4) var(--space-6); }
.head__who { display: grid; justify-items: start; gap: var(--space-1); min-width: 0; }
.head__narrow { display: grid; grid-template-columns: repeat(3, minmax(9rem, 13rem)); gap: var(--space-3); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
@media (max-width: 720px) { .head__narrow { grid-template-columns: repeat(2, minmax(0, 1fr)); width: 100%; } }
</style>
