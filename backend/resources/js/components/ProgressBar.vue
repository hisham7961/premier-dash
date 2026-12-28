<script setup>
/*
 * How far something is, as one bar of the drawings (`components/charts`): solid is what happened, and it goes from where it
 * stood to where it stands now. Like every bar it begins where reading begins.
 */
import { computed, ref, watch } from 'vue';
import { progressWidth } from '../lib/format.js';
import { goesFrom } from '../lib/motion.js';

const props = defineProps({
    percent: { type: [String, Number], default: '0' },
    tone: { type: String, default: 'brand' },
    label: { type: String, default: null },
    height: { type: Number, default: 10 },
});

const fill = ref(null);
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
        :style="{ blockSize: `${height}px` }"
        role="progressbar"
        :aria-valuenow="width"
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
.bar__fill--brand { background: var(--bone); }
.bar__fill--positive { background: var(--positive); }
.bar__fill--warning { background: var(--warning); }
.bar__fill--danger { background: var(--danger); }
</style>
