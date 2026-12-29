<script setup>
/* Skills by name: those that were passed for are full, those still to be shown an empty frame. */
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `[{ key, name: { en, ar } }]` */
    skills: { type: Array, required: true },
    open: { type: Boolean, default: false },
});
const { locale } = useI18n();
</script>

<template>
  <ul class="names" :class="{ 'names--open': open }"><li v-for="one in skills" :key="one.key">{{ one.name[locale] }}</li></ul>
</template>

<style scoped>
.names { display: flex; flex-wrap: wrap; gap: var(--space-1); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-head); }
.names li { padding: var(--space-2) var(--space-3); border-radius: var(--corner-pill); background: color-mix(in srgb, var(--teal) 24%, transparent); }
.names--open li { background: none; box-shadow: inset 0 0 0 1.5px color-mix(in srgb, currentColor 46%, transparent); }
:global(.block .names li) { background: color-mix(in srgb, var(--on) 12%, transparent); }
:global(.block .names--open li) { background: none; }
</style>
