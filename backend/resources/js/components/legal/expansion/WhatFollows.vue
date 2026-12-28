<script setup>
/*
 * What to find out or do next about each place compared, and about several of them at once.
 *
 * A place with nothing under it has not been approved of, and is said not to have been.
 */
import { computed } from 'vue';
import NextSteps from './NextSteps.vue';
import UiButton from '../../UiButton.vue';
import { inLanguage } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `about_the_places` of a study's advice. */
    about: { type: Object, required: true },
    company: { type: Number, default: null },
    /** The places this reader may write down an answer for, by id. */
    writable: { type: Array, default: () => [] },
});
const emit = defineEmits(['record']);

const { t, locale } = useI18n();
const named = (place) => inLanguage(locale.value, place.name, place.name_ar);
const parts = computed(() => [
    ...props.about.places.map((place) => ({ key: place.id, name: named(place), remarks: place.remarks, writable: props.writable.includes(place.id) })),
    ...(props.about.together.length > 0 ? [{ key: 'together', name: t('legal.expansion.next.together'), remarks: props.about.together }] : []),
]);
</script>

<template>
  <div class="follows">
    <section v-for="part in parts" :key="part.key">
      <header class="follows__head">
        <h3><bdi>{{ part.name }}</bdi></h3>
        <UiButton v-if="part.writable" size="sm" variant="ghost" :aria-label="t('legal.expansion.next.recordFor', { place: part.name })" @click="emit('record', part.key)">{{ t('legal.expansion.record') }}</UiButton>
      </header>
      <NextSteps v-if="part.remarks.length > 0" :remarks="part.remarks" :company="company" />
      <p v-else class="follows__none">{{ t('legal.expansion.next.nothing') }}</p>
    </section>
  </div>
</template>

<style scoped>
.follows { display: grid; gap: var(--space-4); }
.follows__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-1) var(--space-4); min-height: 32px; margin-block-end: var(--space-1); }
.follows h3 { margin: 0; font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.follows__none { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-muted); }
</style>
