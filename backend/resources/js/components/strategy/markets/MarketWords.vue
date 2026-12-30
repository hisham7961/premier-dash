<script setup>
/* What was written down of a market in words: demand, problems, channels, what is uncertain. Shown as it was written, with who said it. */
import { computed, ref } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import EvidenceDialog from '../EvidenceDialog.vue';
import FilterBar from '../../legal/FilterBar.vue';
import RowList from '../../legal/RowList.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { BASIS_TONES, labelOf, pagerOf } from '../../../lib/strategy/markets.js';
import { formatDate, formatFacts, formatList } from '../../../lib/format.js';
import { inTheWayOfThePage } from '../../../lib/strategy/rivals.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const props = defineProps({
    market: { type: [Number, String], required: true },
    topics: { type: Array, required: true },
    mayEnter: { type: Boolean, default: false },
});
defineEmits(['enter', 'replace']);

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.markets.words.${key}`, values);
const opened = ref(null);
const list = useStrategyList((ask, params) => ask(`/markets/${props.market}/facts`, { ...params, in_words: 1 }), ['topic'], { also: () => props.market, under: 'said' });
const pager = computed(() => pagerOf(list.meta.value, 50));
const options = computed(() => [{ value: '', label: word('all') }, ...props.topics]);
const rows = computed(() => list.rows.value.map((fact) => ({
    key: fact.id, fact, name: fact.names.length > 0 ? inTheWayOfThePage(formatList(fact.names.map(asWritten), locale.value), locale.value) : labelOf(fact.topic, locale.value), quote: fact.text,
    about: [formatFacts([fact.names.length > 0 ? labelOf(fact.topic, locale.value) : null, fact.source_name ? asWritten(fact.source_name) : null, word('seen', { day: formatDate(fact.seen_on, locale.value) })], locale.value)],
    state: labelOf(fact.basis, locale.value), tone: BASIS_TONES[fact.basis.value],
})));
defineExpose({ load: list.resource.load });
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="word('subtitle')" :resource="list.resource" :withheld="(answer) => answer.meta.withheld">
    <template v-if="mayEnter" #actions><UiButton size="sm" @click="$emit('enter', list.filters.value.topic || null)">{{ word('enter') }}</UiButton></template>
    <FilterBar v-if="rows.length > 1 || list.isNarrowed.value" class="topic"><UiField :label="word('topic')" for-id="market-topic"><UiSelect id="market-topic" :options="options" :model-value="list.filters.value.topic" @update:model-value="list.set({ topic: $event })" /></UiField></FilterBar>
    <RowList v-if="rows.length > 0" :rows="rows">
      <template #acts="{ row }">
        <UiButton size="sm" variant="ghost" :aria-label="t('strategy.parts.evidence.openOf', { what: row.name })" @click="opened = { path: `/markets/${market}/facts/${row.key}/evidence`, what: row.name }">{{ t('strategy.parts.evidence.open') }}</UiButton>
        <UiButton v-if="mayEnter" size="sm" variant="ghost" :aria-label="`${t('strategy.markets.numbers.replace')}: ${row.name}`" @click="$emit('replace', row.fact)">{{ t('strategy.markets.numbers.replace') }}</UiButton>
      </template>
    </RowList>
    <p v-else class="none">{{ word(list.isNarrowed.value ? 'noneOfThis' : 'none') }}</p>
    <TablePager v-if="pager" :meta="pager" :per-page-options="[50]" @page="list.set({ page: $event })" />
    <EvidenceDialog :path="opened?.path ?? null" :what="opened?.what ?? null" @close="opened = null" />
  </CenterRegion>
</template>

<style scoped>
.topic { margin-block-end: var(--space-2); }
.none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
