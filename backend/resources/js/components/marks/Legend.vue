<script setup>
/* What each hue of a drawing is, with its figure: the words beside the marks, in rows. `items`: { key, name, hue, open, share, metric, value, to }. */
import FigureText from '../ui/FigureText.vue';
import { formatPercent } from '../../lib/money.js';
import { useI18n } from '../../i18n/index.js';
import { fillOf } from '../charts/looks.js';

defineProps({ items: { type: Array, required: true }, currency: { type: String, default: null }, decimals: { type: Number, default: null }, compact: { type: Boolean, default: true }, /** `count` for things that are counted and have no decimals. */ kind: { type: String, default: 'money' } });
const near = defineModel('near', { type: String, default: null });
const { locale } = useI18n();
</script>

<template>
  <ul class="legend" @pointerleave="near = null">
    <li v-for="one in items" :key="one.key" :class="[`hue-${one.hue ?? 'rest'}`, { near: near === one.key }]" @pointerenter="near = one.key">
      <svg width="14" height="14" aria-hidden="true"><rect width="14" height="14" rx="5" :fill="one.open ? fillOf('hatch', one.hue ?? 'plain') : 'var(--hue)'" /></svg>
      <span class="legend__name" dir="auto">{{ one.name }}</span>
      <span v-if="one.share !== undefined && one.share !== null" class="legend__share num">{{ formatPercent(String(one.share), { locale, decimals: 0 }) }}</span>
      <span v-if="one.value !== undefined && one.value !== null" class="legend__figure"><FigureText :value="one.value" :kind="kind" :currency="currency" :decimals="decimals" :compact="compact" :show-currency="false" /></span>
    </li>
  </ul>
</template>

<style scoped>
.legend { display: grid; gap: 2px; margin: 0; padding: 0; list-style: none; font-size: var(--type-1); min-width: 0; }
li { display: grid; grid-template-columns: 14px minmax(0, 1fr) auto auto; align-items: center; gap: 0 var(--space-2); min-height: 30px; padding-inline: var(--space-2); margin-inline: -8px; border-radius: var(--corner-small); transition: background-color var(--time-quick); }
li.near { background: var(--control); }
.legend__name { overflow-wrap: break-word; line-height: var(--leading-head); color: var(--text-2); text-align: -webkit-match-parent; text-align: match-parent; }
.legend__share { color: var(--text-3); }
.legend__figure { font-weight: var(--weight-name); min-inline-size: 4em; text-align: end; }
</style>
