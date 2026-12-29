<script setup>
/*
 * What passed between the two in one kind of deal: a bar for each way it went, in the size of what it came to. Two currencies are never
 * on one scale: each is measured against its own largest.
 */
import { computed } from 'vue';
import MoneyText from '../../MoneyText.vue';
import { asFigure } from '../../../lib/crossBorder.js';
import { isolateFigures } from '../../figureText.js';

const props = defineProps({
    /** `[{ key, name, says, amount: { amount, currency, decimals }|null }]` */
    flows: { type: Array, required: true },
});

const most = (currency) => Math.max(...props.flows.filter(({ amount }) => amount?.currency === currency).map(({ amount }) => Math.abs(Number(amount.amount))), 0) || 1;
const drawn = computed(() => props.flows.map((flow) => ({ ...flow, share: flow.amount ? (Math.abs(Number(flow.amount.amount)) / most(flow.amount.currency)) * 100 : null })));
</script>

<template>
  <ul class="flows">
    <li v-for="flow in drawn" :key="flow.key">
      <span class="flows__name">{{ flow.name }} <small>{{ isolateFigures(flow.says) }}</small></span>
      <i v-if="flow.share !== null" aria-hidden="true" :style="{ inlineSize: `max(4px, ${flow.share}%)` }" />
      <MoneyText v-if="flow.amount" class="flows__sum" :metric="asFigure(flow.amount)" />
    </li>
  </ul>
</template>

<style scoped>
.flows { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.flows li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-1) var(--space-4); }
.flows__name { font-size: var(--type-2); font-weight: var(--weight-name); }
.flows small { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.flows__sum { grid-row: 1; grid-column: 2; font-size: var(--figure-small); font-weight: var(--weight-figure); }
.flows i { grid-column: 1 / -1; block-size: 14px; background: var(--sky-fill); border-radius: var(--corner-pill); }
</style>
