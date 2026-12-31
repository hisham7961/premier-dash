<script setup>
/* The words of the contract a term rests on, exactly as they were read, with where they stand. A figure the term took from them is marked in them. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import { inLine } from '../../../lib/enterprise/agreed.js';
import { markedIn } from '../../../lib/enterprise/promises.js';
import { useTermSays } from '../../../lib/enterprise/termSays.js';

const props = defineProps({
    passage: { type: Object, required: true },
    paper: { type: Object, default: null },
    /** The figures of the term as they are kept, to be found in the words. */
    figures: { type: Array, default: () => [] },
});
const { word, locale } = useTermSays();
const place = computed(() => inLine([props.passage.section, props.passage.page ? word('page', { n: props.passage.page }) : null, props.passage.line ? word('line', { n: props.passage.line }) : null], locale.value));
const parts = computed(() => markedIn(props.passage.words ?? '', props.figures));
</script>

<template>
  <figure class="passage">
    <blockquote v-if="passage.words" dir="auto"><template v-for="(part, at) in parts" :key="at"><mark v-if="part.isTaken">{{ part.words }}</mark><template v-else>{{ part.words }}</template></template></blockquote>
    <p v-else class="passage__gone">{{ word('passageGone') }}</p>
    <figcaption>
      <OpenableName v-if="paper" :to="paper.link">{{ paper.title }}</OpenableName>
      <span v-if="place"><bdi>{{ place }}</bdi></span>
    </figcaption>
  </figure>
</template>

<style scoped>
.passage { margin: 0; }
blockquote { margin: 0; font-size: var(--type-3); line-height: var(--leading-read); white-space: pre-line; overflow-wrap: anywhere; }
mark { padding-inline: var(--space-1); font-weight: var(--weight-name); color: inherit; background: color-mix(in srgb, var(--teal-hue) 26%, transparent); border-radius: var(--corner-mark); }
figcaption { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-3); margin-block-start: var(--space-3); font-size: var(--type-1); color: var(--text-2); }
.passage__gone { margin: 0; color: var(--text-2); }
</style>
