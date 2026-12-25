<script setup>
/* What stands in one place of an answer: in words where the server has them, and as it was written where it is an amount. */
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    is: { type: String, default: null },
    said: { type: Object, default: null },
    /** What is told where nothing came. */
    none: { type: String, default: '' },
});

const { locale } = useI18n();
</script>

<template>
  <span v-if="said">{{ said[locale] }}</span>
  <bdi v-else-if="is" class="is">{{ isolateFigures(is) }}</bdi>
  <span v-else class="none">{{ none }}</span>
</template>

<style scoped>
.is { font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
.none { color: var(--text-muted); }
</style>
