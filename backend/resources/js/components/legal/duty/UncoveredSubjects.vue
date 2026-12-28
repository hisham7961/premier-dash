<script setup>
/*
 * Where no approved rule says anything: one line a place, its subjects in a sentence, and the dates
 * only where part of the year is covered.
 */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { inLocale } from '../../../lib/bilingual.js';
import { formatDateRange, formatList } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `[{ id, name, name_ar, is_switched_off, topics: [{ topic, why, periods }] }]` */
    places: { type: Array, required: true },
});

const { t, locale } = useI18n();

const lines = computed(() => props.places.map((place) => ({
    id: place.id,
    name: inLocale(place, 'name', locale.value),
    isOff: place.is_switched_off,
    subjects: formatList(place.topics.map((gap) => (gap.why === 'part_of_the_year'
        ? t('legal.duty.partOfYear', { topic: t(`legal.topic.${gap.topic}`), periods: formatList(gap.periods.map(({ from, to }) => formatDateRange(from, to, locale.value)), locale.value) })
        : t(`legal.topic.${gap.topic}`))), locale.value),
})));
</script>

<template>
  <dl class="places">
    <div v-for="place in lines" :key="place.id" class="place">
      <dt>{{ place.name }}</dt>
      <dd><template v-if="place.isOff">{{ t('legal.place.off.brings') }}{{ ' ' }}</template>{{ isolateFigures(place.subjects) }}</dd>
    </div>
  </dl>
</template>

<style scoped>
.places {
    margin: 0;
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.place { display: grid; gap: var(--space-1) var(--space-4); padding: var(--space-3) var(--space-4); font-size: var(--type-1); line-height: var(--leading-read); }
.place + .place { border-block-start: 1px solid var(--border); }
.place dt { font-weight: 500; color: var(--text); }
.place dd { margin: 0; color: var(--text-muted); }
@media (min-width: 720px) { .place { grid-template-columns: 11rem minmax(0, 1fr); } }
</style>
