<script setup>
/* How far several things reach of a hundred, as standing capsules beside each other; the way that is left is a quiet rail. Hatched is only one nobody knows. `items`: { key, name, value, to } */
import { computed } from 'vue';
import { formatPercent } from '../../lib/money.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ items: { type: Array, required: true }, height: { type: Number, default: 130 } });
const { locale, t } = useI18n();
const missing = () => t('metric.unavailable');
const drawn = computed(() => props.items.map((one, i) => ({ ...one, i, share: one.value === null || one.value === undefined ? null : Math.min(100, Math.max(0, Number(one.value))) })));
</script>

<template>
  <ul class="reaches">
    <li v-for="one in drawn" :key="one.key" :style="{ '--i': one.i }">
      <component :is="one.to ? 'router-link' : 'span'" :to="one.to ?? undefined">
        <b class="num">{{ one.share === null ? missing() : formatPercent(String(one.share), { locale, decimals: 0 }) }}</b>
        <span class="reaches__tube" :class="{ 'is-none': one.share === null }" :style="{ blockSize: `${height}px` }" aria-hidden="true"><i v-if="one.share > 0" :style="{ blockSize: `${one.share}%` }" /></span>
        <small>{{ one.name }}</small>
      </component>
    </li>
  </ul>
</template>

<style scoped>
.reaches { display: flex; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.reaches li { flex: 1 1 0; min-width: 0; }
.reaches :is(a, li > span) { display: grid; grid-template-columns: 100%; justify-items: center; gap: var(--space-2); color: var(--text); text-align: center; text-decoration: none; }
.reaches b { font-size: var(--type-1); font-weight: var(--weight-name); }
.reaches__tube { position: relative; inline-size: 100%; max-inline-size: 46px; border-radius: var(--corner-small); overflow: hidden; box-shadow: inset 0 0 0 1.5px color-mix(in srgb, var(--text) 45%, transparent); background: color-mix(in srgb, var(--text) 13%, transparent); }
.reaches__tube.is-none { background: repeating-linear-gradient(135deg, color-mix(in srgb, var(--text) 38%, transparent) 0 2px, transparent 2px 7px); }
.reaches__tube i { position: absolute; inset-inline: 0; inset-block-end: 0; border-radius: 15px; background: var(--text); animation: fill var(--time-slow) var(--spring) backwards; animation-delay: calc(var(--i) * 60ms); }
@keyframes fill { from { block-size: 0; } }
.reaches small { font-size: var(--type-0); line-height: var(--leading-head); min-block-size: 2.6em; }
.reaches a:hover small { text-decoration: underline; }
</style>
