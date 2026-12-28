<script setup>
/*
 * A small count of things as dots, with the count beside them: one dot is one of them, and what is over the row of dots is said by the
 * figure alone.
 *
 *     <Tally :count="row.orders" hue="violet" />            seven orders
 *     <Tally :count="3" :of="5" hue="teal" quiet />         three steps of five, without a figure
 */
import { computed } from 'vue';
import { formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    count: { type: Number, required: true },
    /** Out of how many: the others stand there unlit. */
    of: { type: Number, default: null },
    most: { type: Number, default: 12 },
    hue: { type: String, default: 'violet' },
    /** Dots alone: the words beside them say what they count. */
    quiet: { type: Boolean, default: false },
});
const { locale } = useI18n();
const dots = computed(() => Math.min(props.most, Math.max(0, props.of ?? props.count)));
</script>

<template>
  <span class="tally" :class="`hue-${hue}`"><span class="tally__dots" aria-hidden="true"><i v-for="n in dots" :key="n" :class="{ 'is-on': n <= count }" /></span><b v-if="!quiet" class="num">{{ formatNumber(count, { locale, decimals: 0 }) }}</b></span>
</template>

<style scoped>
.tally { display: inline-flex; align-items: center; gap: var(--space-2); }
.tally b { min-inline-size: 1.6em; font-size: var(--type-2); font-weight: var(--weight-name); }
.tally__dots { display: inline-grid; grid-auto-flow: column; grid-template-rows: repeat(2, 7px); gap: var(--space-1); }
.tally__dots:not(:has(> :nth-child(7))) { grid-template-rows: 7px; }
.tally__dots i { inline-size: 7px; block-size: 7px; border-radius: var(--corner-pill); background: var(--ring-rest); }
.tally__dots .is-on { background: var(--hue); }
</style>
