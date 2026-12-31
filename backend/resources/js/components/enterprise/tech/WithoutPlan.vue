<script setup>
/* The projects nothing is said of, because nobody wrote what they are measured against. Each name is a press from its first plan. */
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, calledBy } from '../../../lib/bilingual.js';
import { useTechnologyWords } from '../../../lib/enterprise/technology.js';

defineProps({
    /** `[{ value, label }]` */
    projects: { type: Array, required: true },
    mayPropose: { type: Boolean, default: false },
    grips: { type: Object, default: () => ({}) },
});
defineEmits(['write']);
const { word } = useTechnologyWords();
</script>

<template>
  <Tile :title="word('withoutPlan')" :wide="12" :grips="grips">
    <p class="means">{{ word('withoutPlanMeans') }}</p>
    <ul>
      <li v-for="one in projects" :key="one.value">
        <UiButton v-if="mayPropose" size="sm" variant="secondary" :aria-label="calledBy(asWritten(one.label), `${word('write')}: ${asWritten(one.label)}`)" @click="$emit('write', one)">{{ one.label }}</UiButton>
        <bdi v-else>{{ one.label }}</bdi>
      </li>
    </ul>
  </Tile>
</template>

<style scoped>
.means { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
ul { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: var(--space-4) 0 0; padding: 0; list-style: none; font-size: var(--type-2); font-weight: var(--weight-name); }
</style>
