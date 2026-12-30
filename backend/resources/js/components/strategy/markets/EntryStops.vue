<script setup>
/* What would stop us, agreed before the start; and under it what the paper is about: the activity, our offers and what was noted. */
import { computed } from 'vue';
import FactList from '../../legal/FactList.vue';
import MarketHolds from './MarketHolds.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatList } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ stops, activity, offer_keys, note }` of one version. */
    version: { type: Object, required: true },
    offerName: { type: Function, default: () => null },
});
const { t, locale } = useI18n();
const facts = computed(() => [
    { key: 'activity', label: t('strategy.markets.form.activity'), value: props.version.activity },
    { key: 'offers', label: t('strategy.markets.form.offers'), value: formatList(props.version.offer_keys.map((key) => props.offerName(key)).filter(Boolean).map(asWritten), locale.value) || null, sentence: true },
    { key: 'note', label: t('strategy.markets.form.note'), value: props.version.note },
]);
</script>

<template>
  <div class="stops">
    <MarketHolds v-if="version.stops.length > 0" stops bare :said="version.stops" />
    <p v-else>{{ t('strategy.markets.entry.noStops') }}</p>
    <FactList :facts="facts" />
  </div>
</template>

<style scoped>
.stops { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.stops p { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
</style>
