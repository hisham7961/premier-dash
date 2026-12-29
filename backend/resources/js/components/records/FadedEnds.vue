<script setup>
/*
 * A list that scrolls by itself, and fades at an end it goes on behind, so that no name is cut across its letters.
 *
 *     <FadedEnds as="nav" ref="rail" class="rail"> the list </FadedEnds>      rail.value.$el is the element that scrolls
 */
import { onBeforeUnmount, onMounted, onUpdated, ref } from 'vue';

defineProps({ as: { type: String, default: 'div' } });
defineSlots();

const host = ref(null);
const goesOn = ref(false);
const began = ref(false);
function weigh() {
    const list = host.value;
    if (!list) return;
    goesOn.value = list.scrollTop + list.clientHeight < list.scrollHeight - 4;
    began.value = list.scrollTop > 4;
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
  <component :is="as" ref="host" class="ends" :class="{ 'ends--more': goesOn, 'ends--before': began }" @scroll.passive="weigh"><slot /></component>
</template>

<style scoped>
.ends { overflow-y: auto; }
.ends--more { mask-image: linear-gradient(var(--text) calc(100% - var(--space-8)), transparent); }
.ends--before { mask-image: linear-gradient(transparent, var(--text) var(--space-7)); }
.ends--more.ends--before { mask-image: linear-gradient(transparent, var(--text) var(--space-7), var(--text) calc(100% - var(--space-8)), transparent); }
</style>
