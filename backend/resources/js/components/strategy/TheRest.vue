<script setup>
/* Beneath a list that is longer than what was read of it: how many there are, and the way to the others. */
import RefusalNote from '../legal/RefusalNote.vue';
import UiButton from '../UiButton.vue';
import { formatNumber } from '../../lib/format.js';
import { isolateFigures } from '../figureText.js';
import { useAct } from '../../composables/useAct.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    shown: { type: Number, required: true },
    total: { type: Number, required: true },
    /** Reads the next ones: `() => Promise`. */
    next: { type: Function, required: true },
});
const { t, locale } = useI18n();
const { busy, refusals, run } = useAct();
const count = (value) => formatNumber(value, { locale: locale.value });
</script>

<template>
  <div v-if="total > shown" class="rest">
    <p role="status">{{ isolateFigures(t('strategy.parts.rest.says', { shown: count(props.shown), total: count(props.total) })) }}</p>
    <UiButton size="sm" :loading="busy" @click="run(next)">{{ t('strategy.parts.rest.next') }}</UiButton>
    <RefusalNote :reasons="refusals" />
  </div>
</template>

<style scoped>
.rest { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); padding: var(--space-3) var(--space-4); }
.rest p { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
</style>
