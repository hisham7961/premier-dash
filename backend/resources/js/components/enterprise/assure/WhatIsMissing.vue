<script setup>
/*
 * Money that seems to be missing, as one band: what was expected is its whole length, what is there fills it, and what is not is hatched, for
 * nobody has proven it. Where more was taken than agreed the band is what was taken and the hatched end is what is over. Under it how much of
 * the most that was ever suspected came back.
 */
import { computed } from 'vue';
import Stretch from '../../marks/Stretch.vue';
import ViewFigure from '../ViewFigure.vue';
import { isAvailable } from '../../../lib/metric.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true } });
const { t } = useI18n();
const word = (key, values) => t(`enterprise.assure.${key}`, values);
const amount = (key) => (isAvailable(props.one[key]) ? Math.abs(Number(props.one[key].value)) : null);
const isOver = computed(() => (amount('observed') ?? 0) > (amount('expected') ?? 0));
const isKnown = computed(() => amount('expected') !== null && amount('observed') !== null);
const whole = computed(() => Math.max(amount('expected') ?? 0, amount('observed') ?? 0) || 1);
const held = computed(() => (Math.min(amount('expected') ?? 0, amount('observed') ?? 0) / whole.value) * 100);
/** A gap that has its reason, or was let go, is no longer at risk. */
const gap = computed(() => (props.one.state === 'open' ? 'coral' : props.one.state === 'explained' ? 'aqua' : 'graphite'));
const back = computed(() => (amount('suspected') ? Math.min(100, ((amount('recovered') ?? 0) / amount('suspected')) * 100) : null));
const isBack = computed(() => props.one.state === 'settled');
const standing = computed(() => word(props.one.state === 'open' && props.one.reason === 'suspected' ? 'leakSays' : ['open', 'explained'].includes(props.one.state) ? `reasons.${props.one.reason}` : `leakStates.${props.one.state}`));
const sides = computed(() => (isOver.value ? ['expected', 'exposure', 'observed'] : ['observed', 'exposure', 'expected']).filter((key) => key !== 'exposure' || isBack.value));
</script>

<template>
  <div class="missing">
    <p class="missing__sum" :class="{ 'missing__sum--none': !isAvailable(isBack ? one.recovered : one.exposure) }"><ViewFigure :metric="isBack ? one.recovered : one.exposure" /></p>
    <p class="missing__word">{{ standing }}</p>
    <span class="missing__band" aria-hidden="true">
      <template v-if="isKnown">
        <Stretch v-if="held > 0" hue="azure" :round="14" :style="{ flex: `0 1 ${held}%` }" />
        <Stretch v-if="held < 100" look="open" :hue="gap" :round="14" :style="{ flex: `0 1 ${100 - held}%` }" />
      </template>
      <Stretch v-else look="unknown" :round="14" />
    </span>
    <dl class="missing__sides"><div v-for="key in sides" :key="key"><dt>{{ word(key) }}</dt><dd><ViewFigure :metric="one[key]" /></dd></div></dl>
    <div v-if="one.suspected" class="missing__back">
      <span aria-hidden="true"><Stretch v-if="back > 0" hue="teal" :round="5" :style="{ flex: `0 1 ${back}%` }" /><Stretch v-if="back === null || back < 100" look="rest" :round="5" :style="{ flex: `1 1 ${100 - (back ?? 0)}%` }" /></span>
      <dl><div v-if="!isBack"><dt>{{ word('recovered') }}</dt><dd><ViewFigure :metric="one.recovered" /></dd></div><div><dt>{{ word('suspected') }}</dt><dd><ViewFigure :metric="one.suspected" /></dd></div></dl>
    </div>
  </div>
</template>

<style scoped>
.missing { display: flex; flex: 1 1 auto; flex-direction: column; margin-block-start: var(--space-3); }
.missing p, .missing dl { margin: 0; }
.missing .missing__sum { font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.missing .missing__sum--none { font-size: var(--type-4); }
.missing__word { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); }
.missing__band { display: flex; flex: 1 1 96px; gap: var(--space-1); min-block-size: 72px; max-block-size: 120px; margin-block-start: var(--space-5); }
.missing__band :deep(svg) { block-size: 100%; }
.missing dt { font-size: var(--type-1); color: var(--text-2); }
.missing dd { margin: 0; font-weight: var(--weight-figure); }
.missing__sides { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-2) var(--space-5); padding-block-start: var(--space-3); }
.missing__sides dd { font-size: var(--type-4); }
.missing__sides div:last-child:not(:first-child) { text-align: end; }
.missing__back { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: var(--space-2) var(--space-5); margin-block-start: var(--space-5); }
.missing__back > span { display: flex; gap: var(--space-1); block-size: 10px; }
.missing__back :deep(svg) { block-size: 100%; }
.missing__back dl { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); }
.missing__back dl div { display: flex; align-items: baseline; gap: var(--space-2); }
@media (max-width: 640px) { .missing .missing__sum { font-size: var(--type-5); } .missing .missing__sum--none { font-size: var(--type-4); } .missing__band { flex: none; block-size: 64px; min-block-size: 0; } .missing__sides dd { font-size: var(--type-3); } .missing__back { grid-template-columns: minmax(0, 1fr); } }
</style>
