<script setup>
/* What in this office waits for the reader, each kind with its number and the way to it. One piece of work can wait in two ways, so they are never added up. */
import FigureText from '../../ui/FigureText.vue';
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `[{ key, to, n }]`, those that are nought left out. */
    waits: { type: Array, required: true },
    grips: { type: Object, default: () => ({}) },
});
const { t } = useI18n();
</script>

<template>
  <Tile :rank="waits.length > 0 ? 'signal' : null" :title="t('workforce.talk.assistant.waits.title')" :grips="grips">
    <p v-if="waits.length === 0" class="waits__none">{{ t('workforce.talk.assistant.waits.none') }}</p>
    <ul v-else class="waits" :class="{ 'waits--few': waits.length < 3, 'waits--many': waits.length > 4 }">
      <li v-for="one in waits" :key="one.key">
        <OpenableName :to="one.to">{{ t(`workforce.talk.assistant.waits.${one.key}`) }}</OpenableName>{{ ' ' }}
        <span class="waits__n"><FigureText :metric="{ state: 'ok', value: String(one.n) }" kind="count" /></span>
      </li>
    </ul>
  </Tile>
</template>

<style scoped>
.waits { display: grid; flex: 1 1 auto; grid-auto-rows: minmax(min-content, 1fr); margin: 0; padding: 0; list-style: none; }
.waits li { display: grid; grid-template-columns: 3.5rem minmax(0, 1fr); align-items: center; gap: var(--space-3); min-height: 52px; font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.waits li + li { border-block-start: 1px solid color-mix(in srgb, currentColor 22%, transparent); }
.waits--many li { min-height: 44px; }
.waits__n { order: -1; font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.waits--few .waits__n { font-size: var(--type-7); }
.waits--few li { min-height: 76px; grid-template-columns: auto minmax(0, 1fr); gap: var(--space-4); }
.waits__none { margin: 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); }
</style>
