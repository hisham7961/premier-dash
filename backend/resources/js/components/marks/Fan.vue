<script setup>
/*
 * What one thing reaches: a thread from it to each of its ends, and every end by its name.
 *
 *     <Fan :ends="[{ key, name, isCode }]" hue="teal" />
 *     <Fan :ends="…" look="waits" />     the threads broken and the sockets open: nothing passes yet
 *
 * What the threads come from stands beside it on the page, before it with the reading. Every end takes the same height, so
 * that a thread meets the middle of its own.
 */
import { computed } from 'vue';

const props = defineProps({
    ends: { type: Array, required: true },
    look: { type: String, default: 'whole' }, // whole | waits
    /** Null on a block, where the threads are written like everything else on it. */
    hue: { type: String, default: null },
});
const HIGH = 20;
const all = computed(() => props.ends.length * HIGH);
const threads = computed(() => props.ends.map((end, nth) => { const y = (nth + 0.5) * HIGH; return { key: end.key, d: `M0 ${all.value / 2}C50 ${all.value / 2} 50 ${y} 100 ${y}` }; }));
</script>

<template>
  <div class="fan" :class="[`fan--${look}`, hue ? `hue-${hue}` : null]">
    <svg class="fan__threads" :viewBox="`0 0 100 ${Math.max(all, 1)}`" preserveAspectRatio="none" aria-hidden="true"><path v-for="one in threads" :key="one.key" :d="one.d" vector-effect="non-scaling-stroke" /></svg>
    <ul class="fan__ends">
      <li v-for="end in ends" :key="end.key"><i aria-hidden="true" /><code v-if="end.isCode" dir="ltr">{{ end.name }}</code><span v-else>{{ end.name }}</span></li>
    </ul>
  </div>
</template>

<style scoped>
.fan { --thread: var(--hue, currentcolor); display: grid; grid-template-columns: minmax(var(--space-7), 1fr) minmax(0, 2fr); min-inline-size: 0; }
.fan__threads { inline-size: 100%; block-size: 100%; overflow: visible; }
[dir='rtl'] .fan__threads { transform: scaleX(-1); }
.fan__threads path { fill: none; stroke: var(--thread); stroke-width: 3; stroke-linecap: round; }
.fan--waits .fan__threads path { stroke-width: 2; stroke-dasharray: 2 6; }
.fan__ends { display: grid; grid-auto-rows: 1fr; margin: 0; padding: 0; list-style: none; }
.fan__ends li { display: flex; align-items: center; gap: var(--space-2); min-block-size: 32px; padding-block: var(--space-1); font-size: var(--type-2); line-height: var(--leading-head); }
.fan__ends i { flex: none; inline-size: 14px; block-size: 14px; border: 3px solid var(--thread); border-radius: var(--corner-pill); }
.fan--waits .fan__ends i { border: 2px dashed var(--thread); }
.fan__ends code { font-size: var(--type-1); overflow-wrap: anywhere; text-align: start; }
</style>
