<script setup>
/*
 * How far from the day it was due each of them pays: from the due day to what is usual with them, and thin on to the worst there was.
 *
 *     <Lags :rows="[{ key, name, usual, worst, to }]" :say :label />
 */
import { computed } from 'vue';
import { known } from '../charts/scale.js';
import { useOpenable } from '../../composables/useOpenable.js';

const props = defineProps({ label: { type: String, required: true }, rows: { type: Array, required: true }, say: { type: Function, required: true } });
const opens = useOpenable();
const top = computed(() => Math.max(1, ...props.rows.map(({ worst, usual }) => Math.max(known(worst) ?? 0, known(usual) ?? 0))));
const at = (value) => `${(Math.max(0, known(value) ?? 0) / top.value) * 100}%`;
</script>

<template>
  <ul class="lags" :aria-label="label">
    <li v-for="(row, n) in rows" :key="row.key" :style="{ '--n': n }">
      <component :is="opens(row.to) ? 'router-link' : 'span'" :to="opens(row.to) ?? undefined" class="lags__name" dir="auto">{{ row.name }}</component>
      <span class="lags__way" aria-hidden="true"><i class="lags__worst" :style="{ inlineSize: at(row.worst) }" /><i class="lags__usual" :style="{ inlineSize: at(row.usual) }" /></span>
      <strong class="num">{{ say(row.usual) }}</strong>
    </li>
  </ul>
</template>

<style scoped>
.lags { display: grid; gap: 7px; margin: 0; padding: 0; list-style: none; font-size: var(--type-0); }
.lags li { display: grid; grid-template-columns: minmax(0, 38%) 1fr auto; align-items: center; gap: 10px; }
.lags__name { overflow: hidden; color: var(--text-2); text-overflow: ellipsis; white-space: nowrap; text-align: start; text-decoration: none; }
a.lags__name:hover { color: var(--text); text-decoration: underline; }
.lags__way { position: relative; block-size: 16px; }
.lags__way i { position: absolute; inset-inline-start: 0; }
.lags__worst { inset-block: 6.5px; border-radius: 9px; background: color-mix(in srgb, var(--coral-b) 38%, transparent); }
.lags__worst::after { content: ''; position: absolute; inset-inline-end: -4px; inset-block-start: -3px; inline-size: 9px; block-size: 9px; border: 2px solid var(--coral-b); border-radius: 99px; background: var(--tile-a); }
.lags__usual { inset-block: 0; border-radius: 4px 9px 9px 4px; background: linear-gradient(90deg, var(--gold-a), var(--coral-b)); box-shadow: inset 0 2px 0 -0.5px var(--shine); }
html[dir='rtl'] .lags__usual { border-radius: 9px 4px 4px 9px; background: linear-gradient(-90deg, var(--gold-a), var(--coral-b)); }
.lags strong { min-inline-size: 2.6em; text-align: end; color: var(--text); font-size: var(--type-1); }
@media (prefers-reduced-motion: no-preference) { .lags__usual { animation: mark-run 0.6s var(--spring) calc(var(--n) * 50ms + 150ms) both; transform-origin: 0 50%; } html[dir='rtl'] .lags__usual { transform-origin: 100% 50%; } }
</style>
