<script setup>
/*
 * An office as its door on the corridor of the center: it stands open with the light on while the office works, shut
 * while it is off, barred while it rests or is stopped, and is drawn as a plan where none was opened yet. An office of
 * a group has two leaves. What it says is said in words beside it.
 */
import { computed } from 'vue';

const props = defineProps({
    state: { type: String, default: null },
    /** Two leaves: the office of a group. */
    isDouble: Boolean,
});

const MATTER = { on: 'sky', paused: 'amber', stopped: 'coral' };
const isOpen = computed(() => props.state === 'on');
const isBarred = computed(() => ['paused', 'stopped'].includes(props.state));
</script>

<template>
  <svg class="door" :class="[`door--${isOpen ? 'open' : isBarred ? 'barred' : state === 'none' ? 'planned' : 'shut'}`, MATTER[state] ? `hue-${MATTER[state]}` : null]" viewBox="0 0 120 120" aria-hidden="true">
    <path class="door__frame" d="M22 108V28A14 14 0 0 1 36 14H84A14 14 0 0 1 98 28V108Z" />
    <template v-if="isOpen">
      <path class="door__light" d="M22 108H98L116 120H4Z" />
      <path class="door__leaf" d="M22 28A14 14 0 0 1 24 21L46 32V120L22 108Z" />
      <path v-if="isDouble" class="door__leaf" d="M98 28A14 14 0 0 0 96 21L74 32V120L98 108Z" />
      <circle class="door__knob" cx="40" cy="76" r="3" /><circle v-if="isDouble" class="door__knob" cx="80" cy="76" r="3" />
    </template>
    <template v-else>
      <path v-if="isDouble" class="door__gap" d="M60 14V108" />
      <circle class="door__knob" :cx="isDouble ? 50 : 84" cy="66" r="3" /><circle v-if="isDouble" class="door__knob" cx="70" cy="66" r="3" />
      <path v-if="isBarred" class="door__bar" d="M10 46H110" />
    </template>
    <path v-if="!isOpen" class="door__floor" d="M4 108H116" />
  </svg>
</template>

<style scoped>
.door { display: block; inline-size: 100%; block-size: auto; overflow: visible; }
.door__frame { fill: var(--up); }
.door__floor { stroke: var(--line-strong, var(--line)); stroke-width: 2; stroke-linecap: round; }
.door__knob { fill: var(--text-3); }
.door__gap { stroke: var(--line); stroke-width: 2; }
.door--open .door__frame { fill: var(--hue); }
.door--open .door__light { fill: var(--hue); opacity: 0.28; }
.door--open .door__leaf { fill: var(--hue-deep); }
.door--open .door__knob { fill: var(--hue-lit); }
.door--barred .door__bar { stroke: var(--hue); stroke-width: 12; stroke-linecap: round; }
.door--planned :is(.door__frame, .door__floor) { fill: none; stroke: var(--text-3); stroke-width: 1.5; stroke-dasharray: 4 3; vector-effect: non-scaling-stroke; }
</style>
