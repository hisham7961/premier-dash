<script setup>
/*
 * The front of a house as one stands before it in the street: the stone with the name, glass from floor to floor, the roof that
 * reaches out, trees and steps. As many bays are lit as people work behind them. No model is needed for it. Every house is drawn to one
 * scale and to the edges of its picture, so that several beside one another have one ground.
 */
import { computed } from 'vue';

const props = defineProps({
    /** Its floors from the ground up, each with the share of its people who work now, 0 to 1. */
    lit: { type: Array, required: true },
});
const [WIDE, BAYS, HIGH, BAY, FROM, ROOF] = [260, 6, 80, 24, 66, 54];
const GROUND = 26;
const top = computed(() => ROOF);
const base = computed(() => ROOF + props.lit.length * HIGH);
const tall = computed(() => base.value + GROUND);
/** What stands behind a bay, always the same for the same bay. */
const INSIDE = ['desk', 'plant', 'desk', 'shelf', 'desk', 'lamp'];
const floors = computed(() => props.lit.map((share, index) => {
    const lights = share > 0 ? Math.max(1, Math.round(share * BAYS)) : 0;
    const y = base.value - (index + 1) * HIGH;

    return { index, y, bays: Array.from({ length: BAYS }, (_, n) => ({ n, x: FROM + n * BAY, isLit: (n * 5 + index * 3) % BAYS < lights, isDoor: index === 0 && n === 2, holds: INSIDE[(n + index * 2) % INSIDE.length] })) };
}));
</script>

<template>
  <svg class="front" :viewBox="`0 0 ${WIDE} ${tall}`" aria-hidden="true" focusable="false">
    <!-- the street goes on beyond the picture: a neighbour stands on it, or it ends with the page -->
    <rect class="front__pavement" x="-400" :y="base + 6" :width="WIDE + 800" height="9" />
    <rect class="front__kerb" x="-400" :y="base + 15" :width="WIDE + 800" height="3" />
    <rect class="front__road" x="-400" :y="base + 18" :width="WIDE + 800" height="8" />
    <ellipse class="front__shade" :cx="138" :cy="base + 9" rx="112" ry="4.5" />

    <path class="front__trunk" :d="`M17 ${base + 7}v-34`" />
    <circle class="front__leaf" cx="17" :cy="base - 38" r="15" /><circle class="front__leaf front__leaf--lit" cx="13" :cy="base - 43" r="8" />

    <!-- the glass on the roof -->
    <rect class="front__pane" x="112" :y="top - 23" width="70" height="17" /><path class="front__mullion" :d="`M126 ${top - 23}v17M140 ${top - 23}v17M154 ${top - 23}v17M168 ${top - 23}v17`" />
    <rect class="front__cap" x="106" :y="top - 27" width="82" height="4" rx="1.5" />

    <g v-for="floor in floors" :key="floor.index">
      <rect class="front__wall" :x="FROM - 4" :y="floor.y" :width="BAYS * BAY + 8" :height="HIGH" />
      <g v-for="bay in floor.bays" :key="bay.n" :class="{ 'front__bay--lit': bay.isLit }">
        <rect class="front__glass" :x="bay.x + 1" :y="floor.y + 7" :width="BAY - 2" :height="HIGH - 11" />
        <path v-if="bay.isLit" class="front__beam" :d="`M${bay.x + 8} ${floor.y + 9}h8l5 ${HIGH - 15}h-18z`" />
        <template v-if="bay.isDoor"><rect class="front__door" :x="bay.x + 3" :y="floor.y + 20" :width="BAY - 6" :height="HIGH - 20" /><path class="front__mullion" :d="`M${bay.x + BAY / 2} ${floor.y + 20}V${floor.y + HIGH}`" /></template>
        <path v-else-if="bay.holds === 'desk'" class="front__inside" :d="`M${bay.x + 4} ${floor.y + HIGH - 16}h16v2.4h-1.6v9.6h-2v-9.6h-8.8v9.6h-2v-9.6H${bay.x + 4}zM${bay.x + 8.5} ${floor.y + HIGH - 25}h9v7h-9z`" />
        <path v-else-if="bay.holds === 'shelf'" class="front__inside" :d="`M${bay.x + 6} ${floor.y + HIGH - 32}h12v28h-12zm2 3v4h8v-4zm0 7v4h8v-4zm0 7v4h8v-4z`" fill-rule="evenodd" />
        <path v-else-if="bay.holds === 'plant'" class="front__leaf" :d="`M${bay.x + 12} ${floor.y + HIGH - 9}c-9-3-8-13-7-15 4 1 6 5 7 8 1-5 3-9 7-11 2 5 2 15-7 18z`" />
        <path v-else class="front__inside" :d="`M${bay.x + 11.4} ${floor.y + 7}h1.2v9h5l-2.4 5h-6.4l-2.4-5h5z`" />
        <path class="front__shine" :d="`M${bay.x + 3} ${floor.y + 26}l12-17h4l-16 23z`" />
      </g>
      <rect class="front__slab" :x="FROM - 9" :y="floor.y + HIGH - 3" :width="BAYS * BAY + 18" height="5" rx="1" />
    </g>

    <!-- the stone that carries the name, and the lamp at its foot -->
    <rect class="front__stone" x="32" :y="top - 24" width="34" :height="base - top + 30" rx="1.5" />
    <path class="front__joint" :d="`M43.4 ${top - 23}V${base + 5}M54.8 ${top - 23}V${base + 5}`" />
    <rect class="front__name" x="37" :y="top - 8" width="24" height="3.4" rx="1" /><rect class="front__name" x="37" :y="top - 1.5" width="15" height="2.4" rx="1" />

    <rect class="front__soffit" x="60" :y="top + 1" width="166" height="4" />
    <rect class="front__roof" x="54" :y="top - 6" width="178" height="7" rx="2" />
    <path class="front__post" :d="`M222 ${top + 4}V${base + 4}`" />

    <path class="front__step" :d="`M62 ${base + 2}h156v4H62zM98 ${base + 6}h44v3H98z`" />
    <rect class="front__box" x="196" :y="base - 5" width="30" height="9" rx="1.5" />
    <path class="front__leaf" :d="`M197 ${base - 5}c1-8 6-9 8-6 2-5 8-5 10-1 4-3 9 0 10 7z`" />
    <path class="front__trunk" :d="`M243 ${base + 7}v-24`" /><circle class="front__leaf" cx="243" :cy="base - 26" r="12" /><circle class="front__leaf front__leaf--lit" cx="240" :cy="base - 30" r="6" />
  </svg>
</template>

<style scoped>
.front { display: block; width: 100%; height: auto; overflow: visible; }
.front__pavement { fill: var(--hq-plan-rest); }
.front__kerb { fill: var(--hq-plan-soft); }
.front__road { fill: color-mix(in srgb, var(--hq-plan-shade) 26%, var(--hq-plan-ground)); }
.front__shade { fill: var(--hq-plan-shade); opacity: 0.26; }
.front__roof, .front__cap { fill: color-mix(in srgb, var(--hq-sign-busy) 58%, var(--hq-on-day)); }
.front__soffit, .front__box { fill: var(--hq-plan-wood); }
.front__slab { fill: var(--hq-plan-wood-lit); }
.front__stone { fill: var(--hq-plan-wall-side); }
.front__joint { fill: none; stroke: var(--hq-plan-wood); stroke-width: 0.8; opacity: 0.55; }
.front__name { fill: var(--hq-plan-wall); }
.front__wall { fill: var(--hq-plan-wall); }
.front__glass { fill: color-mix(in srgb, var(--hq-plan-glass) 72%, var(--hq-plan-shade)); }
.front__pane { fill: var(--hq-plan-pane); }
.front__bay--lit .front__glass { fill: var(--hq-plan-lamp); }
.front__beam { fill: var(--hq-plan-lit); opacity: 0.6; }
.front__inside { fill: var(--hq-plan-wall); opacity: 0.62; }
.front__door { fill: var(--hq-plan-wood-side); }
.front__shine { fill: var(--hq-sign-paper); opacity: 0.16; }
.front__mullion { fill: none; stroke: var(--hq-plan-wall); stroke-width: 1; }
.front__post { fill: none; stroke: var(--hq-plan-wood); stroke-width: 3; }
.front__step { fill: var(--hq-plan-soft); }
.front__trunk { fill: none; stroke: var(--hq-plan-wood-side); stroke-width: 2.6; stroke-linecap: round; }
.front__leaf { fill: var(--hq-plan-plant); }
.front__leaf--lit { fill: color-mix(in srgb, var(--hq-plan-plant) 70%, var(--hq-plan-lit)); }
</style>
