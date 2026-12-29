<script setup>
/*
 * One price of theirs that moved, as a row reads it: what it was, a bar as long as it moved, and what it is. All rows of a list are drawn
 * against the one that moved furthest, so the eye finds the large ones. How far in figures stands in the sentence beside it.
 *
 *     <PriceStep :was="{ amount, currency, price_kind }" :is="…" :percent="'-18.6'" :most="19.2" />
 */
import { computed } from 'vue';
import { decimalsOf } from '../../../lib/money.js';
import { moneyOf, wayOf } from '../../../lib/strategy/rivals.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ was: { type: Object, default: null }, is: { type: Object, required: true }, percent: { type: String, default: null }, most: { type: Number, required: true } });
const { locale } = useI18n();
const written = (money) => moneyOf({ ...money, decimals: money.decimals ?? decimalsOf(money.amount) }, locale.value);
const hasBefore = computed(() => props.was?.amount !== undefined && props.was?.amount !== null);
const way = computed(() => (props.percent === null ? 'same' : wayOf(props.percent)));
const wide = computed(() => `${Math.max(6, (Math.abs(Number(props.percent ?? 0)) / props.most) * 100)}%`);
</script>

<template>
  <span class="step">
    <span class="step__was num">{{ hasBefore ? written(was) : '' }}</span>
    <span class="step__room" aria-hidden="true"><i v-if="way !== 'same'" :class="[`is-${way}`, { 'is-offer': is.price_kind === 'offer' }]" :style="{ inlineSize: wide }" /></span>
    <b class="num">{{ written(is) }}</b>
  </span>
</template>

<style scoped>
.step { display: grid; grid-template-columns: 5.2rem minmax(2rem, 1fr) 5.2rem; align-items: center; gap: var(--space-3); font-size: var(--type-2); white-space: nowrap; }
.step__was { color: var(--text-3); text-align: end; }
.step b { font-weight: var(--weight-figure); }
.step__room { display: block; block-size: 14px; border-radius: var(--corner-pill); background: var(--ring-rest); overflow: hidden; }
.step__room i { display: block; block-size: 100%; border-radius: var(--corner-pill); }
.is-below { background: linear-gradient(var(--coral-lit), var(--coral-deep)); }
.is-above { background: linear-gradient(var(--teal-lit), var(--teal-deep)); }
.is-below.is-offer { background: repeating-linear-gradient(135deg, var(--coral-hue) 0 4px, color-mix(in srgb, var(--coral-hue) 35%, transparent) 4px 8px); }
.is-above.is-offer { background: repeating-linear-gradient(135deg, var(--teal-hue) 0 4px, color-mix(in srgb, var(--teal-hue) 35%, transparent) 4px 8px); }
</style>
