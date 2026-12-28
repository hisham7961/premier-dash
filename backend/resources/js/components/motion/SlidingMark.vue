<script setup>
/*
 * The mark under what was chosen, which slides to what is chosen now. It stands in the row of the choices, behind
 * them, and finds the chosen one by its attribute, so that it goes under tabs, a dock and a menu alike.
 *
 *     <div class="tabs"><SlidingMark :at="chosen" /><button v-for=… :aria-selected="…">…</button></div>
 *
 * The row needs `position: relative`; the choices stand over the mark by `position: relative` of their own.
 */
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { move } from '../../lib/motion.js';

const props = defineProps({
    /** Whatever changes when the choice does. */
    at: { type: [String, Number, Boolean, Object], default: null },
    /** How the chosen one is found in the row. */
    chosen: { type: String, default: '[aria-selected="true"], [aria-pressed="true"], [aria-current="page"], [aria-current="true"]' },
});

const mark = ref(null);
const place = ref(null);
let watching = null;

function put(isMoving) {
    const row = mark.value?.parentElement;
    const found = row?.querySelector?.(props.chosen);
    const was = place.value;
    place.value = found ? { left: found.offsetLeft, top: found.offsetTop, width: found.offsetWidth, height: found.offsetHeight } : null;
    if (!isMoving || !was || !place.value || !place.value.width || !place.value.height) return;
    const is = place.value;
    move(mark.value, [
        { transform: `translate(${was.left - is.left}px, ${was.top - is.top}px) scale(${was.width / is.width}, ${was.height / is.height})`, transformOrigin: '0 0' },
        { transform: 'none', transformOrigin: '0 0' },
    ]);
}

onMounted(() => {
    put(false);
    if (typeof ResizeObserver === 'undefined' || !mark.value?.parentElement) return;
    watching = new ResizeObserver(() => put(false));
    watching.observe(mark.value.parentElement);
});
onBeforeUnmount(() => watching?.disconnect());
watch(() => props.at, () => nextTick(() => put(true)));
</script>

<template>
  <span ref="mark" class="mark" aria-hidden="true" :hidden="place === null" :style="place ? { inlineSize: `${place.width}px`, blockSize: `${place.height}px`, translate: `${place.left}px ${place.top}px` } : null" />
</template>

<style scoped>
/* `translate` places it and `transform` moves it, so that the one never undoes the other. The corner is the row's own. */
.mark { position: absolute; inset-block-start: 0; inset-inline-start: 0; direction: ltr; border-radius: inherit; background: var(--bone); pointer-events: none; }
</style>
