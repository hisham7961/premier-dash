<script setup>
/* How far several things reach of a hundred, as standing capsules beside each other; the rest of each is hatched. `items`: { key, name, value, to } */
import { computed } from 'vue';
import { formatPercent } from '../../lib/money.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ items: { type: Array, required: true }, height: { type: Number, default: 130 } });
const { locale } = useI18n();
const drawn = computed(() => props.items.map((one, i) => ({ ...one, i, share: Math.min(100, Math.max(0, Number(one.value))) })));
</script>

<template>
  <ul class="reaches">
    <li v-for="one in drawn" :key="one.key" :style="{ '--i': one.i }">
      <component :is="one.to ? 'router-link' : 'span'" :to="one.to ?? undefined">
        <b class="num">{{ formatPercent(String(one.share), { locale, decimals: 0 }) }}</b>
        <span class="reaches__tube" :style="{ blockSize: `${height}px` }" aria-hidden="true"><i :style="{ blockSize: `${one.share}%` }" /></span>
        <small>{{ one.name }}</small>
      </component>
    </li>
  </ul>
</template>

<style scoped>
.reaches { display: flex; gap: 10px; margin: 0; padding: 0; list-style: none; }
.reaches li { flex: 1 1 0; min-width: 0; }
.reaches :is(a, li > span) { display: grid; grid-template-columns: 100%; justify-items: center; gap: 6px; color: var(--text); text-align: center; text-decoration: none; }
.reaches b { font-size: var(--type-1); font-weight: var(--weight-name); }
.reaches__tube { position: relative; inline-size: 100%; max-inline-size: 46px; border-radius: 16px; overflow: hidden; box-shadow: inset 0 0 0 1.5px color-mix(in srgb, var(--text) 45%, transparent); background: repeating-linear-gradient(135deg, color-mix(in srgb, var(--text) 38%, transparent) 0 2px, transparent 2px 7px); }
.reaches__tube i { position: absolute; inset-inline: 0; inset-block-end: 0; border-radius: 15px; background: var(--text); animation: fill 640ms var(--spring) both; animation-delay: calc(var(--i) * 60ms); }
@keyframes fill { from { block-size: 0; } }
.reaches small { font-size: var(--type-0); line-height: var(--leading-head); min-block-size: 2.6em; }
.reaches a:hover small { text-decoration: underline; }
</style>
