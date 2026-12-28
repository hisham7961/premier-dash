<script setup>
/*
 * The one thing to do here, where it is done on another page: it looks like a button and is a link, so it opens beside
 * the page as well, and a reader who cannot open that page is not offered it. What is only a way to read on stays a
 * plain link.
 */
import OpenableLink from '../../legal/OpenableLink.vue';

defineProps({
    to: { type: [String, Object], required: true },
    variant: { type: String, default: 'secondary' }, // primary | secondary
    size: { type: String, default: 'md' }, // sm | md
});
</script>

<template>
  <OpenableLink :to="to" class="way" :class="[`way--${variant}`, `way--${size}`]"><slot /></OpenableLink>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; justify-content: center; min-height: 40px; padding: 0 var(--space-4); font-size: var(--type-1); font-weight: 500; line-height: var(--leading-head); color: var(--text); text-decoration: none; background: var(--control); border-radius: var(--corner-pill); }
.way:hover { background: var(--control-lit); }
.way--sm { min-height: 32px; padding: 0 var(--space-3); }
.way--primary { color: var(--on-signal); background: var(--signal); }
.way--primary:hover { background: color-mix(in srgb, var(--signal) 86%, var(--bone)); }
</style>
