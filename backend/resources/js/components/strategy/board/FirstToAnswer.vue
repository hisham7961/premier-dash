<script setup>
/* The one matter to look at first, with its day and the way to it. On lime for whoever can act on it, on amber for whoever only sees that somebody has to. */
import OpenableLink from '../../legal/OpenableLink.vue';
import Tile from '../../layout/Tile.vue';
import { isolateFigures } from '../../figureText.js';

defineProps({
    title: { type: String, required: true },
    name: { type: String, required: true },
    says: { type: String, default: '' },
    more: { type: String, default: '' },
    to: { type: String, required: true },
    way: { type: String, required: true },
    isYours: { type: Boolean, default: false },
    grips: { type: Object, default: () => ({}) },
});
</script>

<template>
  <Tile class="first" :rank="isYours ? 'signal' : null" :hue="isYours ? null : 'amber'" :title="title" :wide="4" :grips="grips">
    <p class="first__name"><bdi>{{ isolateFigures(name) }}</bdi></p>
    <p v-if="says">{{ isolateFigures(says) }}</p>
    <OpenableLink class="first__way" :to="to">{{ way }}</OpenableLink>
    <p v-if="more">{{ isolateFigures(more) }}</p>
  </Tile>
</template>

<style scoped>
p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.first__name { margin-block-end: var(--space-2); font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.first__way { display: inline-flex; align-items: center; min-block-size: 44px; margin-block-start: auto; font-size: var(--type-2); font-weight: var(--weight-lead); color: inherit; text-decoration: underline; text-underline-offset: 0.3em; }
</style>
