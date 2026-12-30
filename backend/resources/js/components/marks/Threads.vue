<script setup>
/*
 * Things on one side, what they rest on on the other, and a thread for each that belong together: whole where it counts, broken where it could and
 * does not. A thing is pressed to be read beside the drawing, and its threads are the ones that shine.
 *
 *     <Threads v-model="chosen" :rows="[{ key, name, ends: [{ key, look: 'firm' | 'usual' | 'open' }], says }]" :ends="[{ key, name }]" />
 *
 * `says` is a row in words: for whoever hears the page, and under its name on a hand, where no thread has room.
 */
import { computed, ref } from 'vue';

const props = defineProps({
    rows: { type: Array, required: true },
    ends: { type: Array, required: true },
    label: { type: String, required: true },
});
const chosen = defineModel({ type: String, default: null });
const near = ref(null);
/** The ends stand where their threads come from, so that few of them cross. */
const ordered = computed(() => {
    const at = (end) => { const its = props.rows.flatMap((row, nth) => (row.ends.some(({ key }) => key === end.key) ? [nth] : [])); return its.length === 0 ? props.rows.length : its.reduce((sum, one) => sum + one, 0) / its.length; };

    return props.ends.map((end) => ({ end, at: at(end) })).sort((a, b) => a.at - b.at).map(({ end }) => end);
});
const threads = computed(() => props.rows.flatMap((row, nth) => row.ends.map(({ key, look }) => {
    const from = ((nth + 0.5) / props.rows.length) * 100;
    const to = ((ordered.value.findIndex((one) => one.key === key) + 0.5) / ordered.value.length) * 100;

    return { key: `${row.key} ${key}`, row: row.key, end: key, look, d: `M0 ${from}C45 ${from} 55 ${to} 100 ${to}` };
})).sort((a, b) => Number(a.row === chosen.value) - Number(b.row === chosen.value)));
const isBack = (row) => near.value !== null && near.value !== row;
const reaches = (end) => props.rows.find(({ key }) => key === (near.value ?? chosen.value))?.ends.find(({ key }) => key === end)?.look ?? null;
</script>

<template>
  <div class="threads" @pointerleave="near = null">
    <ul class="threads__rows" :aria-label="label">
      <li v-for="row in rows" :key="row.key"><button type="button" :aria-pressed="row.key === chosen" :class="{ 'is-chosen': row.key === chosen, 'is-bare': row.ends.length === 0 }" @pointerenter="near = row.key" @click="chosen = row.key"><span>{{ row.name }}</span><span class="threads__says">{{ row.says }}</span></button></li>
    </ul>
    <svg class="threads__lines" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true"><path v-for="one in threads" :key="one.key" :d="one.d" :class="[`is-${one.look}`, { 'is-chosen': one.row === chosen, 'is-back': isBack(one.row) }]" vector-effect="non-scaling-stroke" /></svg>
    <ul class="threads__ends" aria-hidden="true"><li v-for="end in ordered" :key="end.key" :class="reaches(end.key) ? `is-${reaches(end.key)}` : null"><i /><bdi>{{ end.name }}</bdi></li></ul>
  </div>
</template>

<style scoped>
.threads { flex: 1 1 auto; display: grid; grid-template-columns: minmax(150px, 5fr) minmax(var(--space-7), 5fr) minmax(150px, 6fr); min-inline-size: 0; }
.threads ul { display: grid; grid-auto-rows: 1fr; margin: 0; padding: 0; list-style: none; min-inline-size: 0; }
.threads li { display: flex; align-items: center; min-inline-size: 0; }
.threads__rows button { display: flex; align-items: center; inline-size: 100%; min-block-size: 38px; padding: 0 var(--space-3); border: 0; border-radius: var(--corner-pill); background: none; color: inherit; font: inherit; font-size: var(--type-2); line-height: var(--leading-head); text-align: start; cursor: pointer; }
.threads__rows button.is-bare { color: var(--text-2); }
.threads__rows button:hover { background: var(--up); }
.threads__rows button.is-chosen { background: var(--signal); color: var(--on-signal); font-weight: var(--weight-name); }
.threads__says { position: absolute; overflow: hidden; inline-size: 1px; block-size: 1px; clip-path: inset(50%); }
.threads__lines { inline-size: 100%; block-size: 100%; overflow: visible; }
[dir='rtl'] .threads__lines { transform: scaleX(-1); }
.threads__lines path { fill: none; stroke: var(--teal); stroke-width: 2; stroke-linecap: round; transition: opacity var(--time-quick); }
.threads__lines .is-firm { stroke-width: 3; }
.threads__lines .is-open { stroke: var(--text-3); stroke-dasharray: 2 6; }
.threads__lines .is-chosen { stroke: var(--signal); stroke-width: 3; }
.threads__lines .is-chosen.is-open { stroke-width: 2; }
.threads__lines .is-back { opacity: 0.2; }
.threads__ends li { gap: var(--space-2); min-block-size: 32px; font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-2); overflow-wrap: anywhere; }
.threads__ends li:is(.is-firm, .is-usual) { color: var(--text); font-weight: var(--weight-name); }
.threads__ends i { flex: none; box-sizing: border-box; inline-size: 12px; block-size: 12px; border: 2px solid var(--teal); border-radius: var(--corner-pill); }
.threads__ends li:is(.is-firm, .is-usual) i { border-color: var(--signal); background: var(--signal); }
.threads__ends li.is-open i { border: 2px dashed var(--signal); }
/* On a hand no thread has room: what counts stands under the name of each. */
@media (max-width: 640px) {
    .threads { grid-template-columns: minmax(0, 1fr); }
    .threads__lines, ul.threads__ends { display: none; }
    .threads ul { grid-auto-rows: auto; gap: var(--space-1); }
    .threads__rows button { flex-direction: column; align-items: start; justify-content: center; gap: var(--space-1); min-block-size: 52px; padding-block: var(--space-2); border-radius: var(--corner-inner); }
    .threads__says { position: static; inline-size: auto; block-size: auto; clip-path: none; font-size: var(--type-1); font-weight: var(--weight-text); opacity: 0.86; }
}
</style>
