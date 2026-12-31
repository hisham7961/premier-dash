<script setup>
/*
 * Papers as sheets with a turned corner, its hue the side they came from. One that cannot be opened now has its corner hatched and says why.
 * How many copies are left is told as dots, for they can be counted; how long it may be read is drawn by whoever knows it, in the slot `days`. `rows`: `{ key, of, name, about, isShut, left }`.
 */
import DotCount from '../../layout/DotCount.vue';
import Stretch from '../../marks/Stretch.vue';
import { isolateFigures } from '../../figureText.js';

defineProps({
    rows: { type: Array, required: true },
    hue: { type: String, default: 'sky' },
    /** The piece they lie in is theirs alone: while they are few they are as tall as it is, up to the shape of a sheet, and one or two carry their name as large as a title page. */
    fills: { type: Boolean, default: false },
});
</script>

<template>
  <ul class="sheets" :class="{ 'sheets--fill': fills && rows.length < 4, 'sheets--titled': fills && rows.length < 3, 'sheets--one': !fills && rows.length === 1 }">
    <li v-for="row in rows" :key="row.key" class="sheet" :class="{ 'is-open': row.isOpen }">
      <span class="sheet__corner" aria-hidden="true"><Stretch :look="row.isShut ? 'open' : 'full'" :hue="hue" :round="0" /></span>
      <h3><bdi>{{ row.name }}</bdi></h3>
      <p v-for="line in row.about.filter(Boolean)" :key="line">{{ isolateFigures(line) }}</p>
      <div v-if="$slots.days" class="sheet__days"><slot name="days" :row="row" /></div>
      <DotCount v-if="row.left > 0" :count="row.left" :lines="1" :hue="hue" />
      <div v-if="$slots.acts" class="sheet__acts"><slot name="acts" :row="row" /></div>
    </li>
  </ul>
</template>

<style scoped>
.sheets { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 13rem), 1fr)); gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.sheet {
    --fold: 30px;

    position: relative;
    display: flex;
    flex-direction: column;
    gap: var(--space-1);
    min-width: 0;
    min-block-size: 168px;
    padding: var(--space-4);
    background: var(--up);
    border-radius: var(--corner-inner);
    border-start-end-radius: 0;
    clip-path: polygon(0 0, calc(100% - var(--fold)) 0, 100% var(--fold), 100% 100%, 0 100%);
}
.sheets--fill { grid-template-columns: repeat(auto-fit, minmax(min(100%, 13rem), 1fr)); block-size: 100%; max-block-size: 340px; min-block-size: max-content; }
[dir='rtl'] .sheet { clip-path: polygon(var(--fold) 0, 100% 0, 100% 100%, 0 100%, 0 var(--fold)); }
.sheet__corner { position: absolute; inset-block-start: 0; inset-inline-end: 0; inline-size: var(--fold); block-size: var(--fold); overflow: hidden; border-end-start-radius: var(--space-2); }
.sheet__corner > * { inline-size: 100%; block-size: 100%; }
.sheet h3 { margin: 0 0 var(--space-1); padding-inline-end: var(--space-5); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); overflow-wrap: anywhere; }
.sheet p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.sheet.is-open { outline: 2px solid var(--signal-ink); outline-offset: -2px; }
@media (min-width: 900px) {
    .sheets--titled .sheet { padding: var(--space-5); }
    .sheets--titled h3 { margin-block-end: var(--space-2); font-size: var(--type-5); font-weight: var(--weight-lead); text-wrap: balance; }
    .sheets--titled p { font-size: var(--type-2); }
}
.sheet__days { margin-block-start: var(--space-3); }
.sheet__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: auto; padding-block-start: var(--space-3); }
.sheet__acts:empty { display: none; }
/* One alone lies across its piece, and what can be done with it stands at its end. */
@media (min-width: 641px) {
    .sheets--one { grid-template-columns: 1fr; }
    .sheets--one .sheet { min-block-size: 0; }
    .sheets--one .sheet__acts { position: absolute; inset-block-end: var(--space-4); inset-inline-end: var(--space-4); padding: 0; }
    .sheets--one .sheet:has(> .sheet__acts > *) > p { padding-inline-end: calc(var(--space-7) * 2); }
}
@media (max-width: 640px) { .sheet { min-block-size: 0; } }
</style>
