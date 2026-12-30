<script setup>
/*
 * What narrows a register: the other ways of telling the same rows, the lenses the server knows, and the bar of filters.
 * `layout/Register` stands it under its head, or on the head itself where that has nothing to draw.
 */
import FigureText from '../ui/FigureText.vue';

defineProps({
    label: { type: String, required: true },
    /** `[{ key, label, held }]`. */
    lenses: { type: Array, default: () => [] },
    on: { type: String, default: null },
});
defineEmits(['lens']);
</script>

<template>
  <div class="narrow">
    <slot name="views" />
    <div v-if="lenses.length > 0" class="narrow__lenses" role="group" :aria-label="label">
      <button
        v-for="lens in lenses" :key="lens.key" type="button" class="narrow__lens"
        :class="{ 'narrow__lens--on': lens.key === on }" :aria-pressed="lens.key === on"
        @click="$emit('lens', lens.key)"
      >{{ lens.label }}{{ ' ' }}<span v-if="lens.held !== null && lens.held !== undefined" class="narrow__many"><FigureText :value="lens.held" kind="count" /></span></button>
    </div>
    <div v-if="$slots.bar" class="narrow__bar"><slot name="bar" /></div>
  </div>
</template>

<style scoped>
.narrow { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.narrow__lenses { display: flex; flex-wrap: wrap; gap: var(--space-1); min-width: 0; padding: var(--space-1); border-radius: var(--corner-tile); background: var(--control-ground, var(--tile)); }
.narrow__lens { display: inline-flex; align-items: center; gap: var(--space-2); min-height: 40px; padding-inline: var(--space-4); border: 0; border-radius: var(--corner-pill); background: none; color: var(--text-2); font: inherit; font-size: var(--type-1); font-weight: var(--weight-word); cursor: pointer; transition: background-color var(--time-quick) var(--spring), color var(--time-quick) var(--spring); }
.narrow__lens:hover { background: var(--up); color: var(--text); }
.narrow__lens--on, .narrow__lens--on:hover { background: var(--bone); color: var(--on-bone); font-weight: var(--weight-name); }
.narrow__many { font-size: var(--type-0); opacity: 0.8; }
.narrow__bar { flex: 1 1 var(--bar-least, 26rem); min-width: 0; }
@media (max-width: 640px) {
    .narrow__lenses { flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none; max-inline-size: 100%; }
    .narrow__lens { flex: none; }
}
</style>
