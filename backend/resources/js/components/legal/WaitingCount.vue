<script setup>
/* How many requests wait for this reader, beside the name of where they are decided. Nothing where none does. */
import { useI18n } from '../../i18n/index.js';
import { useLegalWaitingStore } from '../../stores/legalWaiting.js';

const waiting = useLegalWaitingStore();
const { tn } = useI18n();
</script>

<template>
  <span v-if="waiting.shown" class="waiting" :title="tn('nav.legalWaiting', waiting.yours)">
    <bdi aria-hidden="true">{{ waiting.shown }}</bdi>
    <span class="sr-only">{{ tn('nav.legalWaiting', waiting.yours) }}</span>
  </span>
</template>

<style scoped>
.waiting {
    flex: none;
    display: inline-block;
    min-width: 22px;
    margin-inline-start: auto;
    padding: 0 6px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 700;
    line-height: 20px;
    text-align: center;
    font-variant-numeric: tabular-nums;
    color: var(--brand-ink);
    background: var(--brand-50);
    border: 1px solid var(--border);
}
</style>
