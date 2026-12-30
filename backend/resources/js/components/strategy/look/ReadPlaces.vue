<script setup>
/*
 * The sites one search read, by what came of the visit: those that say the same stand together under one sentence, and what was not done has the
 * hatched mark it has in the drawing of the way.
 *
 *     <ReadPlaces :places="[{ key, says, more, code, pages: [{ key, name }] }]" />
 */
import { isolateFigures } from '../../figureText.js';

defineProps({ places: { type: Array, required: true } });
</script>

<template>
  <ul class="read"><li v-for="some in places" :key="some.key"><h3><i :class="`is-${some.code}`" aria-hidden="true" />{{ isolateFigures(some.says) }}</h3><p v-if="some.more">{{ isolateFigures(some.more) }}</p><bdi v-for="page in some.pages" :key="page.key">{{ page.name }}</bdi></li></ul>
</template>

<style scoped>
.read { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.read li { display: grid; justify-items: start; gap: var(--space-1); font-size: var(--type-2); line-height: var(--leading-read); }
.read h3 { display: flex; align-items: center; gap: var(--space-2); margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.read p { margin: 0; font-size: var(--type-1); color: var(--text-3); }
.read bdi { overflow-wrap: anywhere; }
.read i { inline-size: 14px; block-size: 14px; border-radius: var(--corner-mark); background: repeating-linear-gradient(135deg, var(--amber-hue) 0 3px, transparent 3px 6px); box-shadow: inset 0 0 0 1.5px var(--amber-hue); }
.read .is-done { background: linear-gradient(var(--sky-lit), var(--sky-deep)); box-shadow: none; }
</style>
