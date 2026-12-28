<script setup>
/* Every part of the score with its weight, what it was worked out from, and the sites and channels it was read on. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DataTable from '../../DataTable.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { percentOf } from '../../../lib/strategy/presence.js';
import { pointsOf, sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    parts: { type: Array, required: true },
    /** `{ [part]: { said, some, of, peers, places } }`. */
    basis: { type: Object, required: true },
    /** The sites and channels of the company, to name those a part was read on. */
    places: { type: Array, default: () => [] },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.presence.score.${key}`, values);
const columns = computed(() => [
    { key: 'name', label: word('part'), primary: true }, { key: 'value', label: word('value'), numeric: true }, { key: 'weight', label: word('weight'), numeric: true },
    { key: 'basis', label: word('basis'), prose: true }, { key: 'places', label: word('places'), prose: true },
]);
const placeOf = (id) => {
    const place = props.places.find((one) => one.id === id);

    return place && { id, name: inLocale(place, 'name', locale.value) ?? place.host, to: place.kind.value === 'site' ? `/strategy/presence/${id}` : `/strategy/channels?channel=${id}` };
};
const rows = computed(() => props.parts.map((part) => ({
    ...part, id: part.key, name: word(`names.${part.key}`), said: sentenceOf(part.missing ?? props.basis[part.key]?.said, locale.value),
    from: part.key === 'feedback' ? [] : (props.basis[part.key]?.places ?? []).map(placeOf).filter(Boolean),
})));
</script>

<template>
  <CenterRegion class="parts" :title="word('parts')" :subtitle="word('partsSubtitle')">
    <DataTable :columns="columns" :rows="rows">
      <template #cell-value="{ row }">{{ pointsOf(row.value, locale) ?? t('strategy.presence.notKnown') }}</template>
      <template #cell-weight="{ row }">{{ percentOf(row.weight, locale) }}</template>
      <template #cell-basis="{ row }">{{ isolateFigures(row.said ?? '—') }}</template>
      <template #cell-places="{ row }">
        <div>
          <OpenableLink v-if="row.key === 'feedback' && row.value !== null" class="place" to="/strategy/reputation?kind=review">{{ t('strategy.presence.pages.reputation') }}</OpenableLink>
          <OpenableLink v-for="one in row.from" :key="one.id" class="place" :to="one.to"><bdi>{{ one.name }}</bdi></OpenableLink>
          <template v-if="row.from.length === 0 && !(row.key === 'feedback' && row.value !== null)">—</template>
        </div>
      </template>
    </DataTable>
  </CenterRegion>
</template>

<style scoped>
.parts { margin-block-start: var(--space-5); }
.place { display: block; font-size: var(--type-1); line-height: var(--leading-read); font-weight: 500; color: var(--brand-ink); overflow-wrap: anywhere; }
</style>
