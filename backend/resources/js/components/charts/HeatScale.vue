<script setup>
/* What the squares of a heat drawing mean, from less to more, and the look of a day that nobody has a figure for. */
import { useI18n } from '../../i18n/index.js';
import { STEPS } from './heat.js';

/* A share is not busy or quiet, so its ends are the lowest and the highest. */
defineProps({ isShare: { type: Boolean, default: false }, hasUnder: { type: Boolean, default: false }, hasUnknown: { type: Boolean, default: false } });
const { t } = useI18n();
</script>

<template>
  <span class="grades" aria-hidden="true">
    <span v-if="hasUnknown" class="grades__run"><i class="heat is-unknown" /><span>{{ t('metric.unavailable') }}</span></span>
    <span class="grades__run"><span>{{ t(isShare ? 'chart.kit.low' : 'heatmap.less') }}</span>
    <template v-if="hasUnder"><i v-for="step in STEPS" :key="`u${step}`" class="heat is-under" :data-step="STEPS + 1 - step" /></template>
    <i class="heat is-none" />
    <i v-for="step in STEPS" :key="step" class="heat is-over" :data-step="step" />
    <span>{{ t(isShare ? 'chart.kit.high' : 'heatmap.more') }}</span></span>
  </span>
</template>

<style>
/* Five steps of the hue of the matter over the piece, and the other side in coral. The last is the brightest in the dark and the deepest on white. */
.heat { --of: var(--b); --end: var(--a); --ink: var(--ink-b); background: color-mix(in srgb, var(--of) var(--much, 0%), var(--behind)); }
.heat.is-under { --of: var(--coral-hue); --end: var(--coral-lit); --ink: var(--coral-on); }
.heat[data-step='1'] { --much: 16%; }
.heat[data-step='2'] { --much: 34%; }
.heat[data-step='3'] { --much: 54%; }
.heat[data-step='4'] { --much: 86%; }
.heat[data-step='5'] { background: var(--end); }
:root[data-theme='light'] .heat { --end: var(--c); }
:root[data-theme='light'] .heat.is-under { --end: var(--coral-deep); }
:root[data-theme='light'] .ink .heat { --end: var(--a); }
.heat.is-none { background: color-mix(in srgb, var(--ring-rest) 55%, transparent); }
.heat.is-unknown { background: var(--hatching); opacity: 0.6; }
/* What is not known stands beside the steps, and on a line of its own where both have no room. */
.grades { display: inline-flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: var(--space-1) var(--space-4); min-inline-size: 0; margin-inline-start: auto; color: var(--text-3); font-size: var(--type-0); }
.grades i { inline-size: 14px; block-size: 14px; border-radius: var(--corner-mark); }
.grades__run { display: inline-flex; align-items: center; gap: var(--space-1); white-space: nowrap; }
</style>
