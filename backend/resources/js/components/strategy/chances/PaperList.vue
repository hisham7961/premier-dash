<script setup>
/* Papers one beneath the other: whether what was asked is met, what each lacks, how much money it needs at once, and whether its newest version was read. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StatusChip from '../../StatusChip.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { labelOf, REVIEW_TONES, sumOf, VERDICT_TONES } from '../../../lib/strategy/chances.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    papers: { type: Array, required: true },
    /** They are all about the opportunity in view, which is not named again. */
    ofOne: { type: Boolean, default: false },
});
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.papers.${key}`, values);
const columns = computed(() => [['name', { primary: true, prose: true }], ['verdict', { prose: true }], ['needed', { numeric: true }], ['review'], ['written']].map(([key, more]) => ({ key, label: word(`columns.${key}`), ...more })));
const rows = computed(() => props.papers.map((one) => ({
    id: one.id, one, name: one.name, needed: sumOf(one.needed, locale.value) ?? word('notWorkedOut'),
    lacks: one.gaps?.rows.length > 0 ? tn('strategy.chances.papers.lacks', one.gaps.rows.length) : null,
    written: one.written_on ? word('writtenAs', { n: formatNumber(one.version, { locale: locale.value }), when: formatDateTime(one.written_on, locale.value) }) : null,
})));
</script>

<template>
  <DataTable :columns="columns" :rows="rows" :row-to="(row) => `/strategy/papers/${row.id}`">
    <template #cell-name="{ row }">
      <OpenableLink class="name" :to="`/strategy/papers/${row.id}`"><bdi>{{ row.name }}</bdi></OpenableLink>
      <span v-if="!ofOne && row.one.opportunity" class="line"><bdi>{{ inLocale(row.one.opportunity, 'title', locale) }}</bdi></span>
      <span v-if="row.one.round > 1" class="line">{{ word('round', { n: row.one.round }) }}</span>
    </template>
    <template #cell-verdict="{ row }"><StatusChip v-if="row.one.verdict" :tone="VERDICT_TONES[row.one.verdict.value]" :label="labelOf(row.one.verdict, locale)" /><span v-if="row.lacks" class="line">{{ isolateFigures(row.lacks) }}</span></template>
    <template #cell-review="{ row }"><StatusChip v-if="row.one.review" :tone="REVIEW_TONES[row.one.review.value]" :label="labelOf(row.one.review, locale)" /></template>
    <template #cell-written="{ row }">{{ isolateFigures(row.written ?? '') }}<span v-if="row.one.out_of_date" class="line">{{ sentenceOf(row.one.out_of_date, locale) }}</span></template>
  </DataTable>
</template>

<style scoped>
.name { font-weight: 500; color: var(--brand-ink); text-decoration: none; overflow-wrap: anywhere; }
.line { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
