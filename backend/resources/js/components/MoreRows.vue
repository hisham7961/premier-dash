<script setup>
/* The way to the rest of a list whose first rows are in view, with how many there are in all. */
import UiButton from './UiButton.vue';
import { formatNumber } from '../lib/format.js';
import { useI18n } from '../i18n/index.js';

defineProps({
    all: { type: Boolean, required: true },
    count: { type: Number, required: true },
    /** Under a region that has a frame of its own, the button keeps off its edges. */
    inset: { type: Boolean, default: false },
});
defineEmits(['toggle']);

const { t, locale } = useI18n();
</script>

<template>
  <div class="more-rows" :class="{ 'more-rows--inset': inset }">
    <UiButton size="sm" variant="ghost" :aria-expanded="all" @click="$emit('toggle')">
      {{ all ? t('legal.compliance.showFewer') : t('legal.compliance.showAll', { n: formatNumber(count, { locale }) }) }}
    </UiButton>
  </div>
</template>

<style scoped>
.more-rows { margin-block-start: var(--space-2); }
/* A wide table scrolls sideways in its frame, and the button stays where it can be pressed. */
.more-rows--inset { position: sticky; inset-inline-start: 0; width: fit-content; margin: 0; padding: var(--space-2) var(--space-2); }
</style>
