<script setup>
/*
 * Things of which some wait for others, side by side in the columns they begin in, with a line from each to what
 * waits for it. Where there is no room for the columns the same things stand under one another in the same order,
 * and what waits for what is told by the words of the slot alone, which say it either way.
 *
 *     <StepGraph :columns="[{ key: '1', title: 'At once', nodes: [{ key: 'market' }] }]" :edges="[['market', 'fit']]">
 *       <template #default="{ node }">…</template>
 *     </StepGraph>
 *
 * The lines are measured from where the things stand, so they run the way the page is read.
 */
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
    /** `[{ key, title, nodes: [{ key, … }] }]`, in the order they are read in. */
    columns: { type: Array, required: true },
    /** Pairs of keys: the second waits for the first. */
    edges: { type: Array, default: () => [] },
    label: { type: String, required: true },
});

/** As wide as a column may at least be, with the room for the lines beside it. */
const EACH = 232;

const root = ref(null);
const isWide = ref(false);
const lines = ref([]);
const size = ref([0, 0]);
/** What is pointed at or stood on: its own lines come forward. */
const near = ref(null);
let watching = null;

function measure() {
    const box = root.value;
    if (!box?.getBoundingClientRect || !box.clientWidth) return;
    isWide.value = props.columns.length > 1 && box.clientWidth >= props.columns.length * EACH;
    nextTick(draw);
}

function draw() {
    const box = root.value;
    if (!box || !isWide.value) {
        lines.value = [];

        return;
    }
    const at = box.getBoundingClientRect();
    const placed = Object.fromEntries([...box.querySelectorAll('[data-node]')].map((one) => [one.dataset.node, one.getBoundingClientRect()]));
    size.value = [box.clientWidth, box.scrollHeight];
    lines.value = props.edges.filter(([from, to]) => placed[from] && placed[to]).map(([from, to]) => {
        const [one, other] = [placed[from], placed[to]];
        const isMirrored = other.left < one.left;
        const [x1, x2] = isMirrored ? [one.left, other.right] : [one.right, other.left];
        const [ax, ay, bx, by] = [x1 - at.left, one.top + one.height / 2 - at.top, x2 - at.left, other.top + other.height / 2 - at.top];
        const way = isMirrored ? -1 : 1;
        const [end, bend] = [bx - way * 6, Math.max(18, Math.abs(bx - ax) / 2)];

        return {
            key: `${from}>${to}`, from, to, line: `M${ax} ${ay}C${ax + way * bend} ${ay} ${end - way * bend} ${by} ${end} ${by}`,
            head: `M${bx} ${by}l${-way * 7} -4v8z`,
        };
    });
}

const isNear = (line) => near.value !== null && [line.from, line.to].includes(near.value);

onMounted(() => {
    measure();
    if (typeof ResizeObserver === 'undefined') return;
    watching = new ResizeObserver(measure);
    watching.observe(root.value);
});
onBeforeUnmount(() => watching?.disconnect());
watch(() => [props.columns, props.edges], () => nextTick(measure), { deep: true });
</script>

<template>
  <div ref="root" class="graph" :class="{ 'graph--wide': isWide }" role="group" :aria-label="label" :style="isWide ? { '--columns': columns.length } : null">
    <svg v-if="lines.length > 0" class="graph__lines" :width="size[0]" :height="size[1]" aria-hidden="true">
      <g v-for="line in lines" :key="line.key" :class="{ 'is-near': isNear(line) }"><path class="graph__line" :d="line.line" /><path class="graph__head" :d="line.head" /></g>
    </svg>
    <section v-for="column in columns" :key="column.key" class="graph__column">
      <p class="graph__title">{{ column.title }}</p>
      <ul>
        <li
          v-for="node in column.nodes" :key="node.key" :data-node="node.key"
          @mouseenter="near = node.key" @mouseleave="near = null" @focusin="near = node.key" @focusout="near = null"
        ><slot :node="node" /></li>
      </ul>
    </section>
  </div>
</template>

<style scoped>
.graph { position: relative; display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.graph__column { min-width: 0; }
.graph__title { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--text-muted); }
.graph ul { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.graph li { position: relative; min-width: 0; }
.graph--wide { grid-template-columns: repeat(var(--columns), minmax(0, 1fr)); gap: var(--space-7); }
.graph__lines { position: absolute; inset-block-start: 0; inset-inline: 0; pointer-events: none; }
.graph__line { fill: none; stroke: var(--border-strong); stroke-width: 1.5; }
.graph__head { fill: var(--border-strong); }
.is-near .graph__line { stroke: var(--brand-ink); stroke-width: 2; }
.is-near .graph__head { fill: var(--brand-ink); }
</style>
