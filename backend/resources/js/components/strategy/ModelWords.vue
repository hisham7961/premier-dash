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
.words { margin: 0 0 14px; padding: 14px 18px; background: var(--surface-sunken); border-radius: var(--radius-lg); }
.words p { margin: 0 0 8px; max-width: 75ch; font-size: 14.5px; line-height: 1.8; color: var(--text); }
.words footer { font-size: 13px; line-height: 1.7; color: var(--text-muted); }
</style>
