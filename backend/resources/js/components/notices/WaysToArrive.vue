<script setup>
/* Each way an alert could reach a person, and why one that is not connected cannot be relied on. */
import Tile from '../layout/Tile.vue';
import UiIcon from '../UiIcon.vue';
import { inLanguage } from '../../lib/notices.js';
import { useI18n } from '../../i18n/index.js';

defineProps({
    ways: { type: Array, required: true },
    /** `{ start, end }`, or null where nothing is held back. */
    quietHours: { type: Object, default: null },
    grips: { type: Object, default: () => ({}) },
});

const { t, locale } = useI18n();
</script>

<template>
  <Tile rank="lead" :title="t('notifications.ways')" :wide="12" :grips="grips">
    <ul class="ways">
      <li v-for="way in ways" :key="way.key" class="way" :class="{ 'way--shut': !way.available }">
        <p class="way__name"><UiIcon :name="way.available ? 'done' : 'close'" :size="18" />{{ inLanguage(way, 'name', locale) }}</p>
        <p class="way__said">{{ way.available ? t('notifications.reaches') : inLanguage(way, 'reason', locale) }}</p>
      </li>
    </ul>
    <p v-if="quietHours" class="hours"><UiIcon name="unseen" :size="16" />{{ t('notifications.quiet', { from: quietHours.start, to: quietHours.end }) }}</p>
  </Tile>
</template>

<style scoped>
/* The first row begins under the piece that reaches over. */
.is-gripping .ways { margin-block-start: var(--space-5); }
.ways { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 13rem), 1fr)); gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.way { display: grid; align-content: start; gap: var(--space-1); min-width: 0; padding: var(--space-4); border-radius: var(--corner-inner); background: color-mix(in srgb, var(--teal-hue) 14%, transparent); }
.way--shut { background: var(--hatched); box-shadow: inset 0 0 0 1px var(--line); }
.way p { margin: 0; line-height: var(--leading-body); }
.way__name { display: flex; align-items: center; gap: var(--space-2); font-size: var(--type-3); font-weight: var(--weight-name); }
.way__name svg { flex: none; color: var(--good); }
.way--shut .way__name { color: var(--text-2); }
.way--shut .way__name svg { color: var(--text-3); }
.way__said { color: var(--text-2); font-size: var(--type-1); }
.hours { display: flex; align-items: baseline; gap: var(--space-2); margin: auto 0 0; padding-block-start: var(--space-4); color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.hours svg { flex: none; translate: 0 2px; }
</style>
