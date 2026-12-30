<script setup>
/*
 * A list that scrolls by itself, and fades at an end it goes on behind, so that no name is cut across its letters.
 *
 * `along` is a row that scrolls sideways.
 *
 *     <FadedEnds as="nav" ref="rail" class="rail"> the list </FadedEnds>      rail.value.$el is the element that scrolls
 */
import { onBeforeUnmount, onMounted, onUpdated, ref } from 'vue';

const props = defineProps({ as: { type: String, default: 'div' }, along: Boolean });
defineSlots();

const host = ref(null);
const goesOn = ref(false);
const began = ref(false);
function weigh() {
    const list = host.value;
    if (!list) return;
    // Read from right to left the way along a row is counted under nought.
    const [gone, all, seen] = props.along ? [Math.abs(list.scrollLeft), list.scrollWidth, list.clientWidth] : [list.scrollTop, list.scrollHeight, list.clientHeight];
    goesOn.value = gone + seen < all - 4;
    began.value = gone > 4;
}
let sized = null;
onMounted(() => {
    weigh();
    if (typeof ResizeObserver !== 'undefined') { sized = new ResizeObserver(weigh); sized.observe(host.value); }
});
onUpdated(weigh);
onBeforeUnmount(() => sized?.disconnect());
</script>

<template>
  <component :is="as" ref="host" class="ends" :class="{ 'ends--more': goesOn, 'ends--before': began, 'ends--along': along }" @scroll.passive="weigh"><slot /></component>
</template>

<style scoped>
.ends { overflow-y: auto; }
.ends--along { --way: 90deg; overflow: auto hidden; scrollbar-width: none; }
.ends--along:dir(rtl) { --way: 270deg; }
.ends--more { mask-image: linear-gradient(var(--way, 180deg), var(--text) calc(100% - var(--space-8)), transparent); }
.ends--before { mask-image: linear-gradient(var(--way, 180deg), transparent, var(--text) var(--space-7)); }
.ends--more.ends--before { mask-image: linear-gradient(var(--way, 180deg), transparent, var(--text) var(--space-7), var(--text) calc(100% - var(--space-8)), transparent); }
</style>
