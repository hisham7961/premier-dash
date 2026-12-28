<script setup>
/* What a report was worked out with: the approved versions of its day, and every exchange rate it used. */
import { computed } from 'vue';
import DataTable from '../DataTable.vue';
import NothingYet from '../legal/NothingYet.vue';
import PageSection from '../PageSection.vue';
import PolicyFacts from './PolicyFacts.vue';
import RowList from '../legal/RowList.vue';
import { asWritten } from '../../lib/bilingual.js';
import { GOVERNS, olderRate, PAPER_PAGES, said, stretchOf } from '../../lib/consolidation.js';
import { formatDate, formatNumber } from '../../lib/format.js';
import { useGroup } from '../../composables/useGroup.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ report: { type: Object, required: true } });

const { t, locale } = useI18n();
const { id, group } = useGroup();
const word = (key, params) => t(`consolidation.basis.${key}`, params);
const number = (n) => formatNumber(n, { locale: locale.value });

const versions = computed(() => Object.entries(GOVERNS).map(([kind, what]) => {
    const paper = props.report.rests_on[what];

    return {
        key: kind,
        name: t(`consolidation.tabs.${kind}`),
        to: paper && group.value.holds_all ? { name: PAPER_PAGES[kind], params: { group: id.value, paper: paper.id } } : null,
        about: [paper
            ? word('version', { version: number(paper.version), from: formatDate(paper.effective_from, locale.value), name: asWritten(paper.approved_by), on: formatDate(paper.approved_at, locale.value) })
            : word('noVersion')],
    };
}));

const columns = computed(() => [
    { key: 'pair', label: word('pair'), primary: true },
    { key: 'company', label: word('company') },
    { key: 'basis', label: word('basis') },
    { key: 'period', label: word('period'), nowrap: true },
    { key: 'rate', label: word('rate'), numeric: true, sentence: true },
]);
const rates = computed(() => props.report.rates.map((rate, at) => ({ ...rate, id: at, older: olderRate(rate) })));
</script>

<template>
  <PageSection :title="word('versions')" :subtitle="word('versionsBody')"><RowList :rows="versions" /></PageSection>
  <PageSection v-if="report.rests_on.policy" :title="t('consolidation.tabs.policies')"><PolicyFacts :policy="report.rests_on.policy" /></PageSection>

  <PageSection :title="word('rates')" :subtitle="word('ratesBody')" :framed="rates.length > 0">
    <DataTable v-if="rates.length > 0" :columns="columns" :rows="rates">
      <template #cell-pair="{ row }">{{ word('pairOf', { from: asWritten(row.from), to: asWritten(row.to) }) }}</template>
      <template #cell-company="{ row }"><bdi>{{ row.company?.name ?? t('consolidation.notYours') }}</bdi></template>
      <template #cell-basis="{ value }">{{ said(value, locale) }}</template>
      <template #cell-period="{ value }"><span class="figures">{{ stretchOf(value, locale) }}</span></template>
      <template #cell-rate="{ row }">
        <span v-if="row.rate !== null" class="num">{{ row.rate }}</span>
        <span v-else class="lost">{{ word('missingOn', { on: formatDate(row.missing_on, locale) }) }}</span>
        <span v-if="row.older" class="aside">{{ word(row.basis.code === 'monthly_average' ? 'beginsWith' : 'givenOn', { on: formatDate(row.older, locale) }) }}</span>
      </template>
    </DataTable>
    <NothingYet v-else :text="word('noRates')" />
  </PageSection>

  <p v-if="report.digest" class="digest">{{ word('digest') }} <code dir="ltr">{{ report.digest }}</code></p>
</template>

<style scoped>
.lost { font-weight: 500; color: var(--danger-text); }
.aside { display: block; font-size: var(--type-0); color: var(--text-muted); }
.digest { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
.digest code { font-family: var(--font-mono); font-size: var(--type-0); }
</style>
