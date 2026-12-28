<script setup>
/*
 * Which approved model is good enough for which kind of work: first the answer for each kind, then the cases it
 * rests on. A model that was not asked enough is not called bad, and two that agree prove nothing.
 */
import { computed } from 'vue';
import DataTable from '../../../components/DataTable.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { countsOf, markOf, shareText } from '../../../lib/workforce/quality.js';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceList } from '../../../composables/useWorkforceList.js';
import { written } from '../../../lib/workforce/cost.js';

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.models.${key}`, values);
// The kind that is read is a word of the address and asks the server for nothing: it answers for all of them.
const list = useWorkforceList((ask) => ask('/quality/models'), ['kind']);
const kinds = computed(() => list.rows.value.map((one) => ({ ...one, id: one.kind.code, good: one.models.filter(({ state }) => state.code === 'good_enough') })));
const shown = computed(() => kinds.value.find(({ id }) => id === list.filters.value.kind) ?? kinds.value[0] ?? null);
const tabs = computed(() => kinds.value.map((one) => ({ value: one.id, label: saidIn(one.kind, locale.value) })));
const mayCost = computed(() => list.meta.value?.may.includes('view_costs') === true);
const never = computed(() => list.meta.value?.never_cheaper ?? []);
const nameOf = (one) => inLocale(one, 'name', locale.value);
const count = (value) => formatNumber(value, { locale: locale.value });
const missing = computed(() => t('strategy.parts.notKnown'));

const overview = computed(() => [{ key: 'kind', label: word('kind') }, { key: 'good', label: word('fits') }, { key: 'floor', label: word('floor'), numeric: true, align: 'end' }]);
const columns = computed(() => [
    { key: 'name', label: word('model') }, { key: 'state', label: word('fit') }, { key: 'share', label: word('right'), numeric: true, sentence: true, align: 'end' },
    { key: 'work', label: word('reviewed'), sentence: true }, { key: 'milliseconds', label: word('time'), numeric: true, sentence: true }, { key: 'is_local', label: word('where') },
    ...(mayCost.value ? [{ key: 'cost', label: word('cost'), numeric: true, align: 'end' }] : []), { key: 'evaluated_on', label: word('asked'), nowrap: true },
]);
const seconds = (milliseconds) => t('workforce.quality.models.seconds', { n: formatNumber(String(milliseconds / 1000), { locale: locale.value, decimals: 1 }) });
</script>

<template>
  <WorkforcePage :title="t('workforce.quality.pages.models')" :subtitle="word('subtitle')">
    <WorkforceRegion :title="word('overview')" :resource="list.resource" :is-empty="(answer) => answer.data.every((one) => one.models.length === 0)" :empty="word('none')" :rows="8">
      <div class="parts">
        <DataTable :columns="overview" :rows="kinds" framed>
          <template #cell-kind="{ row }"><span class="lines"><strong>{{ saidIn(row.kind, locale) }}</strong><small v-if="never.includes(row.id)">{{ word('neverCheaper') }}</small></span></template>
          <template #cell-good="{ row }">{{ row.good.length > 0 ? formatList(row.good.map(nameOf), locale) : word('noneFits') }}</template>
          <template #cell-floor="{ row }">{{ shareText(row.floor, locale) }}</template>
        </DataTable>
        <p class="note">{{ word('agreeing') }}</p>
        <template v-if="shown">
          <h3>{{ word('rests') }}</h3>
          <SegmentedTabs :model-value="shown.id" :options="tabs" :aria-label="word('kind')" @update:model-value="(kind) => list.set({ kind })" />
          <p class="note">{{ isolateFigures(word('least', { n: count(shown.least_cases), days: count(list.meta.value.most_days) })) }}</p>
          <DataTable :columns="columns" :rows="shown.models" framed>
            <template #cell-name="{ row }"><span class="lines"><bdi>{{ nameOf(row) }}</bdi><small v-if="row.provider"><bdi>{{ row.provider }}</bdi></small></span></template>
            <template #cell-state="{ row }"><StateMark :told="markOf('fit', row.state)" :why="row.why ? { text: row.why.en, text_ar: row.why.ar } : null" /></template>
            <template #cell-share="{ row }"><span class="lines lines--end"><strong class="figures">{{ shareText(row.share, locale) ?? missing }}</strong><small v-if="row.cases > 0">{{ isolateFigures(countsOf({ numerator: row.right, denominator: row.cases }, t, locale)) }}</small><small v-if="row.broke > 0">{{ isolateFigures(word('broke', { n: count(row.broke) })) }}</small></span></template>
            <template #cell-work="{ row }">{{ row.work.looked_at > 0 ? isolateFigures(word('accepted', { n: count(row.work.accepted), all: count(row.work.looked_at) })) : word('notReviewed') }}</template>
            <template #cell-milliseconds="{ row }">{{ row.milliseconds === null ? missing : isolateFigures(seconds(row.milliseconds)) }}</template>
            <template #cell-is_local="{ row }">{{ word(row.evaluated_on === null ? 'whereUnknown' : row.is_local ? 'inside' : 'outside') }}</template>
            <template #cell-cost="{ row }">{{ row.cost_micros === null ? missing : isolateFigures(written(String(row.cost_micros / 1000000), 'USD', locale)) }}</template>
            <template #cell-evaluated_on="{ row }">{{ row.evaluated_on ? formatDate(row.evaluated_on, locale) : word('never') }}</template>
          </DataTable>
        </template>
      </div>
    </WorkforceRegion>
  </WorkforcePage>
</template>

<style scoped>
.parts { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.parts h3 { margin: var(--space-3) 0 0; font-size: var(--type-2); line-height: var(--leading-body); }
.note { margin: 0; max-width: 60rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.lines { display: grid; }
.lines small { font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); white-space: normal; }
.lines--end { justify-items: end; }
</style>
