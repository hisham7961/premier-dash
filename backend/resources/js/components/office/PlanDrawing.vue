<script setup>
/*
 * One floor of an office from above, as an architect draws it: its outline, rooms, walls and furniture, out of
 * the same reading of the layout the model is built from (`office/plan.js`). One unit is one metre. Whoever is
 * in it, the names of the rooms and what can be pressed are laid over it by the page.
 */
import { computed, useId } from 'vue';
import { lifted, standingOn } from '../../office/standing.js';

const props = defineProps({
    /** A floor of `readPlan`. */
    floor: { type: Object, required: true },
    /** The places of this floor where somebody can sit, each with a chair. */
    seats: { type: Array, default: () => [] },
    /** The number of a chosen room. */
    chosen: { type: String, default: null },
    /** Rooms that are told apart by an outline, as those that differ from another plan. */
    marked: { type: Set, default: () => new Set() },
    /** Seats somebody works at now: the lamp of the desk is lit there, as in the model. */
    lit: { type: Set, default: () => new Set() },
    /** Rooms a meeting is held in now. */
    held: { type: Set, default: () => new Set() },
    rim: { type: Number, default: 0.7 },
    /** The floor is laid down by the page (`LAID` of `office/standing.js`): walls and furniture stand on it as high as they are. */
    standing: { type: Boolean, default: false },
});
const mark = useId();

const points = (outline) => outline.map(({ x, z }) => `${x},${z}`).join(' ');
const FLAT = new Set(['picture', 'relief', 'swatches', 'plan_board', 'dark_screens', 'wall_screen', 'wall_lamp', 'curtain', 'display', 'review_wall']);
const SOFT = new Set(['sofa', 'armchair']);
const ROUND = new Set(['table_round_4', 'table_round_6', 'table_oval_10', 'table_oval_14', 'low_table_round']);
const shapeOf = ({ kind }) => {
    if (kind.startsWith('plant_')) return 'plant';
    if (kind.startsWith('rug')) return 'rug';
    if (kind === 'planter' || kind === 'green_wall') return 'green';
    if (SOFT.has(kind)) return 'soft';
    if (ROUND.has(kind)) return 'round';
    if (FLAT.has(kind)) return 'flat';

    return ['lift', 'entrance', 'floor_lamp'].includes(kind) ? kind : kind.includes('desk') ? 'desk' : 'wood';
};
/** What lies on the floor is drawn first. */
const pieces = computed(() => props.floor.pieces.map((one) => ({ ...one, shape: shapeOf(one) })).sort((a, b) => Number(b.shape === 'rug') - Number(a.shape === 'rug')));
const box = computed(() => [-props.rim, -props.rim, props.floor.width + 2 * props.rim, props.floor.depth + 2 * props.rim].join(' '));
const isLit = ({ id }) => [...props.lit].some((seat) => seat.startsWith(`${id}:`));
/** Rooms somebody works in now are the brighter ones, as in the model; it is told by who works at a desk of theirs and by nothing else. */
const bright = computed(() => new Set(props.floor.pieces.filter(isLit).map(({ room }) => room)));
const bodies = computed(() => (props.standing ? standingOn(props.floor, props.seats) : []));
const path = (list) => `M${list.map(([x, z]) => `${Math.round(x * 100) / 100} ${Math.round(z * 100) / 100}`).join('L')}Z`;
const slab = computed(() => path(props.floor.outline.map(({ x, z }) => lifted([x, z], -0.55))));
const between = computed(() => { const [a, b] = [props.floor.outline.map(({ x, z }) => [x, z]), props.floor.outline.map(({ x, z }) => lifted([x, z], -0.55))]; return a.map((p, n) => path([p, a[(n + 1) % a.length], b[(n + 1) % b.length], b[n]])).join(''); });
const rugs = computed(() => pieces.value.filter(({ shape }) => shape === 'rug'));
</script>

<template>
  <svg class="plan" :class="{ 'plan--standing': standing }" :viewBox="box" aria-hidden="true" focusable="false">
    <defs>
      <pattern :id="`${mark}-boards`" width="2.6" height="0.64" patternUnits="userSpaceOnUse"><path class="plan__boards" d="M0 0H2.6M0 .32H2.6M.7 0V.32M2 .32V.64" /></pattern>
      <!-- By day the light comes in from the left and the back, and in every room it falls off from there. -->
      <linearGradient :id="`${mark}-light`" x1="0" y1="0" x2="1" y2="1"><stop offset="0" class="plan__lightA" /><stop offset="1" class="plan__lightB" /></linearGradient>
      <radialGradient :id="`${mark}-lamp`"><stop offset="0" class="plan__lampA" /><stop offset="1" class="plan__lampB" /></radialGradient>
    </defs>
    <polygon class="plan__shade" :points="points(floor.outline)" :transform="standing ? 'translate(-.1 2.1)' : 'translate(.2 .42)'" />
    <template v-if="standing"><path class="plan__slab" :d="between" /><path class="plan__slab" :d="slab" /></template>
    <polygon class="plan__floor" :points="points(floor.outline)" />
    <polygon class="plan__wooden" :points="points(floor.outline)" :fill="`url(#${mark}-boards)`" />
    <template v-for="room in floor.rooms" :key="room.id">
      <polygon class="plan__room" :class="[`plan__room--${room.kind}`, { 'plan__room--held': held.has(room.id), 'plan__room--bright': bright.has(room.id), 'plan__room--marked': marked.has(room.id), 'plan__room--chosen': room.id === chosen }]" :points="points(room.outline)" />
      <polygon class="plan__light" :points="points(room.outline)" :fill="`url(#${mark}-light)`" />
    </template>
    <template v-if="standing">
      <g v-for="one in rugs" :key="one.id" class="plan__rug" :transform="`translate(${one.x} ${one.z}) rotate(${-one.turn})`"><rect :x="-one.w / 2" :y="-one.d / 2" :width="one.w" :height="one.d" rx="0.1" /></g>
      <g v-for="one in bodies" :key="one.key" :class="`body body--${one.look}`">
        <template v-if="one.look === 'plant'"><circle v-for="([x, z], n) in one.top" :key="n" :cx="x" :cy="z" :r="n === 0 ? one.size * 0.6 : one.size * (1.25 - n * 0.22)" :class="`body__leaf${n}`" /></template>
        <template v-else-if="one.look === 'lamp'"><circle :cx="one.top[1][0]" :cy="one.top[1][1]" r="1.1" :fill="`url(#${mark}-lamp)`" /><circle :cx="one.top[1][0]" :cy="one.top[1][1]" r="0.2" class="body__bulb" /></template>
        <template v-else>
          <path class="body__side" :d="path(one.side)" /><path class="body__top" :d="path(one.top)" />
          <template v-if="one.look === 'desk'">
            <circle v-if="isLit({ id: one.key })" :cx="one.x" :cy="one.z" r="1.7" :fill="`url(#${mark}-lamp)`" />
            <rect class="body__screen" :class="{ 'body__screen--lit': isLit({ id: one.key }) }" x="-0.32" y="0.02" width="0.64" height="0.12" rx="0.03" :transform="`translate(${lifted([one.x, one.z], one.high).join(' ')}) rotate(${-one.turn})`" />
          </template>
        </template>
      </g>
    </template>
    <template v-else>
    <g class="plan__things">
    <g v-for="chair in seats" :key="chair.id" :transform="`translate(${chair.x} ${chair.z}) rotate(${-chair.turn})`"><rect class="plan__chair" x="-0.24" y="-0.24" width="0.48" height="0.46" rx="0.14" /></g>
    <g v-for="one in pieces" :key="one.id" :transform="`translate(${one.x} ${one.z}) rotate(${-one.turn})`" :class="`plan__${one.shape}`">
      <template v-if="one.shape === 'plant'">
        <circle :r="one.w * 0.66" /><circle class="plan__crown" :r="one.w * 0.44" cx="-0.05" cy="-0.06" /><path d="M0 0L.3-.12M0 0L-.28-.16M0 0L.06.33M0 0L-.2.24M0 0L.02-.34" />
      </template>
      <ellipse v-else-if="one.shape === 'round'" :rx="one.w / 2" :ry="one.d / 2" />
      <template v-else-if="one.shape === 'floor_lamp'"><circle class="plan__halo" r="1.3" :fill="`url(#${mark}-lamp)`" /><circle r="0.2" /></template>
      <template v-else-if="one.shape === 'lift'"><rect :x="-one.w / 2" :y="-one.d / 2" :width="one.w" :height="one.d" /><path :d="`M${-one.w / 2} ${-one.d / 2}L${one.w / 2} ${one.d / 2}M${one.w / 2} ${-one.d / 2}L${-one.w / 2} ${one.d / 2}`" /></template>
      <template v-else-if="one.shape !== 'entrance'">
        <rect :x="-one.w / 2" :y="-one.d / 2" :width="one.w" :height="one.d" :rx="one.shape === 'soft' ? 0.18 : one.shape === 'rug' ? 0.1 : 0.05" />
        <rect v-if="one.shape === 'soft'" class="plan__cushion" :x="-one.w / 2 + 0.12" :y="-one.d / 2 + 0.24" :width="one.w - 0.24" :height="one.d - 0.32" rx="0.1" />
        <template v-if="one.shape === 'desk'"><circle v-if="isLit(one)" class="plan__halo" r="1.7" :fill="`url(#${mark}-lamp)`" /><rect class="plan__screen" :class="{ 'plan__screen--lit': isLit(one) }" x="-0.32" y="0.06" width="0.64" height="0.09" rx="0.03" /></template>
      </template>
    </g>
    </g>
    <line v-for="wall in [...floor.walls, ...floor.slants]" :key="wall.id" class="plan__wall" :class="`plan__wall--${wall.kind}`" :x1="wall.x1" :y1="wall.z1" :x2="wall.x2" :y2="wall.z2" />
    </template>
  </svg>
</template>

<style scoped>
.plan { display: block; width: 100%; height: auto; overflow: visible; }
.plan__shade { fill: var(--hq-plan-shade); opacity: 0.34; filter: blur(0.35px); }
.plan__slab { fill: var(--hq-plan-slab); stroke: var(--hq-plan-slab); stroke-width: 0.05; }
.plan__floor { fill: var(--hq-plan-floor); }
.plan__wooden { opacity: 0.6; }
.plan__boards { fill: none; stroke: var(--hq-plan-board); stroke-width: 0.022; }
.plan__room { fill: var(--hq-plan-room); }
.plan__room--meeting, .plan__room--board { fill: var(--hq-plan-meet); }
.plan__room--reception, .plan__room--lounge { fill: var(--hq-plan-rest); }
.plan__room--bright { fill: var(--hq-plan-lit); }
.plan__room--held { fill: var(--hq-plan-held); }
.plan__room--marked { stroke: var(--hq-chosen); stroke-width: 0.16; stroke-dasharray: 0.5 0.26; }
.plan__room--chosen { stroke-dasharray: none; stroke: var(--hq-chosen); stroke-width: 0.2; }
.plan__light { pointer-events: none; }
.plan__lightA { stop-color: #fff; stop-opacity: 0.42; }
.plan__lightB { stop-color: #5b3a1c; stop-opacity: 0.10; }
.plan__lampA { stop-color: var(--hq-plan-lamp); stop-opacity: 0.62; }
.plan__lampB { stop-color: var(--hq-plan-lamp); stop-opacity: 0; }
/* What stands on the floor throws one soft shade together, away from the light. */
.plan__things { filter: drop-shadow(0.06px 0.1px 0.09px rgb(45 26 10 / 0.42)); }
.plan__chair { fill: var(--hq-plan-chair); }
.plan__rug rect { fill: var(--hq-plan-rug); stroke: var(--hq-plan-line); stroke-width: 0.03; }
.plan__desk rect, .plan__wood rect, .plan__round ellipse { fill: var(--hq-plan-wood); stroke: var(--hq-plan-wood-lit); stroke-width: 0.035; }
.plan__flat rect { fill: var(--hq-brass); }
.plan__green rect { fill: var(--hq-plan-plant); }
.plan__soft rect { fill: var(--hq-plan-soft); stroke: var(--hq-plan-line); stroke-width: 0.04; }
.plan__soft .plan__cushion { fill: var(--hq-plan-room); stroke: none; }
.plan__plant circle { fill: var(--hq-plan-leaf); }
.plan__plant .plan__crown { fill: var(--hq-plan-plant); }
.plan__plant path { fill: none; stroke: var(--hq-plan-leaf); stroke-width: 0.045; stroke-linecap: round; }
.plan__floor_lamp circle:not(.plan__halo) { fill: var(--hq-plan-lamp); }
.plan__lift rect, .plan__lift path { fill: none; stroke: var(--hq-plan-line); stroke-width: 0.05; }
.plan__desk .plan__screen { fill: var(--hq-plan-chair); stroke: none; }
.plan__desk .plan__screen--lit { fill: var(--hq-plan-lamp); }
.plan__wall { stroke: var(--hq-plan-wall); stroke-width: 0.13; stroke-linecap: square; }
.plan__wall--glass { stroke: var(--hq-plan-glass); stroke-width: 0.055; stroke-linecap: butt; }
.plan__wall--half { stroke-width: 0.08; }

/* Laid down: each thing has a side in the shade and a top in the light. */
.body__side { fill: var(--hq-plan-wood-side); }
.body__top { fill: var(--hq-plan-wood); }
.body--wall .body__side { fill: var(--hq-plan-wall-side); }
.body--wall .body__top { fill: var(--hq-plan-wall-top); }
.body--pane .body__side { fill: var(--hq-plan-pane); opacity: 0.4; }
.body--pane .body__top { fill: var(--hq-plan-glass); }
.body--desk .body__top { fill: var(--hq-plan-wood-lit); }
.body--chair .body__side, .body--chair .body__top { fill: var(--hq-plan-chair); }
.body--chair .body__top { stroke: rgb(255 255 255 / 0.18); stroke-width: 0.04; }
.body--soft .body__side { fill: var(--hq-plan-line); }
.body--soft .body__top { fill: var(--hq-plan-soft); }
.body--green .body__side { fill: var(--hq-plan-leaf); }
.body--green .body__top { fill: var(--hq-plan-plant); }
.body--lift .body__side { fill: var(--hq-plan-pane); opacity: 0.55; }
.body--lift .body__top { fill: none; stroke: var(--hq-plan-glass); stroke-width: 0.08; }
.body__leaf0 { fill: rgb(30 18 8 / 0.28); }
.body__leaf1 { fill: var(--hq-plan-leaf); }
.body__leaf2, .body__leaf3 { fill: var(--hq-plan-plant); }
.body__leaf3 { filter: brightness(1.12); }
.body__bulb, .body__screen--lit { fill: var(--hq-plan-lamp); }
.body__screen:not(.body__screen--lit) { fill: var(--hq-plan-chair); }
</style>
