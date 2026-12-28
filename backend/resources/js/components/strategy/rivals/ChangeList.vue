<script setup>
/* What changed at competitors, the newest first: what was seen before, what is seen now, when, how much it weighs and why. */
import { computed, ref } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import EvidenceDialog from '../EvidenceDialog.vue';
import FilterBar from '../../legal/FilterBar.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import RowList from '../../legal/RowList.vue';
import StatusChip from '../../StatusChip.vue';
import TablePager from '../../TablePager.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import UiSelect from '../../UiSelect.vue';
import { DIMENSIONS, inTheWayOfThePage, labelOf, NATURE_TONES, WEIGHT_TONES } from '../../../lib/strategy/rivals.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf, sentencesOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useRivalForms } from '../../../composables/useRivalForms.js';
import { useStrategyList } from '../../../composables/useStrategyList.js';

const props = defineProps({
    /** Of one competitor only. */
    rival: { type: Number, default: null },
});
const { t, locale } = useI18n();
const { choices } = useRivalForms();
const word = (key, values) => t(`strategy.rivals.changes.${key}`, values);
const list = useStrategyList((ask, params) => ask('/rival-changes', { ...params, ...(props.rival ? { rival: props.rival } : {}) }), ['weight', 'dimension', 'from', 'to'], { also: () => props.rival });
const { resource, meta, filters, set, clear, isNarrowed } = list;
const evidence = ref(null);
const day = (value) => formatDate(value, locale.value);

const rows = computed(() => list.rows.value.map((one) => ({
    key: one.id, one, name: inTheWayOfThePage(isolateFigures(sentenceOf(one.said, locale.value)), locale.value), to: `/strategy/changes?change=${one.id}`,
    about: [one.was_seen_on ? word('seenBetween', { day: day(one.seen_on), before: day(one.was_seen_on) }) : word('seenOn', { day: day(one.seen_on) }), sentencesOf(one.because, locale.value).join(' ')],
})));
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="word('note')" :resource="resource" :rows="6">
    <FilterBar class="narrow" :hidden="[filters.from, filters.to].filter(Boolean).length">
      <UiField :label="word('weight')" for-id="changes-weight"><UiSelect id="changes-weight" :options="choices('weights', ['material', 'notable', 'minor'])" :model-value="filters.weight" @update:model-value="set({ weight: $event })" /></UiField>
      <UiField :label="word('side')" for-id="changes-side"><UiSelect id="changes-side" :options="choices('dimensions', DIMENSIONS)" :model-value="filters.dimension" @update:model-value="set({ dimension: $event })" /></UiField>
      <template #more>
        <UiField :label="word('from')" for-id="changes-from"><UiInput id="changes-from" type="date" :model-value="filters.from" @update:model-value="set({ from: $event })" /></UiField>
        <UiField :label="word('to')" for-id="changes-to"><UiInput id="changes-to" type="date" :model-value="filters.to" @update:model-value="set({ to: $event })" /></UiField>
      </template>
    </FilterBar>
    <RowList v-if="rows.length > 0" :rows="rows">
      <template #within="{ row }"><div class="chips"><StatusChip :tone="WEIGHT_TONES[row.one.weight.value]" :label="labelOf(row.one.weight, locale)" /><StatusChip :tone="NATURE_TONES[row.one.nature.value]" :label="labelOf(row.one.nature, locale)" /></div></template>
      <template #acts="{ row }">
        <UiButton size="sm" variant="ghost" :aria-label="t('strategy.parts.evidence.openOf', { what: row.name })" @click="evidence = row">{{ t('strategy.parts.evidence.open') }}</UiButton>
        <OpenableLink class="way" :to="row.to" :aria-label="`${word('effect')}: ${row.name}`">{{ word('effect') }}</OpenableLink>
      </template>
    </RowList>
    <NothingYet v-else :text="isNarrowed ? t('strategy.parts.region.narrowed') : word('none')"><UiButton v-if="isNarrowed" size="sm" @click="clear()">{{ t('strategy.rivals.showAll') }}</UiButton></NothingYet>
    <TablePager v-if="meta && meta.last_page > 1" :meta="meta" @page="set({ page: $event })" @per-page="set({ per_page: $event })" />
    <EvidenceDialog :path="evidence ? `/rivals/${evidence.one.party.id}/evidence?of=change&id=${evidence.one.id}` : null" :what="evidence?.name ?? null" @close="evidence = null" />
  </CenterRegion>
</template>

<style scoped>
.narrow { margin-block-end: var(--space-3); }
.chips { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-2); }
.way { display: inline-flex; align-items: center; min-height: 36px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
