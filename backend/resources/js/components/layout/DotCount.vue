<script setup>
/*
 * So many things, each a dot: what waits is seen before it is read. Where there are more than have room a dot stands for several,
 * and it is said how many. The figure itself is written by whoever puts this under it.
 *
 * A dot has one size wherever it stands, so that three blocks beside each other can be compared by eye; a wide place takes more of
 * them in a row, and `lines` is how many rows it may grow to before a dot stands for several.
 *
 *     <DotCount :count="134" :lines="6" />        takes the ink of what it stands on; `hue` for a matter of its own
 */
import { computed, ref } from 'vue';
import { useWidth } from '../charts/width.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    count: { type: Number, required: true },
    lines: { type: Number, default: 6 },
    hue: { type: String, default: 'chalk' },
});
const { t } = useI18n();
const host = ref(null);
/** From the middle of one dot to the middle of the next. */
const PITCH = 18;
const width = useWidth(host, 0);
const row = computed(() => Math.max(6, Math.floor(width.value / PITCH)));
const each = computed(() => [1, 2, 5, 10, 20, 50, 100, 200, 500, 1000].find((n) => props.count / n <= row.value * props.lines) ?? 1000);
const dots = computed(() => Array.from({ length: Math.round(props.count / each.value) }, (_, i) => ({ i, x: (i % row.value) + 0.5, y: Math.floor(i / row.value) + 0.5 })));
const rows = computed(() => Math.max(1, Math.ceil(dots.value.length / row.value)));
</script>

<template>
  <figure v-if="count > 0" ref="host" class="dots" :class="`hue-${hue}`" aria-hidden="true">
    <svg :viewBox="`0 0 ${row} ${rows}`" :width="row * PITCH" :height="rows * PITCH"><circle v-for="dot in dots" :key="dot.i" :cx="dot.x" :cy="dot.y" r="0.36" :style="{ '--i': dot.i }" /></svg>
    <figcaption v-if="each > 1">{{ t('look.dot', { n: each }) }}</figcaption>
  </figure>
</template>

<style scoped>
.dots { margin: 0; }
.dots svg { display: block; }
html[dir='rtl'] .dots svg { transform: scaleX(-1); }
.dots circle { fill: var(--hue); animation: mark-appear var(--time-slow) var(--spring) backwards; animation-delay: calc(var(--i) * 3ms); }
.dots figcaption { margin-block-start: var(--space-1); font-size: var(--type-0); color: var(--text-3); }
</style>
