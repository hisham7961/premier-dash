<script setup>
/*
 * So many things, each a dot: what waits is seen before it is read. Where there are more than have room a dot stands for several,
 * and it is said how many. The figure itself is written by whoever puts this under it.
 *
 * `across` is how many stand in a row where the place is narrow; in a wide one more do, because a dot stays a dot.
 *
 * With `of` they stand among so many: those that are not of them are rings, and one of them is never rounded away.
 *
 *     <DotCount :count="134" :across="24" />        takes the ink of what it stands on; `hue` for a matter of its own
 */
import { computed, ref } from 'vue';
import { useWidth } from '../charts/width.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    count: { type: Number, required: true },
    across: { type: Number, default: 24 },
    most: { type: Number, default: 192 },
    of: { type: Number, default: null },
    hue: { type: String, default: 'chalk' },
});
const { t } = useI18n();
const host = ref(null);
const WIDEST = 38;
const width = useWidth(host, 0);
const row = computed(() => Math.max(props.across, Math.ceil(width.value / WIDEST)));
const all = computed(() => Math.max(props.count, props.of ?? 0));
const each = computed(() => Math.max(1, Math.ceil(all.value / props.most)));
const full = computed(() => (props.count > 0 ? Math.max(1, Math.round(props.count / each.value)) : 0));
const dots = computed(() => Array.from({ length: Math.round(all.value / each.value) }, (_, i) => ({ i, isRest: i >= full.value, x: (i % row.value) + 0.5, y: Math.floor(i / row.value) + 0.5 })));
const rows = computed(() => Math.max(1, Math.ceil(dots.value.length / row.value)));
</script>

<template>
  <figure v-if="all > 0" ref="host" class="dots" :class="`hue-${hue}`" aria-hidden="true">
    <svg :viewBox="`0 0 ${row} ${rows}`"><circle v-for="dot in dots" :key="dot.i" :class="{ rest: dot.isRest }" :cx="dot.x" :cy="dot.y" r="0.36" :style="{ '--i': dot.i }" /></svg>
    <figcaption v-if="each > 1">{{ t('look.dot', { n: each }) }}</figcaption>
  </figure>
</template>

<style scoped>
.dots { margin: 0; }
.dots svg { display: block; inline-size: 100%; }
html[dir='rtl'] .dots svg { transform: scaleX(-1); }
.dots circle { fill: var(--hue); animation: mark-appear var(--time-slow) var(--spring) both; animation-delay: calc(var(--i) * 3ms); }
.dots .rest { fill: none; stroke: var(--text-3); stroke-width: 0.06; }
.dots figcaption { margin-block-start: var(--space-1); font-size: var(--type-0); color: var(--text-3); }
</style>
