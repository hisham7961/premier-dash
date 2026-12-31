<script setup>
/* What no employee ever does, whatever its level and whoever asks: the names themselves, large, with why under them. */
import Tile from '../../layout/Tile.vue';
import { nameOf } from '../../../lib/workforce/gov.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ never: { type: Array, required: true }, grips: { type: Object, default: () => ({}) } });
const { t, locale } = useI18n();
</script>

<template>
  <Tile hue="graphite" :title="t('workforce.gov.levels.never')" :grips="grips">
    <div class="never">
      <ul><li v-for="one in never" :key="one.key">{{ nameOf(one, locale) }}</li></ul>
      <p>{{ t('workforce.gov.levels.neverNote') }}</p>
    </div>
  </Tile>
</template>

<style scoped>
.never { container: never / inline-size; display: grid; gap: var(--space-4); }
.never p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.never ul { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-2) var(--space-5); margin: 0; padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
@container never (min-width: 900px) { .never ul { grid-template-columns: repeat(6, minmax(0, 1fr)); gap: var(--space-3) var(--space-5); } }
</style>
