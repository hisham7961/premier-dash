<script setup>
/*
 * Every version on the days it is for: solid where filings may use it, hatched where nobody approved it, and running out of the drawing
 * where no last day is set.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import Stretch from '../../marks/Stretch.vue';

const props = defineProps({
    /** `[{ key, name, about, from, until, isOpen, isRetired, to }]`, `from` and `until` being ISO days. */
    versions: { type: Array, required: true },
});

const at = (day) => new Date(`${day}T00:00:00Z`).getTime();
const YEAR = 365.25 * 24 * 3600 * 1000;
const range = computed(() => {
    const first = Math.min(...props.versions.map(({ from }) => at(from)));
    const last = Math.max(...props.versions.map(({ from, until }) => (until ? at(until) : at(from) + 1.5 * YEAR)));

    return { first, last };
});
const share = (time) => `${((time - range.value.first) / (range.value.last - range.value.first)) * 100}%`;
const drawn = computed(() => props.versions.map((one) => ({ ...one, start: share(at(one.from)), rest: `${100 - Number.parseFloat(one.until ? share(at(one.until)) : '100')}%` })));
const years = computed(() => {
    const [first, last] = [range.value.first, range.value.last].map((time) => new Date(time).getUTCFullYear());

    return Array.from({ length: last - first + 1 }, (_, n) => first + n).map((year) => ({ year, time: Date.UTC(year, 0, 1) })).filter(({ time }) => time >= range.value.first && time <= range.value.last);
});
</script>

<template>
  <div class="spans">
    <ul>
      <li v-for="one in drawn" :key="one.key">
        <p><OpenableName :to="one.to"><bdi>{{ one.name }}</bdi></OpenableName> <span><bdi>{{ one.about }}</bdi></span></p>
        <div class="spans__way"><div class="spans__bar" :class="{ 'is-open': one.isOpen, 'is-old': one.isRetired, 'runs-on': !one.until }" :style="{ insetInlineStart: one.start, insetInlineEnd: one.rest }"><Stretch v-if="one.isOpen" look="open" :round="0" /></div></div>
      </li>
    </ul>
    <p class="spans__years" aria-hidden="true"><span v-for="one in years" :key="one.year" class="num" :style="{ insetInlineStart: share(one.time) }">{{ one.year }}</span></p>
  </div>
</template>

<style scoped>
.spans ul { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.spans p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.spans p :deep(a) { font-weight: var(--weight-name); color: var(--text); }
/* Time runs from left to right in both languages, the bars as much as the years under them. */
.spans__way, .spans__years { direction: ltr; }
.spans__way { position: relative; block-size: 32px; margin-block-start: var(--space-1); }
.spans__bar { position: absolute; inset-block: 0; overflow: clip; background: var(--sky-fill); border-radius: var(--corner-small); }
.spans__bar.is-open { background: none; }
.spans__bar.is-old { background: var(--up); }
.spans__bar.runs-on { border-start-end-radius: 0; border-end-end-radius: 0; }
.spans__bar .stretch { inline-size: 100%; block-size: 100%; }
.spans__years { position: relative; block-size: 20px; margin-block-start: var(--space-2); border-block-start: 1px solid var(--line); }
.spans__years span { position: absolute; padding-block-start: var(--space-1); }
</style>
