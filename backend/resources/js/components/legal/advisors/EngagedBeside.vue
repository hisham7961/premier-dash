<script setup>
/* One piece beside how long an engagement stands: `cannot` why nothing of theirs can be signed yet, `owed` what we asked and still wait for. */
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    piece: { type: String, required: true }, // cannot | owed
    /** Sentences of the server, or `{ key, name, when }` with the key of the row each leads to. */
    rows: { type: Array, required: true },
    adviser: { type: Number, required: true },
    grips: { type: Object, default: () => ({}) },
});
const { t } = useI18n();
</script>

<template>
  <Tile v-if="piece === 'cannot'" hue="amber" :title="t('legal.adviser.vouch.signature')" :grips="grips" :wide="12">
    <div class="lines"><p class="lines__says">{{ t('legal.adviser.vouch.cannotSign') }}</p><p v-for="line in rows" :key="line">{{ line }}</p></div>
    <template #foot><OpenableName :to="{ name: 'legal.advisor', params: { advisor: adviser } }" class="lines__to">{{ t('legal.adviser.vouch.open') }}</OpenableName></template>
  </Tile>
  <Tile v-else hue="sky" :title="t('legal.adviser.theyOwe')" :grips="grips" :wide="12">
    <ul class="lines">
      <li v-for="one in rows" :key="one.key"><a :href="`#${one.key}`">{{ one.name }}</a><span v-if="one.when">{{ isolateFigures(one.when) }}</span></li>
    </ul>
  </Tile>
</template>

<style scoped>
.lines { display: grid; align-content: start; gap: var(--space-3); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.lines p { margin: 0; max-inline-size: 46rem; }
.lines .lines__says { font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.lines li { display: grid; }
.lines a { font-size: var(--type-2); font-weight: var(--weight-name); color: inherit; text-decoration: none; }
.lines a:hover { text-decoration: underline; text-underline-offset: 3px; }
.lines__to { font-weight: var(--weight-name); color: inherit; text-underline-offset: 3px; }
</style>
