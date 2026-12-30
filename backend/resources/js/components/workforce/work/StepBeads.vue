<script setup>
/* The last attempt at a piece of work as a string of beads, one a step in the order they are taken: whole where it is done, a ring where it still comes, amber where it did not hold. Its names stand under them where there is room; the steps in words follow on the page. */
import { computed } from 'vue';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ steps: { type: Array, required: true } });
const { t, locale } = useI18n();
const look = (state) => (state === 'done' ? 'done' : state === 'waiting' ? 'comes' : state === 'running' ? 'now' : 'apart');
const beads = computed(() => props.steps.map((step) => ({ key: step.position, look: look(step.state), name: inLocale(step, 'title', locale.value) ?? t(`workforce.work.step.kinds.${step.kind}`) })));
</script>

<template>
  <div class="string" aria-hidden="true"><div v-for="bead in beads" :key="bead.key" class="bead" :class="`bead--${bead.look}`"><i /><span>{{ isolateFigures(bead.name) }}</span></div></div>
</template>

<style scoped>
.string { container: string / inline-size; display: grid; grid-auto-flow: column; grid-auto-columns: minmax(0, 1fr); }
.bead { position: relative; display: grid; justify-items: center; align-content: start; gap: var(--space-2); padding-inline: var(--space-1); font-size: var(--type-0); line-height: var(--leading-head); text-align: center; color: var(--text-2); }
.bead i { position: relative; z-index: 1; inline-size: 20px; block-size: 20px; border: 3px solid var(--sky-hue); border-radius: var(--corner-pill); background: var(--ink); }
.bead--done i { background: var(--sky-hue); }
.bead--now i { background: linear-gradient(90deg, var(--sky-hue) 50%, var(--ink) 50%); }
.bead--comes i { border-color: var(--text-3); }
.bead--apart i { border-color: var(--amber-hue); background: var(--amber-hue); }
.bead:not(:last-child)::after { content: ''; position: absolute; inset-block-start: 9px; inset-inline-start: 50%; inline-size: 100%; block-size: 2px; background: var(--line); }
.bead--done:not(:last-child)::after { background: var(--sky-hue); }
@container string (max-width: 480px) { .bead span { display: none; } }
</style>
