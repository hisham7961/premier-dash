<script setup>
/* What speaks for a thought and what against it, face to face. A side nobody said anything for says so, for the other one weighs more then. */
import { isolateFigures } from '../../figureText.js';
import { useProcessWords } from '../../../lib/enterprise/processes.js';

/** `[{ side: 'for' | 'against', said: [sentence] }]`, or nothing. */
defineProps({ sides: { type: Array, required: true } });
const { word } = useProcessWords();
</script>

<template>
  <div v-if="sides.length > 0" class="sides">
    <ul v-for="{ side, said } in sides" :key="side" :class="`is-${side}`">
      <li v-for="one in said" :key="one">{{ isolateFigures(one) }}</li>
      <li v-if="said.length === 0" class="sides__none">{{ word(`evidence.no.${side}`) }}</li>
    </ul>
  </div>
</template>

<style scoped>
.sides { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr)); gap: var(--space-3); margin-block-start: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
.sides ul { display: grid; align-content: start; gap: var(--space-1); margin: 0; padding-block: 0; padding-inline: var(--space-3) 0; list-style: none; border-inline-start: 4px solid var(--teal); }
.sides .is-against { border-color: var(--coral); }
.sides__none { color: var(--text-3); }
</style>
