<script setup>
/*
 * How far something is, as one bar of the drawings (`components/charts`): solid is what happened, and it goes from where it
 * stood to where it stands now. Like every bar it begins where reading begins and is lit at its head. Where nobody knows how far it
 * is (`percent` null) all of the way is hatched and no figure is read out; nought has no length.
 */
import { computed, ref, watch } from 'vue';
import { progressWidth } from '../lib/format.js';
import { goesFrom } from '../lib/motion.js';

const props = defineProps({
    percent: { type: [String, Number, null], default: '0' },
    tone: { type: String, default: 'brand' },
    label: { type: String, default: null },
    height: { type: Number, default: 10 },
});

const fill = ref(null);
const isUnknown = computed(() => props.percent === null || props.percent === '');
const width = computed(() => progressWidth(props.percent));

watch(width, (now, before) => {
    const stretch = (length) => ({ at: 0, length: length / 100 });
    const way = fill.value && getComputedStyle(fill.value).direction === 'rtl' ? -1 : 1;
    goesFrom(fill.value, stretch(before), stretch(now), { axis: 'x', way });
}, { flush: 'post' });
</script>

<template>
    <div
        class="bar"
        :class="{ 'bar--unknown': isUnknown }"
        :style="{ blockSize: `${height}px` }"
        role="progressbar"
        :aria-valuenow="isUnknown ? undefined : width"
        aria-valuemin="0"
        aria-valuemax="100"
        :aria-label="label ?? undefined"
    >
        <div v-show="width > 0" ref="fill" class="bar__fill" :class="`bar__fill--${tone}`" :style="{ inlineSize: `max(${height}px, ${width}%)` }" />
    </div>
</template>

<style scoped>
.bar {
    inline-size: 100%;
    overflow: hidden;
    background: var(--up);
    border-radius: var(--corner-pill);
}
.bar__fill {
    block-size: 100%;
    border-start-end-radius: var(--corner-pill);
    border-end-end-radius: var(--corner-pill);
}
.bar--unknown { background: repeating-linear-gradient(135deg, var(--hatch) 0 1.6px, transparent 1.6px 6.5px); }
/* How far is a measure and stands in chalk; where it is good, near its end or beyond it, in the hue of that, lit at its head as every bar is. */
.bar__fill--brand { background: var(--bone); }
.bar__fill--positive { --one: var(--teal-deep); --two: var(--teal-hue); --three: var(--teal-lit); }
.bar__fill--warning { --one: var(--amber-deep); --two: var(--amber-hue); --three: var(--amber-lit); }
.bar__fill--danger { --one: var(--coral-deep); --two: var(--coral-hue); --three: var(--coral-lit); }
.bar__fill:not(.bar__fill--brand) { background: linear-gradient(90deg, var(--one), var(--two) 55%, var(--three)); }
.bar__fill:not(.bar__fill--brand):dir(rtl) { background: linear-gradient(270deg, var(--one), var(--two) 55%, var(--three)); }
</style>
