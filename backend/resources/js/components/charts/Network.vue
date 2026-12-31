<script setup>
/*
 * Who hands to whom: people or steps in the columns the work passes through, a line from each to whoever waits for it,
 * thicker where more is handed over. Where there is no room for the columns the same things stand under one another in
 * the same order, and each says in words whom it hands to.
 *
 *     <Network :nodes="[{ key: 'sara', name: 'Sara', note: 'Purchasing' }]" :links="[{ from: 'sara', to: 'omar', count: 12 }]" label="…" />
 *
 * A page that knows its columns gives them itself (`columns`), and may draw each thing in the slot.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import ChartFrame from './ChartFrame.vue';
import { columnsOf } from './flow.js';
import { isolateFigures } from '../figureText.js';
import { useOpening } from './pointer.js';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { known } from './scale.js';

const props = defineProps({
    ...frameProps,
    ...figureProps,
    /** `[{ key, name, note?, to? }]` */
    nodes: { type: Array, default: () => [] },
    /** `[{ from, to, count?, weight?, isAside?, name? }]`: a `weight` makes a line thicker without writing it, and one that is `aside` was not meant. */
    links: { type: Array, default: () => [] },
    /** `[{ key, title, nodes: [{ key, … }] }]`, in the order they are read in, where the page knows them. */
    columns: { type: Array, default: null },
    /** As wide as a column may at least be, with the room for the lines beside it. */
    least: { type: Number, default: 232 },
    /** Part of a page that says everything in its own words: no frame and no table of its own. */
    bare: { type: Boolean, default: false },
});
const say = useSay(props);
const { t } = say;
const { opens } = useOpening();
const root = ref(null);
const isWide = ref(false);
const lines = ref([]);
const size = ref([0, 0]);
/** What is pointed at or stood on: its own lines come forward. */
const near = ref(null);
/** How many lines run over the columns and how many under them. */
const LANE = 22;
const lanes = ref([0, 0]);
let watching = null;

const stands = computed(() => {
    if (props.columns) return props.columns;
    const { column } = columnsOf(props.nodes, props.links);

    return Array.from({ length: Math.max(0, ...column.values()) + 1 }, (_, at) => ({ key: String(at), title: null, nodes: props.nodes.filter(({ key }) => column.get(key) === at) }));
});
const name = computed(() => new Map(props.nodes.map((node) => [node.key, node.name])));
const borne = ({ count, weight }) => count ?? weight;
const most = computed(() => Math.max(0, ...props.links.map((link) => known(borne(link)) ?? 0)));
const thick = (link) => (known(borne(link)) === null || most.value === 0 ? 1.75 : 1.5 + 8.5 * (known(borne(link)) / most.value));
const onward = (node) => props.links.filter(({ from }) => from === node.key);

function measure() {
    const box = root.value;
    if (!box?.getBoundingClientRect || !box.clientWidth) return;
    isWide.value = stands.value.length > 1 && box.clientWidth >= stands.value.length * props.least;
    nextTick(draw);
}

function draw() {
    const box = root.value;
    if (!box || !isWide.value) {
        lines.value = [];

        return;
    }
    const at = box.getBoundingClientRect();
    // What grows or moves within the columns moves the ends of the lines, though the whole keeps its size.
    for (const one of box.querySelectorAll('[data-node]')) watching?.observe(one);
    const placed = new Map([...box.querySelectorAll('[data-node]')].map((one) => [one.dataset.node, one.getBoundingClientRect()]));
    size.value = [box.clientWidth, box.clientHeight];
    const there = props.links.filter(({ from, to }) => placed.has(String(from)) && placed.has(String(to)));
    // The ends of several lines at one thing stand beside each other and not on one spot.
    const spread = (link, side) => {
        const [own, other] = [String(link[side]), side === 'from' ? 'to' : 'from'];
        const all = there.filter((one) => String(one[side]) === own).sort((a, b) => placed.get(String(a[other])).top - placed.get(String(b[other])).top);
        const box = placed.get(own);
        const room = Math.min(14, (box.height - 16) / Math.max(1, all.length));

        return box.top + box.height / 2 - at.top + (all.indexOf(link) - (all.length - 1) / 2) * room;
    };
    const columnOf = new Map(stands.value.flatMap((column, index) => column.nodes.map(({ key }) => [String(key), index])));
    const wayOf = (link) => columnOf.get(String(link.to)) - columnOf.get(String(link.from));
    // Next to each other a line runs straight across. One that passes a column by goes over all of them, one that leads back under them.
    const [over, under] = [there.filter((link) => wayOf(link) > 1), there.filter((link) => wayOf(link) < 1)];
    if (lanes.value[0] !== over.length || lanes.value[1] !== under.length) {
        lanes.value = [over.length, under.length];
        nextTick(draw);

        return;
    }
    const isMirrored = getComputedStyle(box).direction === 'rtl';
    lines.value = there.map((link) => {
        const [one, other] = [placed.get(String(link.from)), placed.get(String(link.to))];
        const way = isMirrored ? -1 : 1;
        const [ax, ay, bx, by] = [(isMirrored ? one.left : one.right) - at.left, spread(link, 'from'), (isMirrored ? other.right : other.left) - at.left, spread(link, 'to')];
        const wide = thick(link);
        const tip = 5 + wide * 0.9;
        const end = bx - way * tip;
        const lane = over.includes(link) ? [over, 1] : under.includes(link) ? [under, -1] : null;
        const head = `M${bx} ${by}l${-way * (tip + 1)} ${-(3 + wide * 0.75)}v${2 * (3 + wide * 0.75)}z`;
        const own = { key: `${link.from}>${link.to}`, from: link.from, to: link.to, isAside: link.isAside === true, wide, head, count: known(link.count) === null ? null : say.full(link.count) };
        if (!lane) {
            const bend = Math.max(18, Math.abs(bx - ax) / 2);

            return { ...own, x: (ax + end) / 2, y: (ay + by) / 2, line: `M${ax} ${ay}C${ax + way * bend} ${ay} ${end - way * bend} ${by} ${end} ${by}` };
        }
        const [row, side] = lane;
        const place = row.indexOf(link);
        const y = side > 0 ? 8 + place * LANE : size.value[1] - 8 - place * LANE;
        const off = 16 + place * 7;
        const [x1, x2] = [ax + way * off, bx - way * (off + tip)];
        const turn = 9;
        const [up, down, along] = [Math.sign(y - ay), Math.sign(by - y), Math.sign(x2 - x1)];

        return { ...own, x: (x1 + x2) / 2, y, line: `M${ax} ${ay}H${x1 - way * turn}Q${x1} ${ay} ${x1} ${ay + up * turn}V${y - up * turn}Q${x1} ${y} ${x1 + along * turn} ${y}H${x2 - along * turn}Q${x2} ${y} ${x2} ${y + down * turn}V${by - down * turn}Q${x2} ${by} ${x2 + way * turn} ${by}H${end}` };
    });
}

const isNear = (line) => near.value !== null && [line.from, line.to].includes(near.value);
/** Ways that carry nothing countable have no column for it; one whose load is not known says so. */
const isCounted = computed(() => props.links.some(({ count }) => count !== undefined));
const table = computed(() => props.table ?? {
    head: [t('chart.kit.from'), t('chart.kit.to'), ...(isCounted.value ? [t('chart.kit.carries')] : [])],
    rows: props.links.map((link) => ({ key: `${link.from}>${link.to}`, cells: [name.value.get(link.from) ?? String(link.from), name.value.get(link.to) ?? String(link.to), ...(isCounted.value ? [link.count === undefined ? '' : say.full(link.count)] : [])] })),
});

onMounted(() => {
    measure();
    if (typeof ResizeObserver === 'undefined' || !root.value) return;
    watching = new ResizeObserver(() => requestAnimationFrame(measure));
    watching.observe(root.value);
});
onBeforeUnmount(() => watching?.disconnect());
watch(() => [stands.value, props.links], () => nextTick(measure), { deep: true });
</script>

<template>
  <ChartFrame v-bind="frameOf(props)" :bare="bare" :notes="notes" :table="bare ? null : table" :state="state === 'ready' && stands.every(({ nodes: some }) => some.length === 0) ? 'empty' : state">
    <div ref="root" class="net" :class="{ 'is-wide': isWide, 'is-near': near !== null }" role="group" :aria-label="label" :style="isWide ? { '--columns': stands.length, paddingBlock: `${lanes[0] * LANE}px ${lanes[1] * LANE}px`, paddingInline: lanes[1] > 0 ? `${22 + lanes[1] * 7}px` : null } : null">
      <svg v-if="lines.length > 0" class="net__lines" :width="size[0]" :height="size[1]" aria-hidden="true">
        <g v-for="line in lines" :key="line.key" :class="{ 'is-on': isNear(line), 'is-aside': line.isAside }"><path class="net__line" :d="line.line" :stroke-width="line.wide" /><path class="net__head" :d="line.head" /></g>
      </svg>
      <template v-for="line in lines" :key="`n${line.key}`"><b v-if="line.count" class="net__count" :class="{ 'is-on': isNear(line) }" :style="{ insetBlockStart: `${line.y}px`, '--x': `${line.x}px` }" aria-hidden="true">{{ line.count }}</b></template>
      <section v-for="column in stands" :key="column.key" class="net__column">
        <p v-if="column.title" class="net__title">{{ column.title }}</p>
        <ul>
          <li v-for="node in column.nodes" :key="node.key" :data-node="node.key" @mouseenter="near = node.key" @mouseleave="near = null" @focusin="near = node.key" @focusout="near = null">
            <slot :node="node">
              <div class="net__one" :class="{ 'is-on': near === node.key }">
                <component :is="opens(node.to) ? 'router-link' : 'b'" :to="opens(node.to) ?? undefined"><bdi>{{ node.name }}</bdi></component>
                <small v-if="node.note">{{ isolateFigures(node.note) }}</small>
                <small v-for="link in onward(node)" :key="link.to" class="net__to">{{ t('chart.kit.to') }} <bdi>{{ name.get(link.to) }}</bdi><template v-if="known(link.count) !== null">: {{ say.full(link.count) }}</template></small>
              </div>
            </slot>
          </li>
        </ul>
      </section>
    </div>
  </ChartFrame>
</template>

<style scoped>
.net { position: relative; display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.net__column { min-inline-size: 0; align-self: center; }
.net__title { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.net ul { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.net li { position: relative; min-inline-size: 0; }
.net.is-wide { grid-template-columns: repeat(var(--columns), minmax(0, 1fr)); gap: clamp(48px, 8%, 110px); }
.is-wide:has(.net__title) .net__column { align-self: start; }
.net__lines { position: absolute; inset-block-start: 0; inset-inline: 0; pointer-events: none; overflow: visible; }
.net__line { fill: none; stroke: color-mix(in oklab, var(--b) 62%, var(--behind)); stroke-linecap: round; }
.net__count { position: absolute; z-index: 1; left: 0; padding: 0 5px; border-radius: var(--corner-mark); background: var(--behind); color: var(--text-2); font-size: var(--type-0); font-weight: 400; line-height: var(--leading-body); pointer-events: none; transform: translate(calc(var(--x) - 50%), -50%); }
.net__count.is-on { color: var(--text); font-weight: var(--weight-name); }
.net.is-near .net__count:not(.is-on) { color: var(--text-3); }
.net__head { fill: color-mix(in oklab, var(--b) 62%, var(--behind)); }
.is-aside > .net__line { stroke: var(--amber-hue); stroke-linecap: butt; stroke-dasharray: 5 4; }
.is-aside > .net__head { fill: var(--amber-hue); }
.net g { transition: opacity var(--time-quick); }
.net.is-near g:not(.is-on) { opacity: 0.25; }
.is-on > .net__line { stroke: var(--b); }
.is-on > .net__head { fill: var(--b); }
.net__one { display: grid; gap: 2px; padding: 13px 18px; border-radius: var(--corner-inner); background: var(--up); transition: background-color var(--time-quick), color var(--time-quick); }
.net__one :is(a, b) { font-weight: var(--weight-name); color: inherit; }
.net__one a { text-underline-offset: 4px; }
.net__one small { font-size: var(--type-0); color: var(--text-2); }
.net__one.is-on { background: var(--b); color: var(--ink-b); }
.net__one.is-on small { color: inherit; opacity: 0.82; }
.is-wide .net__to { display: none; }
</style>
