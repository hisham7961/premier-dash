<script setup>
/* Cases line by line: what it is about, what was expected and seen, and for how long. */
import { useRoute } from 'vue-router';
import DataTable from '../../DataTable.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StatusChip from '../../StatusChip.vue';
import ViewFigure from '../ViewFigure.vue';
import { CASE_TONES, entityOf } from '../../../lib/enterprise/money.js';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ cases: { type: Array, required: true } });
const { t, tn, locale } = useI18n();
const route = useRoute();
const word = (key, values) => t(`enterprise.ties.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const nameOf = ({ about }) => (about.key ? about.name : tn('enterprise.ties.ofADay', about.number, { day: formatDate(about.day, locale.value) }));
const columns = () => [
    { key: 'about', label: word('what'), primary: true }, { key: 'expected', label: word('expected'), numeric: true }, { key: 'observed', label: word('observed'), numeric: true },
    { key: 'difference', label: word('difference'), numeric: true }, { key: 'state', label: word('state') }, { key: 'days', label: word('age'), numeric: true },
];
</script>

<template>
  <DataTable :columns="columns()" :rows="cases" framed>
    <template #cell-about="{ row }">
      <span class="about">
        <OpenableLink :to="{ path: `/enterprise/cases/${row.id}`, query: entityOf(route) }"><bdi>{{ nameOf(row) }}</bdi></OpenableLink>
        <span>{{ say(row.kind.title) }}<template v-if="row.about.place">, <bdi>{{ row.about.place }}</bdi></template></span>
      </span>
    </template>
    <template #cell-expected="{ row }"><ViewFigure v-if="row.expected" :metric="row.expected" /><span v-else class="none">{{ word('none') }}</span></template>
    <template #cell-observed="{ row }"><ViewFigure v-if="row.observed" :metric="row.observed" /><span v-else class="none">{{ word('none') }}</span></template>
    <template #cell-difference="{ row }"><strong><ViewFigure :metric="row.difference" signed /></strong></template>
    <template #cell-state="{ row }">
      <span class="about"><StatusChip :label="say(row.state.title)" :tone="CASE_TONES[row.state.key]" /><span>{{ say(row.reason.title) }}</span><span v-if="row.waits_for_a_second">{{ word('waitsForOther') }}</span></span>
    </template>
    <template #cell-days="{ row }">{{ tn('enterprise.ties.days', row.days) }}</template>
  </DataTable>
</template>

<style scoped>
.about { display: grid; justify-items: start; gap: var(--space-1); min-width: 0; }
.about a { display: inline-flex; align-items: center; min-height: 32px; color: var(--brand-ink); text-decoration-line: underline; font-weight: 500; overflow-wrap: anywhere; }
.about > span:not([class]) { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.none { color: var(--text-muted); }
</style>
