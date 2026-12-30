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
.places { display: grid; gap: var(--space-4); margin: 0; }
.place { display: grid; gap: 0 var(--space-5); font-size: var(--type-2); line-height: var(--leading-read); }
.place dt { font-weight: var(--weight-name); color: var(--text); }
.place dd { margin: 0; font-size: var(--type-1); color: var(--text-2); }
</style>
