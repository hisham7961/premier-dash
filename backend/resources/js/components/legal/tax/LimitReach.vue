<script setup>
/*
 * How far a business has gone towards a limit: what it did is solid up to where it stands, and the limit is a post it comes to or has
 * passed. Where some of what is measured is missing, what may be on top is hatched. Nothing was compared, so there is nothing solid.
 */
import { computed } from 'vue';

const props = defineProps({
    /** Of a hundred; null where the two were not compared. */
    share: { type: Number, default: null },
    /** The share it may be at most, or true where it may be more and nobody can say how much. */
    most: { type: [Number, Boolean], default: null },
    label: { type: String, required: true },
    /** In a row of a list. */
    small: Boolean,
});

const reach = computed(() => Math.max(props.share ?? 0, typeof props.most === 'number' ? props.most : 0));
/** The limit stands at four fifths of the way, and further back once it is passed by more than that leaves room for. */
const scale = computed(() => Math.max(125, reach.value * 1.04));
const at = (share) => `${(share / scale.value) * 100}%`;
</script>

<template>
  <div class="reach" :class="{ 'reach--small': small, 'reach--over': share > 100 }" :role="share === null ? 'img' : 'progressbar'" :aria-label="label" :aria-valuenow="share === null ? null : Math.min(100, share)" :aria-valuemin="share === null ? null : 0" :aria-valuemax="share === null ? null : 100">
    <svg aria-hidden="true">
      <rect class="track" x="1" y="1" width="calc(100% - 2px)" height="calc(100% - 2px)" rx="14" />
      <rect v-if="share === null" :width="at(100)" height="100%" rx="14" fill="url(#hatch-plain)" class="unknown" />
      <rect v-if="most" :width="most === true ? at(Math.min(scale, share + 12)) : at(most)" height="100%" rx="14" fill="url(#hatch-sky)" />
      <rect v-if="share > 0" class="done" :width="at(share)" height="100%" rx="14" />
    </svg>
    <i class="post" :style="{ insetInlineStart: at(100) }" aria-hidden="true" />
  </div>
</template>

<style scoped>
.reach { position: relative; block-size: 88px; margin-block: 10px; }
.reach--small { block-size: 28px; margin-block: 6px; }
.reach svg { inline-size: 100%; block-size: 100%; }
html[dir='rtl'] .reach svg { transform: scaleX(-1); }
.track { fill: none; stroke: var(--line); }
.done { fill: var(--sky); transition: width var(--time-base) var(--spring); }
.reach--over .done { fill: var(--coral, var(--critical)); }
.unknown { opacity: 0.6; }
.post { position: absolute; inset-block: -10px; inline-size: 3px; border-radius: var(--corner-pill); background: var(--text); }
.reach--small .post { inset-block: -6px; }
</style>
