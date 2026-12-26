<script setup>
/* Beside a form that an advice opened: what speaks for it. The words of the person who decides stay their own. */
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** A sentence each, in the language of the reader. */
    reasons: { type: Array, required: true },
});
const { t } = useI18n();
</script>

<template>
  <aside class="advised" :aria-label="t('workforce.quality.advice.speaks')">
    <p class="advised__head">{{ t('workforce.quality.advice.speaks') }}</p>
    <ul><li v-for="line in reasons" :key="line">{{ isolateFigures(line) }}</li></ul>
    <p class="advised__note">{{ t('workforce.quality.advice.stillYours') }}</p>
  </aside>
</template>

<style scoped>
.advised { display: grid; gap: 6px; padding: 12px 16px; border: 1px solid var(--border); border-radius: var(--radius-md); background: var(--surface); font-size: 14px; line-height: 1.7; }
.advised p, .advised ul { margin: 0; }
.advised ul { padding-inline-start: 18px; color: var(--text); overflow-wrap: anywhere; }
.advised__head { font-weight: 600; color: var(--text); }
.advised__note { font-size: 13px; color: var(--text-muted); }
</style>
