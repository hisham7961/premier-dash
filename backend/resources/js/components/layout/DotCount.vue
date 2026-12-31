<script setup>
/*
 * So many things, each a dot: what waits is seen before it is read. Where there are more than have room a dot stands for several,
 * and it is said how many. The figure itself is written by whoever puts this under it.
 *
 * A dot has one size wherever it stands, so that three blocks beside each other can be compared by eye; a wide place takes more of
 * them in a row, and `lines` is how many rows it may grow to before a dot stands for several.
 *
 * `large` where the count has its block to itself and is compared with none beside it: the dots are as large as two rows of them allow, or as many
 * rows as it names (`:large="6"`) where the block is high. `most` lets a dot grow past its usual 36 where these few dots are all the block has to draw.
 *
 * `beside` is the largest count of the rows under each other that are compared by eye: a dot stands for as many in all of them, and `quiet` leaves saying so to one of the rows.
 *
 * With `of` they stand among so many: those that are not of them are rings, and one of them is never rounded away.
 *
 *     <DotCount :count="134" :lines="6" />        takes the ink of what it stands on; `hue` for a matter of its own
 */
import { computed, ref } from 'vue';
import { useWidth } from '../charts/width.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    count: { type: Number, required: true },
    lines: { type: Number, default: 6 },
    of: { type: Number, default: null },
    hue: { type: String, default: 'chalk' },
    large: { type: [Boolean, Number], default: false },
    most: { type: Number, default: 36 },
    beside: { type: Number, default: 0 },
    quiet: { type: Boolean, default: false },
});
const { t } = useI18n();
const host = ref(null);
/** From the middle of one dot to the middle of the next. */
const PITCH = 18;
const width = useWidth(host, 0);
/** One dot in a second row of its own reads as an exception, so all of them are a size smaller and stand in one. */
const isLeftAlone = (row) => row > 0 && Math.max(props.count, props.of ?? 0) === row + 1;
const pitch = computed(() => (props.large && width.value > 0 ? [60, 48, 36, 30, 24].find((one) => one <= props.most && Math.max(props.count, props.of ?? 0) <= Math.max(2, Number(props.large)) * Math.floor(width.value / one) && !isLeftAlone(Math.floor(width.value / one))) : null) ?? PITCH);
const row = computed(() => Math.max(6, Math.floor(width.value / pitch.value)));
const all = computed(() => Math.max(props.count, props.of ?? 0));
const each = computed(() => [1, 2, 5, 10, 20, 50, 100, 200, 500, 1000].find((n) => Math.max(all.value, props.beside) / n <= row.value * props.lines) ?? 1000);
const full = computed(() => (props.count > 0 ? Math.max(1, Math.round(props.count / each.value)) : 0));
const dots = computed(() => Array.from({ length: Math.max(1, Math.round(all.value / each.value)) }, (_, i) => ({ i, isRest: i >= full.value, x: (i % row.value) + 0.5, y: Math.floor(i / row.value) + 0.5 })));
const rows = computed(() => Math.max(1, Math.ceil(dots.value.length / row.value)));
</script>

<template>
  <figure v-if="all > 0" ref="host" class="dots" :class="`hue-${hue}`" aria-hidden="true">
    <svg :viewBox="`0 0 ${row} ${rows}`" :width="row * pitch" :height="rows * pitch"><circle v-for="dot in dots" :key="dot.i" :class="{ rest: dot.isRest }" :cx="dot.x" :cy="dot.y" r="0.36" :style="{ '--i': dot.i }" /></svg>
    <figcaption v-if="each > 1 && !quiet">{{ t('look.dot', { n: each }) }}</figcaption>
  </figure>
</template>

<style scoped>
.dots { min-width: 0; margin: 0; }
.dots svg { display: block; max-width: 100%; }
html[dir='rtl'] .dots svg { transform: scaleX(-1); }
.dots circle { fill: var(--hue); animation: mark-appear var(--time-slow) var(--spring) backwards; animation-delay: calc(var(--i) * 3ms); }
.dots .rest { fill: none; stroke: var(--text-3); stroke-width: 0.06; }
.dots figcaption { margin-block-start: var(--space-1); font-size: var(--type-0); color: var(--text-3); }
</style>
