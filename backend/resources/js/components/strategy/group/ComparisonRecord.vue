<script setup>
/* A comparison of options: the proposal as it was made, what is no longer so since, and the order as it comes out now. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import LaidOptions from './LaidOptions.vue';
import ListNotes from '../../legal/ListNotes.vue';
import PageSection from '../../PageSection.vue';
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { callsBy, optionAt, placeTone, placeWord } from '../../../lib/strategy/group.js';
import { decimalsOf, formatDecimal } from '../../../lib/money.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { pointsOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ record: { type: Object, required: true }, scope: { type: Object, required: true }, forms: { type: Object, default: null } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.group.proposal.${key}`, values);
const called = computed(() => callsBy(props.scope, locale.value));
const proposal = computed(() => props.record.proposal);
const money = (value) => (value === null || value === undefined ? t('strategy.parts.notKnown') : `${formatDecimal(value, { decimals: decimalsOf(value), locale: locale.value })} ${proposal.value.currency}`);
const columns = computed(() => [
    { key: 'place', label: t('strategy.group.laid.place'), numeric: true }, { key: 'title', label: t('strategy.group.laid.option'), primary: true, prose: true },
    { key: 'company', label: t('strategy.group.options.company') }, { key: 'need', label: t('strategy.group.laid.need'), numeric: true },
    { key: 'score', label: t('strategy.group.laid.score'), numeric: true }, { key: 'state', label: t('strategy.group.laid.stands') },
]);
const rows = computed(() => (proposal.value?.order ?? []).map((one) => ({
    ...one, id: one.option_id, place: one.place === null ? null : formatNumber(one.place, { locale: locale.value }), company: called.value(one.company_id),
    need: money(one.need), score: pointsOf(one.score, locale.value) ?? t('strategy.parts.notKnown'), code: one.state,
})));
// One that was asked for since stands only in the order of now.
const titles = computed(() => Object.fromEntries([...props.record.worked.rows.map(({ option }) => [option.id, option.title]), ...(proposal.value?.order ?? []).map((one) => [one.option_id, one.title])]));
const since = computed(() => (proposal.value?.since ?? []).map((one) => word(`since.${one.what}`, { option: asWritten(titles.value[one.option_id] ?? '') })));
</script>

<template>
  <PageSection v-if="proposal" :title="word('title')" :subtitle="word('by', { by: asWritten(proposal.by), when: formatDateTime(proposal.at, locale) })">
    <div v-if="since.length > 0" class="since" role="status"><p>{{ word('sinceTitle') }}</p><ul><li v-for="line in since" :key="line">{{ line }}</li></ul></div>
    <p v-if="proposal.available" class="sum">{{ word('available') }} <strong class="num">{{ money(proposal.available) }}</strong></p>
    <DataTable :columns="columns" :rows="rows">
      <template #cell-title="{ row }"><OpenableName class="name" :to="optionAt({ id: row.option_id, company_id: row.company_id })"><bdi>{{ row.title }}</bdi></OpenableName></template>
      <template #cell-company="{ row }"><bdi>{{ row.company }}</bdi></template>
      <template #cell-state="{ row }"><StatusChip :tone="placeTone(row.code)" :label="t(placeWord(row.code, proposal.available))" /></template>
    </DataTable>
    <ListNotes :notes="[word('stays'), word('amongThem')]" />
  </PageSection>
  <PageSection :title="word(proposal ? 'now' : 'order')" :subtitle="proposal ? word('nowNote') : null"><LaidOptions :worked="record.worked" :scope="scope" :forms="forms" /></PageSection>
</template>

<style scoped>
.since { margin-block-end: var(--space-3); padding: var(--space-3) var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--warning-text); background: var(--warning-tint); border-radius: var(--radius-md); }
.since p { margin: 0; font-weight: 500; }
.since ul { margin: 0; padding-inline-start: var(--space-4); list-style: disc; }
.sum { margin: 0 0 var(--space-2); font-size: var(--type-1); color: var(--text-muted); }
.sum strong { color: var(--text); }
.name { font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
</style>
