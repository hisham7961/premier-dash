<script setup>
/*
 * What each part of a supplier's score weighs, of a hundred: four columns on one floor. Hatched while nobody approved any, for then they are
 * only the usual ones. It stands on a block and takes its ink.
 */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import Stretch from '../../marks/Stretch.vue';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ /** `[{ value, title, weight }]` */ parts: { type: Array, required: true }, isApproved: { type: Boolean, required: true } });
const { locale } = useI18n();
/** A weight is a whole number: the server takes no part of one. */
const PLACES = 0;
const most = computed(() => Math.max(...props.parts.map(({ weight }) => weight ?? 0), 1));
</script>

<template>
  <ul class="weights">
    <li v-for="part in parts" :key="part.value">
      <span class="weights__room"><span class="weights__column" :style="{ blockSize: `${((part.weight ?? 0) / most) * 100}%` }"><FigureText class="weights__n" :value="part.weight" kind="percent" :decimals="PLACES" /><Stretch :look="isApproved ? 'full' : 'inked'" class="weights__bar" /></span></span>
      <span class="weights__name">{{ sentenceOf(part.title, locale) }}</span>
    </li>
  </ul>
</template>

<style scoped>
.weights { flex: 1 1 auto; display: grid; grid-template: minmax(0, 1fr) auto / repeat(4, minmax(0, 1fr)); gap: var(--space-2) var(--space-3); margin: var(--space-4) 0 0; padding: 0; list-style: none; }
/* The longest name sets the floor of all four, for columns of one weight stand equally high. */
.weights li { display: grid; grid-row: 1 / -1; grid-template-rows: subgrid; min-inline-size: 0; }
.weights__room { display: flex; align-items: end; min-block-size: 112px; padding-block-start: var(--space-6); }
.weights__column { position: relative; flex: 1 1 auto; min-block-size: 3px; }
.weights__n { position: absolute; inset-block-end: calc(100% + var(--space-1)); inset-inline-start: 0; font-size: var(--type-3); font-weight: var(--weight-figure); white-space: nowrap; }
.weights__bar { block-size: 100%; }
.weights__bar.stretch--full { --hue: currentColor; }
.weights__name { font-size: var(--type-0); line-height: var(--leading-head); overflow-wrap: anywhere; }
</style>
