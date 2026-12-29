<script setup>
/*
 * What may follow. Four kinds with four words, and a fifth for what is not known enough yet: a change that
 * was seen, a reading that does not fit, an assumption and a forecast are never told in one voice. Each kind stands under its word with
 * what it means, said once.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import ConfidenceNote from '../ConfidenceNote.vue';
import FilterBar from '../../legal/FilterBar.vue';
import NothingHere from '../NothingHere.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import RowsByKind from '../RowsByKind.vue';
import TablePager from '../../TablePager.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import WatchOutlook from './WatchOutlook.vue';
import { daysOf, sentenceOf, sentencesOf } from '../../../lib/strategy/words.js';
import { formatDate } from '../../../lib/format.js';
import { inTheWayOfThePage, labelOf } from '../../../lib/strategy/rivals.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useRivalForms } from '../../../composables/useRivalForms.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const props = defineProps({ rival: { type: Number, default: null } });
const { t, locale } = useI18n();
const { choices } = useRivalForms();
const word = (key, values) => t(`strategy.rivals.ahead.${key}`, values);
const list = useStrategyList((ask, params) => ask('/rival-outlooks', { ...params, ...(props.rival ? { rival: props.rival } : {}) }), ['kind', 'state'], { also: () => props.rival, under: 'ahead', opens: { state: 'all' } });
const { resource, meta, filters, set } = list;
const lines = (all) => sentencesOf(all, locale.value).join(' ');

const rows = computed(() => list.rows.value.map((one) => ({
    key: one.id, one, name: inTheWayOfThePage(isolateFigures(sentenceOf(one.said, locale.value)), locale.value), to: `/strategy/changes?outlook=${one.id}`,
    about: [
        one.out_of_date ? sentenceOf(one.out_of_date, locale.value) : null,
        one.expected_from ? word('expected', { days: daysOf({ start: one.expected_from, end: one.expected_to ?? one.expected_from }, locale.value) }) : null,
        one.instead.length > 0 ? word('instead', { why: lines(one.instead) }) : null,
        one.kind.value === 'to_watch' ? lines(one.limits) : null,
        one.state.value === 'current' ? null : `${labelOf(one.state, locale.value)}. ${one.settled_on ? formatDate(one.settled_on, locale.value) : ''}`.trim(),
    ],
})));
/** The kinds in the order of what is known of them, each with what it means. */
const KINDS = ['forecast', 'observed_change', 'anomaly', 'hypothesis', 'to_watch'];
const HUES = { forecast: 'violet', observed_change: 'azure', anomaly: 'coral', hypothesis: 'graphite', to_watch: 'amber' };
const kinds = computed(() => [...new Set([...KINDS, ...rows.value.map(({ one }) => one.kind.value)])].map((kind) => ({ key: kind, hue: HUES[kind] ?? 'graphite', open: ['hypothesis', 'to_watch'].includes(kind), rows: rows.value.filter(({ one }) => one.kind.value === kind) })).filter(({ rows: some }) => some.length > 0)
    .map((one) => ({ ...one, name: labelOf(one.rows[0].one.kind, locale.value), means: t(`strategy.rivals.ahead.means.${one.key}`) })));
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="word('note')" :resource="resource" :rows="6">
    <FilterBar class="narrow">
      <UiField :label="word('kind')" for-id="ahead-kind"><UiSelect id="ahead-kind" :options="choices('natures', ['forecast', 'observed_change', 'hypothesis', 'anomaly', 'to_watch'])" :model-value="filters.kind" @update:model-value="set({ kind: $event })" /></UiField>
      <UiField :label="word('state')" for-id="ahead-state"><UiSelect id="ahead-state" :options="[{ value: '', label: t('strategy.rivals.words.outlook_states.current') }, ...choices('outlook_states', ['settled', 'replaced']).slice(1), { value: 'all', label: t('strategy.parts.region.everything') }]" :model-value="filters.state" @update:model-value="set({ state: $event })" /></UiField>
    </FilterBar>
    <RowsByKind v-if="rows.length > 0" :kinds="kinds">
      <template #within="{ row }"><ConfidenceNote v-if="row.one.kind.value !== 'to_watch'" :confidence="row.one.confidence" /></template>
      <template #acts="{ row }">
        <WatchOutlook v-if="row.one.kind.value === 'to_watch' && row.one.state.value === 'current'" :outlook="row.one" />
        <OpenableLink v-else class="way" :to="row.to" :aria-label="`${t('strategy.rivals.changes.effect')}: ${row.name}`">{{ t('strategy.rivals.changes.effect') }}</OpenableLink>
      </template>
    </RowsByKind>
    <NothingHere v-else :list="list" :none="word('none')" :opens-with="t('strategy.rivals.words.outlook_states.current')" />
    <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
  </CenterRegion>
</template>

<style scoped>
.narrow { margin-block-end: var(--space-3); }
.way { display: inline-flex; align-items: center; min-height: 36px; font-size: var(--type-1); font-weight: 500; color: var(--text); }
</style>
