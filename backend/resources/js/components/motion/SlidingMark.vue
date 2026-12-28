<script setup>
/*
 * The mark under what was chosen, which slides to what is chosen now. It stands in the row of the choices, behind
 * them, and finds the chosen one by its attribute, so that it goes under tabs, a dock and a menu alike.
 *
 *     <div class="tabs"><SlidingMark :at="chosen" /><button v-for=… :aria-selected="…">…</button></div>
 *
 * The row needs `position: relative`; the choices stand over the mark by `position: relative` of their own. A row that
 * paints its chosen one itself until the mark is measured takes `useSlidingMark()`, which this is made of.
 */
import { computed, ref } from 'vue';
import { useSlidingMark } from '../../composables/useSlidingMark.js';

const props = defineProps({
    /** Whatever changes when the choice does. */
    at: { type: [String, Number, Boolean, Object], default: null },
    /** How the chosen one is found in the row. */
    chosen: { type: String, default: '[aria-selected="true"], [aria-pressed="true"], [aria-current="page"], [aria-current="true"]' },
});

const mark = ref(null);
const { place, ready } = useSlidingMark(computed(() => mark.value?.parentElement ?? null), mark, () => props.at, props.chosen);
</script>

<template>
  <span v-show="ready" ref="mark" class="mark" aria-hidden="true" :style="place" />
</template>

<style scoped>
/* The corner is the row's own. */
.mark { position: absolute; transform-origin: 0 0; border-radius: inherit; background: var(--bone); pointer-events: none; }
</style>
