<script setup>
/*
 * What to find out or do next about each place compared, and about several of them at once.
 *
 * A place with nothing under it has not been approved of, and is said not to have been.
 */
import { computed } from 'vue';
import NextSteps from './NextSteps.vue';
import Story from '../../layout/Story.vue';
import StoryPart from '../../layout/StoryPart.vue';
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
  <Story within>
    <StoryPart v-for="part in parts" :key="part.key" :title="part.name" :hue="part.remarks.length > 0 ? 'sky' : 'teal'" :open="part.remarks.length === 0">
      <UiButton v-if="part.writable" size="sm" class="record" :aria-label="t('legal.expansion.next.recordFor', { place: part.name })" @click="emit('record', part.key)">{{ t('legal.expansion.record') }}</UiButton>
      <NextSteps v-if="part.remarks.length > 0" :remarks="part.remarks" :company="company" />
      <p v-else class="none">{{ t('legal.expansion.next.nothing') }}</p>
    </StoryPart>
  </Story>
</template>

<style scoped>
/* Beside the remarks where they keep a line of their own to read, and over them where they need the width. */
.record { margin-block-end: var(--space-2); }
@container story (min-width: 640px) { .record { float: inline-end; margin-inline-start: var(--space-4); margin-block-end: 0; } }
.none { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-muted); }
</style>
