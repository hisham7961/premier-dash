<script setup>
/* Why somebody cannot take what is on show in a file, in the server's words. Nothing where they can. */
import { isolateFigures } from './figureText.js';
import { saidIn } from '../lib/bilingual.js';
import { useI18n } from '../i18n/index.js';

defineProps({
    /** `{ en, ar }` as the server sends it, or null. */
    needs: { type: Object, default: null },
});

const { t, locale } = useI18n();
</script>

<template>
  <p v-if="needs" class="needs">{{ isolateFigures(t('app.noFile', { why: saidIn(needs, locale) })) }}</p>
</template>

<style scoped>
.needs { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
