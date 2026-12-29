<script setup>
/*
 * Every product, as a point, by the brand it belongs to: full and in the colour of its brand, and open where it belongs to none. Where
 * there are more than can be told apart one point stands for several, and it says for how many.
 *
 *     <WhatBelongs :groups="[{ key, name, colour, held }]" :without="91" :words="{ without, each: (n) => … }" />
 */
import { computed } from 'vue';
import { formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ groups: { type: Array, required: true }, without: { type: Number, required: true }, words: { type: Object, required: true } });
const { locale } = useI18n();
const MOST = 260;
const each = computed(() => Math.max(1, Math.ceil((props.without + props.groups.reduce((sum, one) => sum + one.held, 0)) / MOST)));
const points = (held) => Math.ceil(held / each.value);
/** The fewer there are, the larger they stand: they are the drawing, and fill it. */
const bead = computed(() => { const all = heaps.value.reduce((sum, one) => sum + one.points, 0); return all <= 110 ? 44 : all <= 180 ? 32 : 24; });
const heaps = computed(() => [
    ...props.groups.filter(({ held }) => held > 0).map((one) => ({ ...one, points: points(one.held) })),
    ...(props.without > 0 ? [{ key: 'none', name: props.words.without, held: props.without, points: points(props.without), isOpen: true }] : []),
]);
</script>

<template>
  <div class="belongs">
    <ul class="belongs__heaps" :style="{ '--bead': `${bead}px` }">
      <li v-for="heap in heaps" :key="heap.key" :style="{ '--own': heap.colour, '--many': heap.points }">
        <span class="belongs__points" :class="{ 'belongs__points--open': heap.isOpen }" aria-hidden="true"><i v-for="n in heap.points" :key="n" /></span>
        <span class="belongs__name"><b><bdi>{{ formatNumber(heap.held, { locale }) }}</bdi></b> <bdi>{{ heap.name }}</bdi></span>
      </li>
    </ul>
    <p v-if="each > 1" class="belongs__each">{{ words.each(each) }}</p>
  </div>
</template>

<style scoped>

.belongs { display: grid; flex: 1; align-content: end; gap: var(--space-3); }
.belongs__heaps { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.belongs__heaps li { display: grid; flex: var(--many) 1 calc(var(--many) * 9px); gap: var(--space-2); min-inline-size: 120px; }
.belongs__points { display: flex; flex-wrap: wrap-reverse; gap: var(--space-1); }
.belongs i { box-sizing: border-box; inline-size: var(--bead); block-size: var(--bead); border-radius: var(--corner-pill); background: var(--own, var(--amber-hue)); }
.belongs__points--open i { border: max(2px, calc(var(--bead) / 10)) solid var(--amber-hue); background: none; }
.belongs__name { color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.belongs__name b { color: var(--text); font-size: var(--type-4); font-weight: var(--weight-lead); }
.belongs__each { margin: 0; color: var(--text-3); font-size: var(--type-1); }
@media (max-width: 640px) { .belongs i { inline-size: 18px; block-size: 18px; } .belongs__points--open i { border-width: 2px; } }
</style>
