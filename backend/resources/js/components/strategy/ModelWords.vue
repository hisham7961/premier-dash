<script setup>
/* Something of the center put into words by a model: said to be by it, in the direction of its language, and kept nowhere. */
import { computed } from 'vue';
import { isolateFigures } from '../figureText.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** `{ text, language }` as the server gave it. */
    words: { type: Object, required: true },
    /** Who wrote it, from what and when, in the words of the page. */
    by: { type: String, required: true },
});

const lines = computed(() => props.words.text.split('\n').filter(Boolean));
const { locale } = useI18n();
</script>

<template>
  <blockquote class="words" :lang="words.language" :dir="words.language === 'ar' ? 'rtl' : 'ltr'">
    <p v-for="(line, index) in lines" :key="index">{{ isolateFigures(line) }}</p>
    <footer :dir="locale === 'ar' ? 'rtl' : 'ltr'">{{ isolateFigures(by) }}</footer>
  </blockquote>
</template>

<style scoped>
.words { margin: 0 0 var(--space-3); padding: var(--space-4) var(--space-4); background: var(--surface-sunken); border-radius: var(--radius-lg); }
.words p { margin: 0 0 var(--space-2); max-width: 75ch; font-size: var(--type-2); line-height: var(--leading-read); color: var(--text); }
.words footer { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
