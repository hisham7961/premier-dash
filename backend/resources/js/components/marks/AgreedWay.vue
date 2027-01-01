<script setup>
/*
 * How a piece of work is meant to go: its steps in their order, what each of them is, and under them what may pass from one to another. A
 * stretch between two steps is full where it is work and hatched where it is waiting; where nobody said which, it is a thread. A time that was
 * agreed runs under the steps it is for, a bracket with its hours, hatched while it is only proposed. In a narrow place the steps run down the
 * page and the brackets beside them.
 *
 *     <AgreedWay :steps="[{ key, name, says, look: 'usual' | 'edge' | 'left' | 'over' }]" :between="['work' | 'wait' | null]"
 *                :times="[{ key, from: 0, to: 3, says }]" :label="…" />
 */
import { computed, ref } from 'vue';
import Stretch from './Stretch.vue';
import { useWidth } from '../charts/width.js';

const props = defineProps({
    /** `edge` is where it begins or is done, `left` one that may be left out, `over` one that ends it early or says that it failed. */
    steps: { type: Array, required: true },
    /** What passes after each step but the last. */
    between: { type: Array, default: () => [] },
    times: { type: Array, default: () => [] },
    label: { type: String, required: true },
    /** Nobody approved it yet. */
    waits: { type: Boolean, default: false },
    hue: { type: String, default: 'teal' },
});
const host = ref(null);
const width = useWidth(host, 820);
/** The least room a step needs for its name beside the next one. */
const LEAST = 74;
const runsDown = computed(() => width.value / Math.max(1, props.steps.length) < LEAST);
const placed = computed(() => props.times.map((one, lane) => ({ ...one, lane, from: Math.min(one.from, one.to), over: Math.abs(one.to - one.from) + 1 })));
const LINKS = { work: 'full', wait: 'open' };
</script>

<template>
  <div ref="host" class="agreed" :class="[`hue-${hue}`, { 'agreed--down': runsDown }]" :style="{ '--steps': steps.length, '--lanes': times.length }">
    <ol class="agreed__steps" :aria-label="label">
      <li v-for="(one, n) in steps" :key="one.key" :class="`is-${one.look}`" :style="{ '--n': n + 1 }">
        <span class="agreed__bead" aria-hidden="true" />
        <span v-if="n < steps.length - 1" class="agreed__link" :class="{ 'agreed__link--thread': !LINKS[between[n]] }" aria-hidden="true"><Stretch v-if="LINKS[between[n]]" :look="LINKS[between[n]]" :hue="hue" :round="4" /></span>
        <p class="agreed__name"><bdi>{{ one.name }}</bdi><small v-if="one.says">{{ one.says }}</small></p>
      </li>
    </ol>
    <ul v-if="placed.length > 0" class="agreed__times">
      <li v-for="one in placed" :key="one.key" :style="{ '--from': one.from + 1, '--over': one.over, '--lane': one.lane + 1 }">
        <span>{{ one.says }}</span><i aria-hidden="true"><Stretch :look="waits ? 'open' : 'full'" :hue="hue" :round="5" /></i>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.agreed { --bead: 22px; display: grid; gap: var(--space-5); }
.agreed ol, .agreed ul { margin: 0; padding: 0; list-style: none; }
.agreed p { margin: 0; }
.agreed__steps { display: grid; grid-template-columns: repeat(var(--steps), minmax(0, 1fr)); }
.agreed__steps li { position: relative; display: grid; align-content: start; justify-items: center; gap: var(--space-3); padding-inline: var(--space-1); text-align: center; }
.agreed__bead { z-index: 1; inline-size: var(--bead); block-size: var(--bead); border-radius: 50%; border: 5px solid var(--hue); background: var(--tile); }
.is-edge .agreed__bead { background: var(--hue); }
.is-left .agreed__bead { border: 2px dashed var(--hue); }
.is-over .agreed__bead { border-color: var(--coral); border-radius: 5px; }
.agreed__link { position: absolute; inset-block-start: calc(var(--bead) / 2 - 5px); inset-inline-start: calc(50% + var(--bead) / 2 + 3px); inline-size: calc(100% - var(--bead) - 6px); block-size: 10px; }
.agreed__link > * { block-size: 100%; }
.agreed__link--thread { block-size: 2px; margin-block-start: 4px; background: color-mix(in srgb, var(--hue) 45%, transparent); }
.agreed__name { font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.agreed__name small { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); font-weight: 400; color: var(--text-2); }
.agreed__times { display: grid; grid-template-columns: repeat(var(--steps), minmax(0, 1fr)); gap: var(--space-3) 0; }
.agreed__times li { grid-column: var(--from) / span var(--over); grid-row: var(--lane); display: grid; gap: var(--space-1); justify-items: center; margin-inline: calc(50% / var(--over)); font-size: var(--type-1); font-weight: var(--weight-figure); line-height: var(--leading-head); text-align: center; }
.agreed__times i { inline-size: 100%; block-size: 12px; }
.agreed__times i > * { block-size: 100%; }

/* However broad the place is, the times stay beside the steps they are for. */
.agreed--down { grid-template-columns: minmax(0, 18rem) calc(var(--lanes) * 40px); justify-content: start; gap: 0; }
.agreed--down ol { grid-template-columns: minmax(0, 1fr); grid-auto-rows: minmax(52px, 1fr); }
.agreed--down ol li { grid-template-columns: var(--bead) minmax(0, 1fr); align-items: start; justify-items: start; gap: var(--space-3); padding: 0; text-align: start; }
.agreed--down .agreed__link { inset-block-start: calc(var(--bead) + 3px); inset-inline-start: calc(var(--bead) / 2 - 5px); inline-size: 10px; block-size: calc(100% - var(--bead) - 6px); }
.agreed--down .agreed__link--thread { inline-size: 2px; margin: 0; margin-inline-start: 4px; }
.agreed--down .agreed__times { grid-template: repeat(var(--steps), minmax(52px, 1fr)) / repeat(var(--lanes), 40px); gap: 0; }
.agreed--down .agreed__times li { grid-column: var(--lane); grid-row: var(--from) / span var(--over); grid-template-columns: auto 10px; align-items: stretch; justify-content: end; justify-items: stretch; gap: var(--space-1); margin: 0; margin-block: 0 calc(52px - var(--bead)); }
.agreed--down .agreed__times span { writing-mode: vertical-rl; white-space: nowrap; }
.agreed--down .agreed__times i { inline-size: 10px; block-size: 100%; }
</style>
