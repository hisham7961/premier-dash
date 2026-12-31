<script setup>
/*
 * Arches one within the other, for things whose reach is nested, with a bead for each thing at its place along them: whole, or a ring where it is still open.
 * A bead is found by the mouse, a finger or the arrow keys, in the order of time, and called by its own words.
 */
import { computed, useId } from 'vue';

const props = defineProps({
    /** `[{ key, hue, radius }]` */
    arches: { type: Array, required: true },
    /** `[{ one: { id }, key, hue, waits, says, x, y, r }]` in the measure of the drawing. */
    beads: { type: Array, required: true },
    /** The arch that was chosen, by its key; the others step back. */
    chosen: { type: String, default: '' },
    wide: { type: Number, required: true },
    /** What the drawing is of, for whoever hears it. */
    label: { type: String, required: true },
    /** Where the arches stand. */
    foot: { type: Number, required: true },
});
const near = defineModel('near', { type: Number, default: null });
const arch = (radius) => `M ${props.wide / 2 - radius} ${props.foot} A ${radius} ${radius} 0 0 1 ${props.wide / 2 + radius} ${props.foot}`;
const name = useId();
const inOrder = computed(() => [...props.beads].sort((one, other) => one.x - other.x));
const held = computed(() => inOrder.value.findIndex(({ one }) => one.id === near.value));
function go(event) {
    const end = inOrder.value.length - 1;
    const to = { ArrowRight: held.value + 1, ArrowUp: held.value + 1, ArrowLeft: held.value - 1, ArrowDown: held.value - 1, Home: 0, End: end }[event.key];
    if (to === undefined || end < 0 || event.ctrlKey || event.metaKey || event.altKey) return;
    event.preventDefault();
    near.value = inOrder.value[Math.min(end, Math.max(0, to))].one.id;
}
</script>

<template>
  <svg :viewBox="`0 0 ${wide} ${foot + 24}`" role="listbox" :tabindex="beads.length > 0 ? 0 : -1" :aria-label="label" :aria-activedescendant="held < 0 ? null : `${name}-${near}`"
    @keydown="go" @focus="near ??= inOrder.at(-1)?.one.id ?? null" @blur="near = null" :class="{ 'is-pointed': beads.some(({ one }) => one.id === near) }">
    <path v-for="one in arches" :key="one.key" class="arch" :class="[`is-${one.hue}`, { 'is-off': chosen && chosen !== one.key }]" :d="arch(one.radius)" />
    <g v-for="bead in inOrder" :id="`${name}-${bead.one.id}`" :key="bead.one.id" role="option" :aria-label="bead.says" :aria-selected="bead.one.id === near" class="bead" :class="[`is-${bead.hue}`, { 'is-open': bead.waits, 'is-near': bead.one.id === near, 'is-off': chosen && chosen !== bead.key }]" @mouseenter="near = bead.one.id" @click="near = bead.one.id">
      <circle :cx="bead.x" :cy="bead.y" r="17" class="bead__room" /><circle :cx="bead.x" :cy="bead.y" :r="bead.r" class="bead__mark" />
    </g>
  </svg>
</template>

<style scoped>
.is-sky { --dyed: var(--sky-hue); }
.is-teal { --dyed: var(--teal-hue); }
.is-orchid { --dyed: var(--orchid-hue); }
svg { display: block; inline-size: 100%; overflow: visible; border-radius: var(--corner-small); }
svg:focus:not(:focus-visible) { outline: none; }
svg:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: var(--space-2); }
.arch { fill: none; stroke: var(--dyed); stroke-width: 44; stroke-linecap: round; opacity: 0.16; transition: opacity var(--time-quick); }
.arch.is-off { opacity: 0.06; }
.bead { cursor: pointer; transition: opacity var(--time-quick); }
.bead__room { fill: transparent; }
.bead__mark { fill: var(--dyed); }
.bead.is-open .bead__mark { fill: var(--tile); stroke: var(--text); stroke-width: 3; }
.bead.is-off, .is-pointed .bead:not(.is-near) { opacity: 0.3; }
.bead.is-near .bead__mark { stroke: var(--text); stroke-width: 3; }
</style>
