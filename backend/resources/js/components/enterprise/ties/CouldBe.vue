<script setup>
/* The records a case could be about on its other side, each with the act that ties it. None of them is said to be the one. */
import SideLine from './SideLine.vue';
import UiButton from '../../UiButton.vue';
import { calledBy } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ choices: { type: Array, required: true } });
defineEmits(['tie']);
const { t } = useI18n();
const word = (key) => t(`enterprise.ties.${key}`);
</script>

<template>
  <p class="quiet">{{ word('couldBeNote') }}</p>
  <ul class="choices"><li v-for="choice in choices" :key="choice.key"><SideLine :side="choice" /><UiButton size="sm" variant="secondary" :aria-label="calledBy(word('tie.act'), choice.name)" @click="$emit('tie', choice)">{{ word('tie.act') }}</UiButton></li></ul>
</template>

<style scoped>
.quiet { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.choices { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 380px), 1fr)); gap: var(--space-4) var(--space-7); margin: var(--space-4) 0 0; padding: 0; list-style: none; }
.choices li { display: grid; align-content: start; justify-items: start; gap: var(--space-2); }
.choices li > :first-child { inline-size: 100%; }
</style>
