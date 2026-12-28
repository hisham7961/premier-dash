<script setup>
import { computed } from 'vue';
import { progressWidth } from '../lib/format.js';

const props = defineProps({
    percent: { type: [String, Number], default: '0' },
    tone: { type: String, default: 'brand' },
    label: { type: String, default: null },
    height: { type: Number, default: 10 },
});

/*
 * Progress never mirrors in RTL: a bar that fills from the right would read as emptying to
 * an Arabic reader used to charts, and the design system pins it deliberately.
 */
const width = computed(() => progressWidth(props.percent));
</script>

<template>
    <div
        class="bar"
        :style="{ height: `${height}px` }"
        role="progressbar"
        :aria-valuenow="width"
        aria-valuemin="0"
        aria-valuemax="100"
        :aria-label="label ?? undefined"
    >
        <div class="bar__fill" :class="`bar__fill--${tone}`" :style="{ transform: `translateX(${width - 100}%)` }" />
    </div>
</template>

<style scoped>
/*
 * `direction: ltr` on purpose: a meter does not mirror. `DESIGN_SYSTEM.md` §6 puts progress
 * direction with the logos, the charts and the numerals, and this is the component the
 * sentence is about. The inline bars behind a ranking row — `RankingPanel`, `BarList` — are
 * a different shape and do mirror; the note in `RankingPanel` says why.
 */
.bar {
    width: 100%;
    background: var(--up);
    border-radius: var(--corner-pill);
    overflow: hidden;
    direction: ltr;
}
.bar__fill {
    height: 100%;
    border-radius: var(--corner-pill);
    transition: transform var(--time-slow) var(--spring);
}
.bar__fill--brand { background: var(--bone); }
.bar__fill--positive { background: var(--positive); }
.bar__fill--warning { background: var(--warning); }
.bar__fill--danger { background: var(--danger); }
</style>
