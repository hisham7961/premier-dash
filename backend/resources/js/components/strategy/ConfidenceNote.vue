<script setup>
/* How sure a result is, in four steps, with the reasons behind the word. Never a percentage: nobody measured one. */
import { computed } from 'vue';
import { isolateFigures } from '../figureText.js';
import { sentencesOf } from '../../lib/strategy/words.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** `{ level, because: [{ text, text_ar }] }`. */
    confidence: { type: Object, required: true },
});

const { t, locale } = useI18n();
const says = computed(() => t('strategy.parts.confidence.says', { level: t(`strategy.parts.confidence.${props.confidence.level}`) }));
const reasons = computed(() => sentencesOf(props.confidence.because ?? [], locale.value));
</script>

<template>
  <details v-if="reasons.length > 0" class="sure">
    <summary>{{ says }}</summary>
    <p v-for="reason in reasons" :key="reason">{{ isolateFigures(reason) }}</p>
  </details>
  <p v-else class="sure">{{ says }}</p>
</template>

<style scoped>
.sure { margin: 0; font-size: 13px; line-height: 1.7; color: var(--text-muted); }
.sure summary { width: fit-content; padding-block: 3px; font-weight: 600; cursor: pointer; }
.sure summary:hover { color: var(--text); }
.sure p { margin: 0; max-width: 70ch; }
@media (pointer: coarse) { .sure summary { padding-block: 11px; } }
</style>
