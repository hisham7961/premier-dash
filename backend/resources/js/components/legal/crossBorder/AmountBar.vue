<script setup>
/*
 * An amount as a length among its like. A span is whole up to the least it can be and hatched up to the most. The figure stands beside
 * it, so whoever hears the page hears that and not the bar; an amount below nought has no length and no bar.
 */
import { computed } from 'vue';
import Stretch from '../../marks/Stretch.vue';
import { reachOf } from '../../../lib/dealings.js';

const props = defineProps({
    metric: { type: Object, default: null },
    most: { type: Number, required: true },
    hue: { type: String, default: 'sky' },
    look: { type: String, default: 'full' },
});
const reach = computed(() => reachOf(props.metric, props.most));
</script>

<template>
  <span v-if="reach" class="reach" aria-hidden="true">
    <Stretch v-if="reach.low > 0" :look="look" :hue="hue" :round="6" :style="{ inlineSize: `max(${reach.low * 100}%, 6px)` }" />
    <Stretch v-if="reach.high > reach.low" look="open" :hue="hue" :round="6" :style="{ inlineSize: `${(reach.high - reach.low) * 100}%` }" />
  </span>
</template>

<style scoped>
.reach { display: flex; gap: var(--space-1); block-size: 14px; }
.reach > .stretch { flex: none; block-size: 100%; }
</style>
