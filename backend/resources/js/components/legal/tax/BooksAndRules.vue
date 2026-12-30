<script setup>
/*
 * One tax seen twice on one scale: what the books recorded of it stands solid, what the approved rules come to is hatched, because nobody
 * charged it. What the shorter one lacks to the longer is an open outline with the difference in it, or under both where it is narrow.
 *
 *     <BooksAndRules :rows="[{ key, name, metric, open }]" :gap="{ label, metric }" :led="metric" />
 *
 * A figure that is not known has a hatched stub without a size, and its word, or the words of the row (`said`).
 */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import { isAvailable } from '../../../lib/metric.js';
import Stretch from '../../marks/Stretch.vue';

const props = defineProps({
    rows: { type: Array, required: true },
    gap: { type: Object, default: null },
    /** The figure the piece leads with: the bar of the same one has its name alone, so that no figure stands twice in one piece. */
    led: { type: Object, default: null },
    hue: { type: String, default: 'sky' },
});

const sizeOf = (metric) => (isAvailable(metric) ? Math.abs(Number(metric.value)) : null);
const most = computed(() => Math.max(...props.rows.map(({ metric }) => sizeOf(metric) ?? 0)) || 1);
const isLed = (metric) => isAvailable(metric) && isAvailable(props.led) && props.led.value === metric.value && props.led.currency === metric.currency;
const drawn = computed(() => props.rows.map((row) => {
    const size = sizeOf(row.metric);

    return { ...row, isLed: isLed(row.metric), isKnown: size !== null, share: size === null ? 0 : (size / most.value) * 100 };
}));
/** The shorter of two known ones, where the difference is large enough to be seen. */
const short = computed(() => {
    const known = drawn.value.filter(({ isKnown }) => isKnown);
    const least = known.toSorted((a, b) => a.share - b.share)[0];

    return known.length > 1 && isAvailable(props.gap?.metric) && least.share < 99 ? least.key : null;
});
</script>

<template>
  <div class="twice" :class="`hue-${hue}`">
    <div v-for="row in drawn" :key="row.key" class="twice__one">
      <p class="twice__head"><span class="twice__name">{{ row.name }}</span><b class="twice__figure" :class="{ 'sr-only': row.isLed }"><template v-if="row.said">{{ row.said }}</template><FigureText v-else :metric="row.metric" /></b></p>
      <div class="twice__track" :style="{ '--share': `${row.share}%` }">
        <Stretch v-if="row.isKnown" class="twice__bar" :look="row.open ? 'open' : 'full'" :hue="hue" />
        <span v-if="row.key === short" class="twice__gap"><template v-if="row.share <= 45"><span>{{ gap.label }}</span> <b :class="{ 'sr-only': isLed(gap.metric) }"><FigureText :metric="gap.metric" /></b></template></span>
        <Stretch v-if="!row.isKnown" class="twice__stub" look="unknown" />
      </div>
    </div>
    <p v-if="gap && !drawn.some(({ key, share }) => key === short && share <= 45)" class="twice__head"><span>{{ gap.label }}</span><b class="twice__figure" :class="{ 'sr-only': isLed(gap.metric) }"><FigureText :metric="gap.metric" /></b></p>
  </div>
</template>

<style scoped>
.twice { display: grid; gap: var(--space-4); min-width: 0; container-type: inline-size; }
.twice__one { display: grid; gap: var(--space-2); min-width: 0; }
.twice__head { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-4); margin: 0; font-size: var(--type-1); color: var(--text-2); }
.twice__figure { font-size: var(--type-3); font-weight: var(--weight-figure); color: var(--text); }
.twice__track { display: flex; gap: var(--space-1); block-size: 60px; }
.twice__bar { flex: none; inline-size: max(8px, var(--share)); block-size: 100%; transition: inline-size var(--time-base) var(--spring); }
.twice__stub { inline-size: 72px; block-size: 100%; opacity: 0.6; }
.twice__gap { display: flex; flex: 1; flex-wrap: wrap; align-items: center; align-content: center; justify-content: center; gap: 0 var(--space-3); min-width: 0; border: 1.5px dashed var(--hatch); border-radius: var(--corner-small); font-size: var(--type-1); color: var(--text-2); }
.twice__gap b { font-weight: var(--weight-figure); color: var(--text); }
@container (max-width: 460px) { .twice__track { block-size: 48px; } .twice__gap { font-size: var(--type-0); } }
</style>
