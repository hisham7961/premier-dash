<script setup>
/*
 * How far one key result has come on its own way: from where it began to what is wanted. What was reached is solid, where the
 * past alone leads is hatched, and a dashed mark stands where it should be by now. What is not known leaves the way empty.
 * The figures stand beside it in words, so whoever hears the page misses nothing.
 */
import { computed } from 'vue';
import { isAvailable } from '../../../lib/metric.js';

const props = defineProps({ /** A line of the scorecard. */ line: { type: Object, required: true } });
const plain = (metric) => (isAvailable(metric) ? Number(metric.value) : null);

const way = computed(() => {
    const [from, to] = [plain(props.line.baseline), props.line.target === null || props.line.target === undefined ? null : Number(props.line.target)];
    if (from === null || to === null || from === to) return null;
    const part = (value) => (value === null ? null : (value - from) / (to - from));
    const at = { now: part(plain(props.line.actual)), due: part(plain(props.line.expected_now)), leads: part(plain(props.line.forecast)) };
    const known = Object.values(at).filter((one) => one !== null);
    // What went far past its goal, or far behind its start, does not press the way itself into a corner.
    const low = Math.max(-0.6, Math.min(0, ...known));
    const high = Math.min(1.6, Math.max(1, ...known));
    const place = (value) => (value === null ? null : (Math.min(high, Math.max(low, value)) - low) / (high - low));
    const span = (a, b) => ({ insetInlineStart: `${Math.min(a, b) * 100}%`, inlineSize: `max(6px, ${Math.abs(a - b) * 100}%)` });
    const [start, end, now, due, leads] = [place(0), place(1), place(at.now), place(at.due), place(at.leads)];

    return { road: span(start, end), now: now === null ? null : span(start, now), leads: leads === null || now === null || leads === now ? null : span(now, leads), due: due === null ? null : { insetInlineStart: `${due * 100}%` }, start: { insetInlineStart: `${start * 100}%` }, end: { insetInlineStart: `${end * 100}%` } };
});
</script>

<template>
  <div class="way" aria-hidden="true">
    <template v-if="way">
      <i class="way__road" :style="way.road" />
      <i v-if="way.leads" class="way__leads" :style="way.leads" />
      <i v-if="way.now" class="way__now" :style="way.now" />
      <i v-if="way.due" class="way__due" :style="way.due" />
      <i class="way__edge" :style="way.start" /><i class="way__edge way__edge--goal" :style="way.end" />
    </template>
    <i v-else class="way__none" />
  </div>
</template>

<style scoped>
.way { position: relative; block-size: 26px; }
.way i { position: absolute; inset-block: 5px; border-radius: var(--corner-pill); }
.way__road { background: var(--up); box-shadow: inset 0 0 0 1px var(--edge); }
.way__leads { background: repeating-linear-gradient(135deg, var(--text-3) 0 1.5px, transparent 1.5px 6px); }
.way__now { background: var(--body); }
.way .way__due { inset-block: 0; inline-size: 0; border-inline-start: 2px dashed var(--text); border-radius: 0; }
.way .way__edge { inset-block: 0; inline-size: 2px; margin-inline-start: -1px; border-radius: 1px; background: var(--edge); }
.way .way__edge--goal { inline-size: 3px; background: var(--text); }
.way__none { inset-inline: 0; background: repeating-linear-gradient(135deg, var(--edge) 0 1.5px, transparent 1.5px 6px); }
</style>
