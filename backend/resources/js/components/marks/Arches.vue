<script setup>
/* Arches one within the other, for things whose reach is nested, with a bead for each thing at its place along them: whole, or a ring where it is still open. Whoever cannot see it reads the figures beside it. */
const props = defineProps({
    /** `[{ key, hue, radius }]` */
    arches: { type: Array, required: true },
    /** `[{ one: { id }, key, hue, waits, x, y, r }]` in the measure of the drawing. */
    beads: { type: Array, required: true },
    /** The arch that was chosen, by its key; the others step back. */
    chosen: { type: String, default: '' },
    wide: { type: Number, required: true },
    /** Where the arches stand. */
    foot: { type: Number, required: true },
});
const near = defineModel('near', { type: Number, default: null });
const arch = (radius) => `M ${props.wide / 2 - radius} ${props.foot} A ${radius} ${radius} 0 0 1 ${props.wide / 2 + radius} ${props.foot}`;
</script>

<template>
  <svg :viewBox="`0 0 ${wide} ${foot + 24}`" aria-hidden="true" :class="{ 'is-pointed': beads.some(({ one }) => one.id === near) }">
    <path v-for="one in arches" :key="one.key" class="arch" :class="[`is-${one.hue}`, { 'is-off': chosen && chosen !== one.key }]" :d="arch(one.radius)" />
    <g v-for="bead in beads" :key="bead.one.id" class="bead" :class="[`is-${bead.hue}`, { 'is-open': bead.waits, 'is-near': bead.one.id === near, 'is-off': chosen && chosen !== bead.key }]" @mouseenter="near = bead.one.id" @click="near = bead.one.id">
      <circle :cx="bead.x" :cy="bead.y" r="17" class="bead__room" /><circle :cx="bead.x" :cy="bead.y" :r="bead.r" class="bead__mark" />
    </g>
  </svg>
</template>

<style scoped>
.is-sky { --dyed: var(--sky-hue); }
.is-teal { --dyed: var(--teal-hue); }
.is-orchid { --dyed: var(--orchid-hue); }
svg { display: block; inline-size: 100%; overflow: visible; }
.arch { fill: none; stroke: var(--dyed); stroke-width: 44; stroke-linecap: round; opacity: 0.16; transition: opacity var(--time-quick); }
.arch.is-off { opacity: 0.06; }
.bead { cursor: pointer; transition: opacity var(--time-quick); }
.bead__room { fill: transparent; }
.bead__mark { fill: var(--dyed); }
.bead.is-open .bead__mark { fill: var(--tile); stroke: var(--text); stroke-width: 3; }
.bead.is-off, .is-pointed .bead:not(.is-near) { opacity: 0.3; }
.bead.is-near .bead__mark { stroke: var(--text); stroke-width: 3; }
</style>
