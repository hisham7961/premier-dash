<script setup>
/*
 * One place that is empty, over the days: hollow from the day it was first seen to the last, hatched from there to today, for nobody has
 * looked since. Time runs from the left.
 *
 *     <OpenPlace :from="'2026-10-14'" :to="'2026-12-27'" :label :ends="[first, last, today]" />
 */
import { computed } from 'vue';

const props = defineProps({ from: { type: String, required: true }, to: { type: String, required: true }, label: { type: String, required: true }, ends: { type: Array, required: true } });
const place = computed(() => {
    const [first, last, now] = [Date.parse(props.from), Date.parse(props.to), Math.max(Date.now(), Date.parse(props.to))];
    const whole = Math.max(1, now - first);

    return { open: Math.max(4, ((last - first) / whole) * 100), late: now - last > 86_400_000, apart: last > first };
});
/** The last day stands under its own mark, where the two beside it leave it room. */
const isSet = computed(() => place.value.late && place.value.open > 35 && place.value.open < 72);
</script>

<template>
  <figure class="place" role="img" :aria-label="label">
    <div aria-hidden="true"><i :style="{ inlineSize: `${place.open}%` }" /><i v-if="place.late" class="is-late" /></div>
    <figcaption aria-hidden="true"><bdi>{{ ends[0] }}</bdi><bdi v-if="place.apart && isSet" class="place__last" :style="{ left: `${place.open}%` }">{{ ends[1] }}</bdi><bdi v-else-if="place.apart && place.late">{{ ends[1] }}</bdi><bdi>{{ ends[2] }}</bdi></figcaption>
  </figure>
</template>

<style scoped>
.place { direction: ltr; margin: auto 0 0; padding-block-start: var(--space-4); min-width: 0; }
.place div { display: flex; block-size: 84px; border-block-end: 10px solid var(--rest-lit); border-radius: 0 0 5px 5px; }
.place i { display: block; flex: none; border-radius: 12px 12px 0 0; background: color-mix(in srgb, var(--sky-hue) 14%, transparent); box-shadow: inset 0 0 0 4px var(--sky-hue); }
.place .is-late { flex: 1 1 0; margin-inline-start: 4px; background: repeating-linear-gradient(135deg, var(--rest-lit) 0 2px, transparent 2px 7px); box-shadow: none; }
.place figcaption { position: relative; display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 var(--space-4); margin-block-start: var(--space-2); font-size: var(--type-1); color: var(--text-2); }
.place figcaption bdi { white-space: nowrap; }
.place__last { position: absolute; transform: translateX(-50%); }
</style>
