<script setup>
/* The words of the contract a term rests on, exactly as they were read, with where they stand. */
import OpenableName from '../../OpenableName.vue';
import { computed } from 'vue';
import { inLine } from '../../../lib/enterprise/agreed.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ passage: { type: Object, required: true }, paper: { type: Object, default: null } });
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.terms.${key}`, values);
const place = computed(() => inLine([props.passage.section, props.passage.page ? word('page', { n: props.passage.page }) : null, props.passage.line ? word('line', { n: props.passage.line }) : null], locale.value));
</script>

<template>
  <figure class="passage">
    <blockquote v-if="passage.words" dir="auto">{{ passage.words }}</blockquote>
    <p v-else class="passage__gone">{{ word('passageGone') }}</p>
    <figcaption>
      <OpenableName v-if="paper" :to="paper.link">{{ paper.title }}</OpenableName>
      <span v-if="place"><bdi>{{ place }}</bdi></span>
    </figcaption>
  </figure>
</template>

<style scoped>
.passage { margin: 0; }
blockquote { margin: 0; padding-inline-start: var(--space-4); border-inline-start: 3px solid var(--border-strong); font-size: var(--type-2); line-height: var(--leading-read); white-space: pre-line; overflow-wrap: anywhere; }
figcaption { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-3); margin-block-start: var(--space-2); font-size: var(--type-1); color: var(--text-muted); }
.passage__gone { margin: 0; color: var(--text-muted); }
</style>
