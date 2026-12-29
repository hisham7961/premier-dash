<script setup>
/*
 * Everything that is sold, each a dot: filled where somebody said what it is for tax and customs, an empty ring where nobody has.
 * Where there are more than have room a dot stands for several, and one that is said is never rounded away.
 */
import { computed, ref } from 'vue';
import { useWidth } from '../../charts/width.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    said: { type: Number, required: true },
    all: { type: Number, required: true },
    /** What the two are called. */
    names: { type: Array, required: true },
});

const { t } = useI18n();
const MOST = 240;
const host = ref(null);
const width = useWidth(host, 0);
const row = computed(() => Math.max(17, Math.ceil(width.value / 34)));
const each = computed(() => Math.max(1, Math.ceil(props.all / MOST)));
const filled = computed(() => Math.ceil(props.said / each.value));
const dots = computed(() => Array.from({ length: Math.ceil(props.all / each.value) }, (_, i) => ({ i, x: (i % row.value) + 0.5, y: Math.floor(i / row.value) + 0.5, isSaid: i < filled.value })));
const rows = computed(() => Math.max(1, Math.ceil(dots.value.length / row.value)));
</script>

<template>
  <div ref="host" class="said">
    <svg :viewBox="`0 0 ${row} ${rows}`" aria-hidden="true"><circle v-for="dot in dots" :key="dot.i" :cx="dot.x" :cy="dot.y" :r="dot.isSaid ? 0.36 : 0.3" :class="{ full: dot.isSaid }" /></svg>
    <ul>
      <li v-for="(name, at) in names" :key="name"><i :class="{ full: at === 0 }" aria-hidden="true" /> {{ name }} <b class="num">{{ at === 0 ? said : all - said }}</b></li>
    </ul>
    <p v-if="each > 1">{{ t('look.dot', { n: each }) }}</p>
  </div>
</template>

<style scoped>
.said svg { display: block; inline-size: 100%; }
html[dir='rtl'] .said svg { transform: scaleX(-1); }
.said circle { fill: none; stroke: var(--text-3); stroke-width: 0.06; }
.said circle.full { fill: var(--sky); stroke: none; }
.said ul { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: var(--space-4) 0 0; padding: 0; list-style: none; font-size: var(--type-1); color: var(--text-2); }
.said b { color: var(--text); }
.said i { display: inline-block; inline-size: 10px; block-size: 10px; border-radius: 50%; box-shadow: inset 0 0 0 1.5px var(--text-3); }
.said i.full { background: var(--sky); box-shadow: none; }
.said p { margin: var(--space-1) 0 0; font-size: var(--type-0); color: var(--text-3); }
</style>
