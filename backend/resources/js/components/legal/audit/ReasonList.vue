<script setup>
/*
 * What could not be judged, under the reason it shares with the others. A reason is said once, and
 * so is the way to settle one, which the slot puts under them all.
 */
import { formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `{ reason, names: string[] }` */
    groups: { type: Array, required: true },
});

const { locale } = useI18n();
</script>

<template>
  <ul class="reasons">
    <li v-for="group in groups" :key="group.reason" class="reasons__one">
      <p class="reasons__names">{{ isolateFigures(formatList(group.names, locale)) }}</p>
      <p class="reasons__why">{{ isolateFigures(group.reason) }}</p>
    </li>
    <li v-if="$slots.default" class="reasons__one"><slot /></li>
  </ul>
</template>

<style scoped>
.reasons {
    margin: 0;
    padding: 0;
    list-style: none;
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.reasons__one { padding: var(--space-3) var(--space-4); border-block-end: 1px solid var(--border); }
.reasons__one:last-child { border-block-end: 0; }
.reasons p { margin: 0; line-height: var(--leading-body); }
.reasons__names { font-size: var(--type-1); font-weight: 500; color: var(--text); }
.reasons__why { max-width: 76ch; font-size: var(--type-1); color: var(--text-muted); }
</style>
