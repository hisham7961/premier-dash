<script setup>
/*
 * The lines between things a page sets out itself: each thing carries `data-node` with its key and, where the line is to meet a mark in it, `data-mark`.
 * With `data-mark="from"` the line also begins at the end of that mark and not of the whole thing, where a short name stands in a wide row.
 * A line runs level under nobody's name and turns in the last stretch before what it leads to; it is whole where `isDone` and broken where it is only planned.
 * Where there is no room for `columns` of them nothing is drawn, and the slot is told so: the page then says in words what leads where.
 *
 *     <Threads :links="[{ from: 'market', to: 'end', isDone: true }]" :columns="3" :label="…"><template #default="{ isWide }">…</template></Threads>
 */
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    links: { type: Array, required: true },
    columns: { type: Number, required: true },
    /** As wide as a column has to be for a name of two or three words. */
    least: { type: Number, default: 184 },
    label: { type: String, required: true },
});

const TURN = 64;
const root = ref(null);
const isWide = ref(false);
const lines = ref([]);
const size = ref([0, 0]);
/** What is pointed at or stood on: its own lines come forward. */
const near = ref(null);
let watching = null;

function draw() {
    const box = root.value;
    if (!box || !isWide.value) {
        lines.value = [];

        return;
    }
    const at = box.getBoundingClientRect();
    const placed = new Map([...box.querySelectorAll('[data-node]')].map((one) => {
        watching?.observe(one);

        const mark = one.querySelector('[data-mark]') ?? one;

        return [one.dataset.node, { box: (mark.dataset.mark === 'from' ? mark : one).getBoundingClientRect(), mark: mark.getBoundingClientRect() }];
    }));
    const way = getComputedStyle(box).direction === 'rtl' ? -1 : 1;
    size.value = [box.clientWidth, box.clientHeight];
    lines.value = props.links.filter(({ from, to }) => placed.has(from) && placed.has(to)).map(({ from, to, isDone }) => {
        const [one, other] = [placed.get(from), placed.get(to)];
        const [ay, by] = [one, other].map(({ mark }) => mark.top + mark.height / 2 - at.top);
        const ax = (way < 0 ? one.box.left : one.box.right) - at.left + way * 6;
        const bx = (way < 0 ? other.mark.right : other.mark.left) - at.left - way * 8;
        const turn = Math.min(Math.abs(bx - ax), TURN);
        const x = bx - way * turn;

        return { key: `${from}>${to}`, from, to, isDone, line: `M${ax} ${ay}H${x}C${x + way * turn * 0.55} ${ay} ${bx - way * turn * 0.55} ${by} ${bx} ${by}` };
    });
}
function measure() {
    const box = root.value;
    if (!box?.getBoundingClientRect || !box.clientWidth) return;
    isWide.value = box.clientWidth >= props.columns * props.least;
    nextTick(draw);
}
const point = ({ target }) => { near.value = target.closest?.('[data-node]')?.dataset.node ?? null; };
const isNear = (line) => near.value !== null && [line.from, line.to].includes(near.value);

onMounted(() => {
    measure();
    if (typeof ResizeObserver === 'undefined' || !root.value) return;
    watching = new ResizeObserver(() => requestAnimationFrame(measure));
    watching.observe(root.value);
});
onBeforeUnmount(() => watching?.disconnect());
watch(() => props.links, () => nextTick(measure));
</script>

<template>
  <div ref="root" class="threads" :class="{ 'is-wide': isWide, 'is-near': near !== null }" role="group" :aria-label="label" @mouseover="point" @mouseleave="near = null" @focusin="point" @focusout="near = null">
    <svg v-if="lines.length > 0" class="threads__lines" :width="size[0]" :height="size[1]" aria-hidden="true"><path v-for="line in lines" :key="line.key" :d="line.line" :class="{ 'is-done': line.isDone, 'is-on': isNear(line) }" /></svg>
    <slot :is-wide="isWide" />
  </div>
</template>

<style scoped>
.threads { position: relative; }
.threads__lines { position: absolute; inset-block-start: 0; left: 0; pointer-events: none; overflow: visible; }
.threads__lines path { fill: none; stroke: var(--text-3); stroke-width: 2; stroke-linecap: round; stroke-dasharray: 2 7; transition: opacity var(--time-quick); }
.threads__lines .is-done { stroke: var(--teal); stroke-width: 3; stroke-dasharray: none; }
.is-near .threads__lines path:not(.is-on) { opacity: 0.3; }
.is-near .threads__lines .is-on:not(.is-done) { stroke: var(--text); }
</style>
