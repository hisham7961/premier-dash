<script setup>
/*
 * What a report was worked out with: the approved versions of its day, and every exchange rate it used. The averages of the months of one
 * pair are a course, and every rate stands under it with the day it is of.
 */
import { computed } from 'vue';
import Course from '../charts/Course.vue';
import DataTable from '../DataTable.vue';
import FactList from '../legal/FactList.vue';
import PolicyFacts from './PolicyFacts.vue';
import Sheet from '../layout/Sheet.vue';
import SheetPart from '../layout/SheetPart.vue';
import Tile from '../layout/Tile.vue';
import TileGrid from '../layout/TileGrid.vue';
import { asWritten } from '../../lib/bilingual.js';
import { GOVERNS, olderRate, PAPER_PAGES, said, stretchOf } from '../../lib/consolidation.js';
import { formatBucket, formatDate, formatDateTime, formatNumber } from '../../lib/format.js';
import { useGroup } from '../../composables/useGroup.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ report: { type: Object, required: true } });

const { t, locale } = useI18n();
const { id, group } = useGroup();
const word = (key, params) => t(`consolidation.basis.${key}`, params);
const number = (n) => formatNumber(n, { locale: locale.value });

const HUES = { structures: 'azure', policies: 'violet', charts: 'aqua' };
const versions = computed(() => Object.entries(GOVERNS).map(([kind, what]) => {
    const paper = props.report.rests_on[what];

    return {
        key: kind, hue: paper ? HUES[kind] : null, paper,
        name: t(`consolidation.tabs.${kind}`),
        to: paper && group.value.holds_all ? { name: PAPER_PAGES[kind], params: { group: id.value, paper: paper.id } } : null,
    };
}));

const pairOf = (rate) => word('pairOf', { from: asWritten(rate.from), to: asWritten(rate.to) });
/** Each pair with the averages of its months, the oldest first, where there are enough of them for a course. */
const courses = computed(() => {
    const pairs = new Map();
    for (const rate of props.report.rates) if (/^\d{4}-\d{2}$/.test(rate.period ?? '') && rate.rate !== null) {
        const key = `${rate.from}-${rate.to}-${rate.company?.id ?? ''}`;
        if (!pairs.has(key)) pairs.set(key, { key, name: pairOf(rate), whose: rate.company?.name ?? t('consolidation.notYours'), months: new Map() });
        pairs.get(key).months.set(rate.period, rate.rate);
    }

    return [...pairs.values()].map((pair) => ({ ...pair, months: [...pair.months].sort(([a], [b]) => a.localeCompare(b)) })).filter(({ months }) => months.length > 3)
        .map(({ months, ...pair }) => ({
            ...pair,
            steps: months.map(([period]) => ({ key: period, name: formatBucket(`${period}-01`, 'month', locale.value, { long: true }), short: formatBucket(`${period}-01`, 'month', locale.value) })),
            lines: [{ key: 'rate', name: word('rate'), values: months.map(([, rate]) => rate) }],
        }));
});
/** One pair of one company is named over its course, and not again on every line. */
const isOnePair = computed(() => courses.value.length > 0 && new Set(props.report.rates.map((rate) => `${rate.from}-${rate.to}-${rate.company?.id ?? ''}`)).size === 1);
/** A rate says as many places as tell one month from the next. */
const written = (value) => formatNumber(value, { locale: locale.value, decimals: Number(value) < 1 ? 5 : 3 });
const columns = computed(() => [
    ...(isOnePair.value ? [] : [{ key: 'pair', label: word('pair'), primary: true }, { key: 'company', label: word('company') }]),
    { key: 'period', label: word('period'), nowrap: true, primary: isOnePair.value },
    { key: 'basis', label: word('basis') },
    { key: 'rate', label: word('rate'), numeric: true, sentence: true },
]);
/** What is missing first, then the day the balances are taken at, then the months, the latest first. */
const rates = computed(() => props.report.rates.map((rate, at) => ({ ...rate, id: at, older: olderRate(rate) }))
    .sort((a, b) => (a.rate === null ? 0 : 1) - (b.rate === null ? 0 : 1) || (a.basis.code === 'closing' ? 0 : 1) - (b.basis.code === 'closing' ? 0 : 1) || String(b.period).localeCompare(String(a.period))));

const asked = computed(() => [
    { key: 'asked', label: t('consolidation.report.asked'), value: t('consolidation.report.askedBy', { name: asWritten(props.report.asked_by), on: formatDateTime(props.report.finished_at ?? props.report.asked_at, locale.value) }), sentence: true },
    { key: 'digest', label: word('digestName'), value: props.report.digest, mono: true },
]);
</script>

<template>
  <TileGrid>
    <Tile v-for="one in versions" :key="one.key" :hue="one.hue" :title="one.name" :to="one.to">
      <template v-if="one.paper">
        <p class="version big num">{{ number(one.paper.version) }}</p>
        <p class="version__says">{{ word('since', { from: formatDate(one.paper.effective_from, locale) }) }}</p>
        <p class="version__says">{{ word('by', { name: asWritten(one.paper.approved_by), on: formatDate(one.paper.approved_at, locale) }) }}</p>
      </template>
      <p v-else class="version__says">{{ word('noVersion') }}</p>
    </Tile>
  </TileGrid>

  <Sheet :title="word('rates')" :notes="rates.length > 0 ? [word('ratesBody'), word('versionsBody')] : [word('versionsBody')]">
    <SheetPart v-for="pair in courses" :key="pair.key" :title="pair.name" :note="pair.whose">
      <Course bare :steps="pair.steps" :lines="pair.lines" :label="pair.name" hue="azure" :write="written" :from-nought="false" :height="200" />
    </SheetPart>
    <SheetPart v-if="rates.length > 0" flush>
      <DataTable :columns="columns" :rows="rates" :most="6">
        <template #cell-pair="{ row }">{{ pairOf(row) }}</template>
        <template #cell-company="{ row }"><bdi>{{ row.company?.name ?? t('consolidation.notYours') }}</bdi></template>
        <template #cell-basis="{ value }">{{ said(value, locale) }}</template>
        <template #cell-period="{ value }"><span class="figures">{{ stretchOf(value, locale) }}</span></template>
        <template #cell-rate="{ row }">
          <span v-if="row.rate !== null" class="num">{{ row.rate }}</span>
          <span v-else class="lost">{{ word('missingOn', { on: formatDate(row.missing_on, locale) }) }}</span>
          <span v-if="row.older" class="aside">{{ word(row.basis.code === 'monthly_average' ? 'beginsWith' : 'givenOn', { on: formatDate(row.older, locale) }) }}</span>
        </template>
      </DataTable>
    </SheetPart>
    <SheetPart v-else><p class="none">{{ word('noRates') }}</p></SheetPart>
    <SheetPart v-if="report.rests_on.policy" :title="t('consolidation.tabs.policies')"><PolicyFacts :policy="report.rests_on.policy" /></SheetPart>
    <SheetPart><FactList :facts="asked" /></SheetPart>
  </Sheet>
</template>

<style scoped>
.version { margin: 0 0 var(--space-3); font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.version__says { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.lost { font-weight: var(--weight-word); color: var(--critical); }
.aside { display: block; font-size: var(--type-0); color: var(--text-3); }
.none { margin: 0; color: var(--text-2); }
</style>
