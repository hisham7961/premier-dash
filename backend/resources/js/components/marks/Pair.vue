<script setup>
/* A figure and what it was before, as two bars on one scale: the one of now in its hue, the one before it at rest. */
import { computed } from 'vue';
import { fillOf } from '../charts/looks.js';

const props = defineProps({ now: { type: [String, Number], default: null }, before: { type: [String, Number], default: null }, hue: { type: String, default: 'violet' }, open: { type: Boolean, default: false } });
const most = computed(() => Math.max(Math.abs(Number(props.now ?? 0)), Math.abs(Number(props.before ?? 0))) || 1);
/** The least that is seen is for what there is of it: nought has no bar. */
const wide = (v) => (Number(v ?? 0) === 0 ? '0%' : `${Math.max(1.5, (Math.abs(Number(v)) / most.value) * 100)}%`);
</script>

<template>
  <span class="pair" :class="`hue-${hue}`" aria-hidden="true">
    <svg v-if="now !== null" height="10" :width="wide(now)"><rect width="100%" height="10" rx="5" :fill="open ? fillOf('hatch', hue) : 'var(--hue)'" /></svg>
    <i v-if="before !== null" :style="{ inlineSize: wide(before) }" />
  </span>
</template>

<style scoped>
.pair { display: grid; gap: var(--space-1); justify-items: start; inline-size: 100%; }
svg { display: block; }
i { display: block; block-size: 5px; border-radius: 3px; background: var(--rest-lit); }
</style>
