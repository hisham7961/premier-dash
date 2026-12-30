<script setup>
/*
 * A plan drawn: its parts in the columns they begin in, a line from each to whatever waits for it, and all that nothing waits for led to the one
 * result at the end. A line is whole once the part it leaves from is done, and broken for as long as it is only planned; what was left out leads nowhere.
 * Where there is no room the same parts stand under one another on one thread, and what waits for what is told in words.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StepCard from './StepCard.vue';
import StateMark from '../shared/StateMark.vue';
import WhoFace from '../shared/WhoFace.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { graphOf, standsAt } from '../../../lib/workforce/plans.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** A plan as the server sends one. */
    plan: { type: Object, required: true },
    /** The way to the joined result, where there is one that is open to this reader. */
    result: { type: String, default: null },
});

/** As wide as a column has to be for a name of two or three words. */
const LEAST = 184;
const END = 'end';
const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.chief.plan.${key}`, values);
const graph = computed(() => graphOf(props.plan.steps));
const columns = computed(() => {
    const { columns: tied, alone } = graph.value;

    return tied.length > 0 ? tied.map((one, at) => ({ ...one, alone: at === 0 ? alone : [] })) : [{ key: '0', nodes: alone, alone: [] }];
});
const chief = computed(() => inLocale(props.plan.chief, 'name', locale.value));
const decides = computed(() => props.plan.understood.decides);
const isOut = (step) => Boolean(step.became?.left_out);
const links = computed(() => {
    const { steps } = props.plan;
    const byKey = new Map(steps.map((one) => [one.key, one]));
    /** A part whose followers were all left out goes into the result itself. */
    const isWaitedFor = new Set(graph.value.edges.filter(([, to]) => !isOut(byKey.get(to))).map(([from]) => from));
    const last = steps.filter((one) => !isWaitedFor.has(one.key)).map(({ key }) => [key, END]);

    return [...graph.value.edges, ...last].filter(([from]) => !isOut(byKey.get(from))).map(([from, to]) => ({ from, to, isDone: Boolean(byKey.get(from).became?.ended_at) && !isOut(byKey.get(to) ?? {}) }));
});

/** Why more than one part stands as it does is said once under them, where it is the same for all of these. */
const usual = computed(() => {
    const told = props.plan.steps.map(standsAt).filter((one) => inLocale(one?.why, 'text', locale.value));
    const [those] = [...Map.groupBy(told, (one) => inLocale(one.why, 'text', locale.value)).values()].filter((some) => some.length > 1).sort((one, other) => other.length - one.length);

    return those?.[0] ?? null;
});

const root = ref(null);
const isWide = ref(false);
const lines = ref([]);
const size = ref([0, 0]);
const near = ref(null);
let watching = null;

function draw() {
    const box = root.value;
    if (!box || !isWide.value) {
        lines.value = [];

        return;
    }
    const at = box.getBoundingClientRect();
    const placed = new Map([...box.querySelectorAll('[data-step]')].map((one) => {
        watching?.observe(one);

        return [one.dataset.step, { box: one.getBoundingClientRect(), face: (one.querySelector('[data-face]') ?? one).getBoundingClientRect() }];
    }));
    const way = getComputedStyle(box).direction === 'rtl' ? -1 : 1;
    size.value = [box.clientWidth, box.clientHeight];
    lines.value = links.value.filter(({ from, to }) => placed.has(from) && placed.has(to)).map(({ from, to, isDone }) => {
        const [one, other] = [placed.get(from), placed.get(to)];
        const ay = one.face.top + one.face.height / 2 - at.top;
        const by = other.face.top + other.face.height / 2 - at.top;
        const ax = (way < 0 ? one.box.left : one.box.right) - at.left + way * 6;
        const bx = (way < 0 ? other.face.right : other.face.left) - at.left - way * 8;
        // It turns in the last stretch before the next column: until then it runs level, under the names of nobody else.
        const turn = Math.min(Math.abs(bx - ax), 64);
        const x = bx - way * turn;

        return { key: `${from}>${to}`, from, to, isDone, line: `M${ax} ${ay}H${x}C${x + way * turn * 0.55} ${ay} ${bx - way * turn * 0.55} ${by} ${bx} ${by}` };
    });
}
function measure() {
    const box = root.value;
    if (!box?.getBoundingClientRect || !box.clientWidth) return;
    isWide.value = box.clientWidth >= (columns.value.length + 1) * LEAST;
    nextTick(draw);
}
onMounted(() => {
    measure();
    if (typeof ResizeObserver === 'undefined' || !root.value) return;
    watching = new ResizeObserver(() => requestAnimationFrame(measure));
    watching.observe(root.value);
});
onBeforeUnmount(() => watching?.disconnect());
watch(() => props.plan, () => nextTick(measure));

const isNear = (line) => near.value !== null && [line.from, line.to].includes(near.value);
const heard = (key) => ({ 'data-step': key, onMouseenter: () => { near.value = key; }, onMouseleave: () => { near.value = null; }, onFocusin: () => { near.value = key; }, onFocusout: () => { near.value = null; } });
</script>

<template>
  <p v-if="plan.steps.length === 0" class="none">{{ word('noSteps') }}</p>
  <div v-else ref="root" class="parts" :class="{ 'is-wide': isWide, 'has-alone': columns[0].alone.length > 0, 'is-near': near !== null }" role="group" :aria-label="word('graph')" :style="{ '--columns': columns.length }">
    <svg v-if="lines.length > 0" class="parts__lines" :width="size[0]" :height="size[1]" aria-hidden="true"><path v-for="line in lines" :key="line.key" :d="line.line" :class="{ 'is-done': line.isDone, 'is-on': isNear(line) }" /></svg>
    <section v-for="(column, at) in columns" :key="column.key" class="parts__column">
      <h3 class="parts__title">{{ word(at === 0 ? 'now' : 'then') }}</h3>
      <ul class="parts__tied"><li v-for="step in column.nodes" :key="step.key" v-bind="heard(step.key)"><StepCard :step="step" :steps="plan.steps" :drawn="isWide" :usual="usual ? inLocale(usual.why, 'text', locale) : null" /></li></ul>
      <ul v-if="column.alone.length > 0" class="parts__alone"><li v-for="step in column.alone" :key="step.key" v-bind="heard(step.key)"><StepCard :step="step" :steps="plan.steps" :drawn="isWide" :usual="usual ? inLocale(usual.why, 'text', locale) : null" /></li></ul>
    </section>
    <section class="parts__column parts__end">
      <h3 class="parts__title">{{ word('last') }}</h3>
      <div class="joined" v-bind="heard(END)">
        <span class="joined__face" data-face><WhoFace v-if="plan.chief" :who="plan.chief" :size="56" /><span v-else class="joined__open" /></span>
        <div>
          <h4>{{ word('joined') }}</h4>
          <p>{{ isolateFigures(chief ? word('joinedBy', { name: asWritten(chief) }) : word('joinedByNobody')) }} {{ inLocale(decides, 'text', locale) }}.</p>
          <OpenableLink v-if="result" class="joined__way" :to="result">{{ word('result') }}</OpenableLink>
        </div>
      </div>
    </section>
    <p v-if="usual" class="parts__usual"><StateMark v-bind="usual" /></p>
  </div>
</template>

<style scoped>
.none { margin: 0; font-size: var(--type-1); color: var(--text-2); }
.parts { position: relative; display: grid; flex: 1 1 auto; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.parts ul { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.parts__column { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); align-content: start; min-width: 0; }
.parts__title { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); font-weight: var(--weight-text); color: var(--text-2); }
.parts li, .joined { position: relative; min-width: 0; }
.parts__lines { position: absolute; inset-block-start: 0; left: 0; pointer-events: none; overflow: visible; }
.parts__lines path { fill: none; stroke: var(--text-3); stroke-width: 2; stroke-linecap: round; stroke-dasharray: 2 7; transition: opacity var(--time-quick); }
.parts__lines .is-done { stroke: var(--teal); stroke-width: 3; stroke-dasharray: none; }
.is-near .parts__lines path:not(.is-on) { opacity: 0.3; }
.is-near .parts__lines .is-on:not(.is-done) { stroke: var(--text); }
.joined { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: start; gap: var(--space-3); }
.joined__face { display: grid; }
.joined__open { inline-size: 56px; block-size: 56px; border: 2px dashed var(--text-3); border-radius: var(--corner-pill); }
.joined h4 { margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); color: var(--text); }
.joined p { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.joined__way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: var(--weight-name); color: inherit; }
.parts__usual { grid-column: 1 / -1; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.is-wide .parts__usual { grid-row: 4; }
/* One thread through the faces. */
.parts:not(.is-wide) :is(li, .joined)::before { content: ''; position: absolute; z-index: 0; inset-block: 44px calc(-1 * var(--space-5)); inset-inline-start: 19px; border-inline-start: 2px dotted var(--text-3); }
.parts:not(.is-wide) .joined::before { display: none; }
.parts:not(.is-wide) .joined { padding-block-start: 0; }
/* What is tied stands in the first row in every column; what nothing waits for runs under all of it to the end. */
.is-wide { grid-template-columns: repeat(var(--columns), minmax(0, 5fr)) minmax(0, 4fr); grid-template-rows: auto 1fr 0 auto; gap: var(--space-5) var(--space-6); }
.is-wide .parts__column { grid-row: 1 / 4; grid-template-rows: subgrid; align-content: stretch; gap: inherit; }
.is-wide.has-alone { grid-template-rows: auto auto 1fr auto; }
.is-wide ul { align-content: space-evenly; }
.is-wide .joined { grid-row: 2 / -1; align-self: center; grid-template-columns: minmax(0, 1fr); }
</style>
