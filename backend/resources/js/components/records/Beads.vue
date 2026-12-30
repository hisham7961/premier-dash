<script setup>
/*
 * How many there are of each kind, one bead for one record: countable things are drawn as things. A group is pressed to turn the register
 * into its rows.
 *
 *     <Beads v-model="state" :label="…" :groups="[{ key, name, held, hue, isOpen, part: { held, hue, name } }]" picks />
 *
 * `held` is the server's own count. Where there are more than fit one bead stands for several, and `each` says so in the caller's words.
 * The groups keep one line: where they do not fit beside each other the beads grow smaller and stand deeper.
 * `isOpen` leaves the beads hollow: what is still to come. `part` colours some of the group's beads, the late ones among those that wait.
 */
import { computed, ref } from 'vue';
import FigureText from '../ui/FigureText.vue';
import { useWidth } from '../charts/width.js';

const props = defineProps({
    label: { type: String, required: true },
    groups: { type: Array, required: true },
    picks: { type: Boolean, default: false },
    /** One of them is always chosen, as with views: the chosen keeps its colour and the others step back. */
    always: { type: Boolean, default: false },
    /** How many beads there may be in all. */
    most: { type: Number, default: 320 },
    /** How many stand under each other. */
    deep: { type: Number, default: 6 },
    /** `(n) => 'one bead is n movements'` */
    each: { type: Function, default: null },
});
const chosen = defineModel({ type: String, default: null });
const near = ref(null);
const all = computed(() => props.groups.reduce((sum, one) => sum + (one.held ?? 0), 0));
/** So few that each can be drawn large. */
const FEW = 24;
const worth = computed(() => [1, 2, 5, 10, 20, 50, 100, 200, 500, 1000, 5000, 10000].find((n) => all.value / n <= props.most) ?? 100000);
const drawn = computed(() => props.groups.filter((one) => one.held !== null && one.held !== undefined).map((one) => ({ ...one, beads: one.held === 0 ? 0 : Math.max(1, Math.round(one.held / worth.value)), marked: one.part?.held ? Math.max(1, Math.round(one.part.held / worth.value)) : 0 })));
const host = ref(null);
const width = useWidth(host, 0);
/* The first size at which the groups stand beside each other; a name has the room of about a hundred pixels whatever it holds. */
const BESIDE = 24, BETWEEN = 4, NAME = 104;
const sized = computed(() => {
    const line = (bead, deep) => drawn.value.reduce((sum, { beads }) => sum + Math.max(NAME, Math.ceil(beads / deep) * (bead + BETWEEN)), (drawn.value.length - 1) * BESIDE);
    if (all.value <= FEW || width.value === 0) return { deep: props.deep, bead: null };
    for (const [bead, deep] of [[13, props.deep], [11, props.deep + 1], [10, props.deep + 2], [9, props.deep + 3], [8, props.deep + 4], [7, props.deep + 6]]) if (line(bead, deep) <= width.value) return { deep, bead };
    return { deep: props.deep + 6, bead: 7 };
});
const pick = (one) => { chosen.value = chosen.value === one.key ? null : one.key; };
</script>

<template>
  <div ref="host" class="beads" :style="sized.bead ? { '--bead': `${sized.bead}px` } : null" :class="{ 'beads--always': always, 'beads--few': all <= FEW }">
    <ul class="beads__row" :aria-label="label" :style="{ '--deep': all > FEW ? sized.deep : all > 8 ? 2 : 1 }">
      <li v-for="one in drawn" :key="one.key" class="beads__group" :class="[`hue-${one.hue}`, { 'is-quiet': (near !== null && near !== one.key) || (near === null && chosen !== null && chosen !== one.key) }]" :style="{ '--c': `var(--${one.part?.hue ?? one.hue}-hue)`, '--d': `var(--${one.part?.hue ?? one.hue}-ink)` }" @pointerenter="near = one.key" @pointerleave="near = null">
        <component :is="picks ? 'button' : 'div'" :type="picks ? 'button' : null" class="beads__way" :class="{ 'is-lit': chosen === one.key }" :aria-pressed="picks ? chosen === one.key : null" @click="picks ? pick(one) : null">
          <span class="beads__say"><strong><FigureText :value="one.held" kind="count" /></strong><span>{{ one.name }}</span><em v-if="one.part?.held"><FigureText :value="one.part.held" kind="count" />{{ ' ' }}{{ one.part.name }}</em></span>
          <span class="beads__field" aria-hidden="true"><i v-for="n in one.beads" :key="n" :class="{ 'is-open': one.isOpen, 'is-marked': n <= one.marked }" /></span>
        </component>
      </li>
    </ul>
    <p v-if="each" class="beads__each">{{ each(worth) }}</p>
  </div>
</template>

<style scoped>
.beads { --bead: 13px; display: flex; flex-direction: column; justify-content: flex-end; min-inline-size: 0; }
.beads--few { --bead: 30px; }
.beads--few .beads__row { justify-content: space-between; }
.beads__row { display: flex; flex-wrap: wrap; align-items: flex-end; gap: var(--space-3) var(--space-5); margin: 0; padding: 0; list-style: none; }
.beads__group { min-inline-size: 0; transition: opacity var(--time-quick) var(--spring); }
/* The beads step back, the words stay: they are the way to the others. */
.beads__group.is-quiet { opacity: 1; }
.beads__group.is-quiet .beads__field { opacity: 0.45; }
.beads__way { display: grid; gap: var(--space-2); padding: 0; border: 0; background: none; color: inherit; font: inherit; text-align: start; }
button.beads__way { cursor: pointer; }
.beads__way:focus-visible { outline-offset: 5px; }
.beads__say { display: grid; gap: 0; font-size: var(--type-1); color: var(--text-2); white-space: nowrap; }
.beads__say strong { font-size: var(--figure-middle); line-height: var(--leading-tight); font-weight: var(--weight-lead); color: var(--text); }
.beads__say em { font-size: var(--type-0); font-style: normal; font-weight: var(--weight-name); color: var(--d); }
.beads__field { display: grid; grid-template-rows: repeat(var(--deep), var(--bead)); grid-auto-flow: column; grid-auto-columns: var(--bead); gap: var(--space-1); justify-content: start; }
.beads__field i { border-radius: var(--corner-pill); background: var(--hue); }
.beads__field .is-open { background: none; box-shadow: inset 0 0 0 2.5px var(--hue); }
.beads__field .is-marked { background: var(--c); box-shadow: none; }
.beads:not(.beads--always) .is-lit .beads__field i:not(.is-marked) { background: var(--now); box-shadow: none; }
.is-lit .beads__say span { font-weight: var(--weight-name); color: var(--text); }
@media (hover: hover) { button.beads__way:hover .beads__say > span { text-decoration: underline; text-underline-offset: 4px; } }
.beads__each { margin: var(--space-2) 0 0; font-size: var(--type-0); color: var(--text-3); }
@media (max-width: 640px) { .beads__field { grid-template-rows: none; grid-auto-flow: row; grid-template-columns: repeat(auto-fill, 11px); grid-auto-rows: 11px; gap: var(--space-1); } .beads__group { flex: 1 1 100%; } .beads--few .beads__group { flex: 1 1 30%; } .beads--few .beads__field { grid-template-columns: repeat(auto-fill, 22px); grid-auto-rows: 22px; } .beads__way { inline-size: 100%; } }
@media (prefers-reduced-motion: no-preference) { .beads__field { animation: mark-appear var(--time-slow) var(--spring) backwards; } }
</style>
