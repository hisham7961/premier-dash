<script setup>
/*
 * The newest number of each measure of a market, a row for each source. Two sources that disagree keep
 * their own rows and neither is chosen. How each is known stands in its own word beside it.
 */
import { computed, ref } from 'vue';
import DataTable from '../../DataTable.vue';
import EvidenceDialog from '../EvidenceDialog.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { BASIS_TONES, labelOf, numberOf, timeOf, webAddress } from '../../../lib/strategy/markets.js';
import { formatDate, formatFacts } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ measure, sources_disagree, facts }]`, as a market answers. */
    numbers: { type: Array, required: true },
    market: { type: [Number, String], required: true },
    /** What an offer is called, by its key. */
    offerName: { type: Function, default: () => null },
    mayReplace: { type: Boolean, default: false },
});
defineEmits(['replace']);

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.markets.numbers.${key}`, values);
const opened = ref(null);
const columns = computed(() => [
    { key: 'measure', label: word('measure'), primary: true, prose: true },
    { key: 'value', label: word('value'), numeric: true },
    { key: 'source', label: word('source'), prose: true },
    { key: 'acts', label: word('acts') },
]);
const rows = computed(() => props.numbers.flatMap((one) => one.facts.map((fact) => ({
    id: fact.id, fact, disagrees: one.sources_disagree, measure: labelOf(one.measure, locale.value),
    // Said under its name: what is counted, and for which of our offers.
    counts: formatFacts([fact.offer_key ? props.offerName(fact.offer_key) : null, fact.definition ? asWritten(fact.definition) : null], locale.value),
    value: numberOf(fact, { t, tn, locale: locale.value }), time: timeOf(fact, locale.value),
}))));
const whose = (fact) => fact.source_name ?? fact.entered_by;
</script>

<template>
  <div>
    <DataTable :columns="columns" :rows="rows" :most="12">
      <template #cell-measure="{ row }">
        <span class="what"><b>{{ row.measure }}</b><small v-if="row.counts">{{ isolateFigures(row.counts) }}</small><small v-if="row.disagrees" class="what__apart">{{ t('strategy.markets.disagree') }}</small></span>
      </template>
      <template #cell-value="{ row }"><span class="value"><bdi>{{ isolateFigures(row.value) }}</bdi><small><bdi>{{ row.time ? isolateFigures(row.time) : word('noTime') }}</bdi></small></span></template>
      <template #cell-source="{ row }">
        <span class="what">
          <a v-if="webAddress(row.fact.address)" :href="row.fact.address" target="_blank" rel="noopener noreferrer nofollow"><bdi>{{ whose(row.fact) }}</bdi></a>
          <bdi v-else>{{ whose(row.fact) ?? word('noSource') }}</bdi>
          <StatusChip :tone="BASIS_TONES[row.fact.basis.value]" :label="labelOf(row.fact.basis, locale)" />
          <small>{{ isolateFigures(word(row.fact.is_official ? 'readOn' : 'seenOn', { day: formatDate(row.fact.seen_on, locale) })) }}</small>
        </span>
      </template>
      <template #cell-acts="{ row }">
        <span class="acts">
          <UiButton size="sm" variant="ghost" :aria-label="t('strategy.parts.evidence.openOf', { what: row.measure })" @click="opened = { path: `/markets/${market}/facts/${row.id}/evidence`, what: row.measure }">{{ t('strategy.parts.evidence.open') }}</UiButton>
          <UiButton v-if="mayReplace && !row.fact.is_official" size="sm" variant="ghost" :aria-label="`${word('replace')}: ${row.measure}`" @click="$emit('replace', row.fact)">{{ word('replace') }}</UiButton>
        </span>
      </template>
    </DataTable>
    <EvidenceDialog :path="opened?.path ?? null" :what="opened?.what ?? null" @close="opened = null" />
  </div>
</template>

<style scoped>
.what { display: grid; justify-items: start; gap: var(--space-1); min-width: 0; overflow-wrap: anywhere; }
.what b { font-weight: 500; }
.what small { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.what .what__apart { font-weight: 500; color: var(--warning-text); }
.what a { color: var(--brand-ink); text-decoration-line: underline; }
.value { display: grid; gap: var(--space-1); max-width: 11rem; margin-inline-start: auto; white-space: normal; }
.value > bdi { font-weight: 500; white-space: normal; }
.value small { font-size: var(--type-1); color: var(--text-muted); }
.acts { display: grid; justify-items: start; gap: var(--space-1); white-space: nowrap; }
</style>
