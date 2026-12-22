<script setup>
/* What could not be judged, under the reason it shares with the others. A reason is said once. */
import { formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `{ reason, code, names: string[], to?, action? }`: `to` is where the reader can do something about it. */
    groups: { type: Array, required: true },
});

const { locale } = useI18n();
</script>

<template>
  <ul class="reasons">
    <li v-for="group in groups" :key="group.reason" class="reasons__one">
      <p class="reasons__names">{{ isolateFigures(formatList(group.names, locale)) }}</p>
      <p class="reasons__why">
        {{ isolateFigures(group.reason) }}
        <router-link v-if="group.to" :to="group.to" class="reasons__act">{{ group.action }}</router-link>
      </p>
    </li>
  </ul>
</template>

<style scoped>
.reasons {
    margin: 0;
    padding: 0;
    list-style: none;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
}
.reasons__one { padding: 12px 16px; border-block-end: 1px solid var(--border); }
.reasons__one:last-child { border-block-end: 0; }
.reasons p { margin: 0; line-height: 1.7; }
.reasons__names { font-size: 14px; font-weight: 600; color: var(--text); }
.reasons__why { max-width: 76ch; font-size: 13.5px; color: var(--text-muted); }
.reasons__act { margin-inline-start: 4px; font-weight: 600; color: var(--brand-ink); }
</style>
