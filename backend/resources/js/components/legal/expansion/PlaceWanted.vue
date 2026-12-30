<script setup>
/* The place nobody has reviewed that most studies ask about: until somebody does, none of them can say anything about it. */
import { computed } from 'vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { calledBy } from '../../../lib/bilingual.js';
import { formatList } from '../../../lib/format.js';
import { inLanguage, nameIn } from '../../../lib/legalRisk.js';
import { onSignal } from '../../../lib/signal.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** From `placesWanted()`: `{ place, studies }`, the most asked for first. */
    wanted: { type: Array, required: true },
    mayReview: Boolean,
    grips: { type: Object, default: () => ({}) },
});
const { t, tn, locale } = useI18n();
const words = (row, key) => inLanguage(locale.value, row[key], row[`${key}_ar`]);
const first = computed(() => props.wanted[0]);
const name = computed(() => words(first.value.place, 'name'));
const others = computed(() => props.wanted.slice(1).map(({ place }) => nameIn(words(place, 'name'))));
</script>

<template>
  <Tile v-bind="onSignal(mayReview)" :title="t('legal.expansion.wants')" :grips="grips" :wide="12">
    <div class="wanted">
      <p class="wanted__place"><bdi>{{ name }}</bdi></p>
      <p>{{ tn('legal.expansion.wantsBy', first.studies.length) }}</p>
      <ul><li v-for="study in first.studies" :key="study.id">{{ nameIn(words(study, 'title')) }}</li></ul>
      <p v-if="others.length > 0">{{ t('legal.expansion.wantsToo', { places: formatList(others, locale) }) }}</p>
      <UiButton v-if="mayReview" variant="primary" class="wanted__act" :to="{ name: 'legal.jurisdiction', params: { place: first.place.id } }" :aria-label="calledBy(t('legal.expansion.openPlace'), name)">{{ t('legal.expansion.openPlace') }}</UiButton>
    </div>
  </Tile>
</template>

<style scoped>
.wanted { display: flex; flex: 1; flex-direction: column; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); }
.wanted p { margin: 0; }
.wanted .wanted__place { margin-block-end: var(--space-2); font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.wanted ul { margin: 0; padding: 0; list-style: none; font-weight: var(--weight-name); }
.wanted__act { align-self: end; margin-block-start: auto; }
</style>
