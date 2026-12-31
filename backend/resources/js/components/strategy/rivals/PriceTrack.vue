<script setup>
/*
 * Where the prices of one thing of theirs stand on a scale that all of them share: the list price a full mark, a price of an offer an
 * open one, a range the stretch between its ends. It is drawn only where all are in one money, and the figures stand beside it.
 */
import { computed } from 'vue';

const props = defineProps({
    /** `{ list, offer, from, to }`, the amounts as strings, null where there is none. */
    prices: { type: Object, required: true },
    low: { type: Number, required: true },
    high: { type: Number, required: true },
});
const at = (value) => (value === null || value === undefined ? null : `${4 + ((Number(value) - props.low) / (props.high - props.low || 1)) * 92}%`);
const places = computed(() => Object.fromEntries(['list', 'offer', 'from', 'to'].map((key) => [key, at(props.prices[key])])));
const ends = computed(() => ['list', 'offer', 'from', 'to'].map((key) => props.prices[key]).filter((one) => one !== null && one !== undefined).map(Number));
const band = computed(() => (ends.value.length < 2 ? null : { from: at(Math.min(...ends.value)), to: at(Math.max(...ends.value)) }));
</script>

<template>
  <span class="track" aria-hidden="true">
    <i v-if="band" class="track__band" :style="{ insetInlineStart: band.from, inlineSize: `calc(${band.to} - ${band.from})` }" />
    <i v-if="places.list" class="track__mark" :style="{ insetInlineStart: places.list }" />
    <i v-if="places.offer" class="track__mark track__mark--offer" :style="{ insetInlineStart: places.offer }" />
  </span>
</template>

<style scoped>
.track { position: relative; display: block; min-inline-size: 9rem; block-size: 24px; }
.track::before { content: ''; position: absolute; inset-inline: 0; inset-block-start: 9px; block-size: 6px; border-radius: var(--corner-pill); background: var(--ring-rest); }
.track__band { position: absolute; inset-block-start: 9px; block-size: 6px; background: var(--amber-hue); opacity: 0.6; }
.track__mark { position: absolute; inset-block-start: 3px; inline-size: 18px; block-size: 18px; margin-inline-start: -9px; border-radius: 50%; background: var(--amber-hue); box-shadow: 0 0 0 2px var(--tile); }
.track__mark--offer { background: var(--tile); box-shadow: inset 0 0 0 4px var(--amber-hue), 0 0 0 2px var(--tile); }
</style>
