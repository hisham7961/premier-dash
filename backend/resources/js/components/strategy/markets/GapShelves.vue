<script setup>
/*
 * What is missing, as shelves: one for each kind, and on it a place for each gap, the taller the longer it has been missing. A place that
 * waits for our word is hollow, one we said yes to is full, what was set aside or is no longer seen is hatched. A place leads to its gap.
 *
 *     <GapShelves :shelves="[{ key, name, count, places: [{ id, to, name, days, stand: 'waits' | 'yes' | 'no' }] }]" :label :legend="[{ key, name }]" />
 */
import { computed } from 'vue';
import { RouterLink } from 'vue-router';

const props = defineProps({ shelves: { type: Array, required: true }, label: { type: String, required: true }, legend: { type: Array, required: true } });
const LEAST = 22;
const MOST = 74;
const longest = computed(() => Math.max(1, ...props.shelves.flatMap(({ places }) => places.map(({ days }) => days))));
const tall = (days) => `${Math.round(LEAST + ((MOST - LEAST) * days) / longest.value)}px`;
</script>

<template>
  <figure class="shelves">
    <ul :aria-label="label">
      <li v-for="one in shelves" :key="one.key" class="shelf">
        <ul :aria-label="one.name"><li v-for="place in one.places" :key="place.id"><RouterLink :to="place.to" :class="`is-${place.stand}`" :style="{ blockSize: tall(place.days) }" :title="place.name"><span class="sr-only">{{ place.name }}</span></RouterLink></li></ul>
        <p><b class="num">{{ one.count }}</b><span>{{ one.name }}</span></p>
      </li>
    </ul>
    <figcaption><span v-for="one in legend" :key="one.key"><i :class="`is-${one.key}`" aria-hidden="true" />{{ one.name }}</span></figcaption>
  </figure>
</template>

<style scoped>
.shelves { margin: auto 0 0; min-width: 0; }
.shelves ul { margin: 0; padding: 0; list-style: none; }
.shelves > ul { display: flex; flex-wrap: wrap; align-items: flex-end; gap: var(--space-5) var(--space-4); }
.shelf { flex: 1 1 8.5rem; min-width: 0; }
.shelf:has(li:nth-child(6)) { flex: 1 1 100%; }
/* The board they stand on. */
.shelf ul { display: flex; flex-wrap: wrap; align-items: flex-end; gap: var(--space-2); padding: 0 var(--space-2); border-block-end: 8px solid var(--rest-lit); border-radius: 0 0 var(--corner-mark) var(--corner-mark); }
.shelf p { display: flex; align-items: baseline; gap: var(--space-2); margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-2); }
.shelf b { font-size: var(--type-3); font-weight: var(--weight-lead); line-height: var(--leading-tight); color: var(--text); }
.shelf a { display: block; inline-size: clamp(20px, 2.6vw, 34px); border-radius: var(--corner-mark) var(--corner-mark) 0 0; }
.shelf a:hover { box-shadow: inset 0 0 0 2px currentColor; transform: translateY(-3px); }
.shelves .is-waits { box-shadow: inset 0 0 0 3px var(--sky-hue); background: color-mix(in srgb, var(--sky-hue) 12%, transparent); }
.shelves .is-yes { background: linear-gradient(var(--teal-lit), var(--teal-deep)); }
.shelves .is-no { background: repeating-linear-gradient(135deg, var(--rest-lit) 0 2px, transparent 2px 6px); }
.shelves figcaption { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin-block-start: var(--space-4); font-size: var(--type-1); color: var(--text-2); }
.shelves figcaption span { display: inline-flex; align-items: center; gap: var(--space-2); }
.shelves figcaption i { inline-size: 14px; block-size: 16px; border-radius: var(--corner-mark) var(--corner-mark) 0 0; }
</style>
