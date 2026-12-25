<script setup>
/*
 * One floor of an office from above, as an architect draws it: its outline, rooms, walls and furniture, out of
 * the same reading of the layout the model is built from (`office/plan.js`). One unit is one metre. Whoever is
 * in it, the names of the rooms and what can be pressed are laid over it by the page.
 */
import { computed } from 'vue';

const props = defineProps({
    /** A floor of `readPlan`. */
    floor: { type: Object, required: true },
    /** The places of this floor where somebody can sit, each with a chair. */
    seats: { type: Array, default: () => [] },
    /** The number of a chosen room. */
    chosen: { type: String, default: null },
    /** Seats somebody works at now: the lamp of the desk is lit there, as in the model. */
    lit: { type: Set, default: () => new Set() },
    /** Rooms a meeting is held in now. */
    held: { type: Set, default: () => new Set() },
    rim: { type: Number, default: 0.7 },
});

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
</script>

<template>
  <svg class="plan" :viewBox="box" aria-hidden="true" focusable="false">
    <polygon class="plan__shade" :points="points(floor.outline)" transform="translate(0.12 0.28)" />
    <polygon class="plan__floor" :points="points(floor.outline)" />
    <polygon v-for="room in floor.rooms" :key="room.id" class="plan__room" :class="[`plan__room--${room.kind}`, { 'plan__room--held': held.has(room.id), 'plan__room--chosen': room.id === chosen }]" :points="points(room.outline)" />
    <g v-for="chair in seats" :key="chair.id" :transform="`translate(${chair.x} ${chair.z}) rotate(${-chair.turn})`"><rect class="plan__chair" x="-0.24" y="-0.24" width="0.48" height="0.46" rx="0.14" /></g>
    <g v-for="one in pieces" :key="one.id" :transform="`translate(${one.x} ${one.z}) rotate(${-one.turn})`" :class="`plan__${one.shape}`">
      <template v-if="one.shape === 'plant'">
        <circle :r="one.w * 0.62" /><path d="M0 0L.3-.12M0 0L-.28-.16M0 0L.06.33M0 0L-.2.24M0 0L.02-.34" />
      </template>
      <ellipse v-else-if="one.shape === 'round'" :rx="one.w / 2" :ry="one.d / 2" />
      <circle v-else-if="one.shape === 'floor_lamp'" r="0.2" />
      <template v-else-if="one.shape === 'lift'"><rect :x="-one.w / 2" :y="-one.d / 2" :width="one.w" :height="one.d" /><path :d="`M${-one.w / 2} ${-one.d / 2}L${one.w / 2} ${one.d / 2}M${one.w / 2} ${-one.d / 2}L${-one.w / 2} ${one.d / 2}`" /></template>
      <template v-else-if="one.shape !== 'entrance'">
        <rect :x="-one.w / 2" :y="-one.d / 2" :width="one.w" :height="one.d" :rx="one.shape === 'soft' ? 0.18 : one.shape === 'rug' ? 0.1 : 0.05" />
        <rect v-if="one.shape === 'soft'" class="plan__cushion" :x="-one.w / 2 + 0.12" :y="-one.d / 2 + 0.24" :width="one.w - 0.24" :height="one.d - 0.32" rx="0.1" />
        <template v-if="one.shape === 'desk'"><circle v-if="isLit(one)" class="plan__glow" r="0.95" /><rect class="plan__screen" :class="{ 'plan__screen--lit': isLit(one) }" x="-0.32" y="0.06" width="0.64" height="0.09" rx="0.03" /></template>
      </template>
    </g>
    <line v-for="wall in [...floor.walls, ...floor.slants]" :key="wall.id" class="plan__wall" :class="`plan__wall--${wall.kind}`" :x1="wall.x1" :y1="wall.z1" :x2="wall.x2" :y2="wall.z2" />
  </svg>
</template>

<style scoped>
.plan { display: block; width: 100%; height: auto; }
.plan__shade { fill: var(--hq-plan-shade); }
.plan__floor { fill: var(--hq-plan-floor); stroke: var(--hq-plan-wall); stroke-width: 0.16; stroke-linejoin: round; }
.plan__room { fill: var(--hq-plan-room); }
.plan__room--meeting, .plan__room--board { fill: var(--hq-plan-meet); }
.plan__room--reception, .plan__room--lounge { fill: var(--hq-plan-rest); }
.plan__room--held { fill: var(--hq-plan-held); }
.plan__room--chosen { fill: var(--hq-tint); stroke: var(--hq-teal); stroke-width: 0.14; }
.plan__chair { fill: var(--hq-plan-chair); }
.plan__rug rect { fill: var(--hq-plan-rug); stroke: var(--hq-plan-line); stroke-width: 0.03; }
.plan__desk rect, .plan__wood rect, .plan__round ellipse { fill: var(--hq-plan-wood); }
.plan__flat rect { fill: var(--hq-brass); }
.plan__green rect { fill: var(--hq-plan-plant); }
.plan__soft rect { fill: var(--hq-plan-soft); stroke: var(--hq-plan-line); stroke-width: 0.04; }
.plan__soft .plan__cushion { fill: var(--hq-plan-room); stroke: none; }
.plan__plant circle { fill: var(--hq-plan-plant); }
.plan__plant path { fill: none; stroke: var(--hq-plan-leaf); stroke-width: 0.06; stroke-linecap: round; }
.plan__floor_lamp circle { fill: var(--hq-plan-lamp); }
.plan__lift rect, .plan__lift path { fill: none; stroke: var(--hq-plan-line); stroke-width: 0.05; }
.plan__desk .plan__screen { fill: var(--hq-plan-line); }
.plan__desk .plan__screen--lit { fill: var(--hq-plan-lamp); }
.plan__glow { fill: var(--hq-plan-lamp); opacity: 0.28; }
.plan__wall { stroke: var(--hq-plan-wall); stroke-width: 0.15; stroke-linecap: square; }
.plan__wall--glass { stroke: var(--hq-plan-glass); stroke-width: 0.07; stroke-linecap: butt; }
.plan__wall--half { stroke-width: 0.1; }
</style>
