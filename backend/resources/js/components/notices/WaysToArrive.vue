<script setup>
/* Each way an alert could reach a person, and why one that is not connected cannot be relied on. */
import PageSection from '../PageSection.vue';
import StatusChip from '../StatusChip.vue';
import { isolateFigures } from '../figureText.js';
import { inLanguage } from '../../lib/notices.js';
import { useI18n } from '../../i18n/index.js';

defineProps({
    ways: { type: Array, required: true },
    /** `{ start, end }`, or null where nothing is held back. */
    quietHours: { type: Object, default: null },
});

const { t, locale } = useI18n();
</script>

<template>
  <PageSection :title="t('notifications.ways')">
    <ul class="ways">
      <li v-for="way in ways" :key="way.key">
        <StatusChip :tone="way.available ? 'positive' : 'neutral'" :label="inLanguage(way, 'name', locale)" />
        <p>{{ way.available ? t('notifications.reaches') : inLanguage(way, 'reason', locale) }}</p>
      </li>
    </ul>
    <p v-if="quietHours" class="quiet">{{ isolateFigures(t('notifications.quiet', { from: quietHours.start, to: quietHours.end })) }}</p>
  </PageSection>
</template>

<style scoped>
.ways { margin: 0; padding: 0; list-style: none; background: var(--surface); border-radius: var(--radius-lg); }
.ways li { display: grid; grid-template-columns: 10rem minmax(0, 1fr); gap: var(--space-1) var(--space-4); align-items: baseline; padding: var(--space-3) var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); }
.ways li + li { border-block-start: 1px solid var(--border); }
.ways li > :first-child { justify-self: start; }
.ways p { margin: 0; color: var(--text-muted); }
.quiet { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
@media (max-width: 720px) { .ways li { grid-template-columns: minmax(0, 1fr); padding: var(--space-3) var(--space-4); } }
</style>
