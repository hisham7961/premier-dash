<script setup>
/*
 * A story: one paper read from top to foot. Its parts hang on a thread down the side, each with its name, what is to be known of it and
 * its count at the start, staying in sight while the part is read, and what it tells beside it. In a small window the name stands over
 * the part.
 *
 *     <Story>
 *         <StoryPart id="passed" title="…" note="…" :count="32" hue="coral">…</StoryPart>
 *         <StoryPart title="…" note="…" hue="graphite" open>…</StoryPart>       `open`: there is no answer to it yet
 *     </Story>
 *
 * Inside a piece that has a ground already it takes `within` and lays none of its own.
 */
import Piece from './Piece.vue';

defineProps({ label: { type: String, default: null }, within: { type: Boolean, default: false } });
</script>

<template>
  <Piece as="section" class="story" :class="{ 'story--within': within }" :hue="within ? 'bare' : null" :aria-label="label"><slot /></Piece>
</template>

<style scoped>
.story { container: story / inline-size; padding: var(--space-6) var(--space-6) var(--space-5); }
@media (max-width: 720px) { .story { padding: var(--space-5) var(--space-4); } }
.story.story--within { padding: var(--space-4) 0 0; }
</style>
