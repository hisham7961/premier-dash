<script setup>
/* How far a statement can be relied on, in words. The colour only repeats them. */
import StatusChip from '../StatusChip.vue';
import { useI18n } from '../../i18n/index.js';

defineProps({
    /** One of `Standing::ALL`. */
    standing: { type: String, required: true },
});

const TONES = { verified_internal: 'positive', owner_stated: 'brand', observed_public: 'info', estimated: 'warning', conflicting: 'danger' };
const { t } = useI18n();
</script>

<template>
  <StatusChip class="standing" :tone="TONES[standing] ?? 'neutral'" :label="t(`strategy.parts.standing.${standing}`)" />
</template>

<style scoped>
/* A sentence more than a word, in cells as narrow as a column of a comparison. */
.standing.chip { max-width: 100%; border-radius: var(--corner-inner); white-space: normal; }
</style>
