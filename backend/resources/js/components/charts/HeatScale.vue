<script setup>
/* What the squares of a heat drawing mean, from less to more, and the look of a day that nobody has a figure for. */
import { useI18n } from '../../i18n/index.js';
import { STEPS } from './heat.js';

defineProps({ hasUnder: { type: Boolean, default: false }, hasUnknown: { type: Boolean, default: false } });
const { t } = useI18n();
</script>

<template>
  <span class="grades" aria-hidden="true">
    <template v-if="hasUnknown"><i class="heat is-unknown" /><span class="grades__none">{{ t('metric.unavailable') }}</span></template>
    <span>{{ t('heatmap.less') }}</span>
    <template v-if="hasUnder"><i v-for="step in STEPS" :key="`u${step}`" class="heat is-under" :data-step="STEPS + 1 - step" /></template>
    <i class="heat is-none" />
    <i v-for="step in STEPS" :key="step" class="heat is-over" :data-step="step" />
    <span>{{ t('heatmap.more') }}</span>
  </span>
</template>

<style>
/* Five grounds of the colour of the text over the tile, so that they are as clear in both themes and on paper. */
.heat {
    --hue: var(--text);
    background: color-mix(in oklab, var(--hue) var(--much, 0%), var(--behind));
}
.heat.is-under {
    --hue: var(--out);
}
.heat[data-step='1'] { --much: 12%; }
.heat[data-step='2'] { --much: 25%; }
.heat[data-step='3'] { --much: 38%; }
.heat[data-step='4'] { --much: 68%; }
.heat[data-step='5'] { --much: 94%; }
.heat.is-none { background: none; box-shadow: inset 0 0 0 1px var(--line); }
.heat.is-unknown { background: var(--hatching); opacity: 0.7; }
.grades { display: inline-flex; align-items: center; gap: 4px; margin-inline-start: auto; color: var(--text-3); font-size: var(--type-0); }
.grades i { inline-size: 12px; block-size: 12px; border-radius: 3px; }
.grades__none { margin-inline-end: var(--space-3); }
</style>
