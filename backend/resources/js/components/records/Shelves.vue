<script setup>
/*
 * What lies in each place, as shelves: a board for a place, and on it one box for a line of stock, two high. A board is pressed to see
 * what lies on it.
 *
 *     <Shelves v-model="warehouse" :label="…" :places="[{ key, name, held }]" :each="(n) => 'one box is n lines'" hue="amber" />
 *
 * A place may bring its `hue`, and then the rows under the drawing tell it by the same one. `held` is the server's own count of the lines of that place. Where there are more than fit one box stands for several, and `each` says so.
 */
import { computed, ref } from 'vue';
import FigureText from '../ui/FigureText.vue';

const props = defineProps({
    label: { type: String, required: true },
    places: { type: Array, required: true },
    hue: { type: String, default: 'amber' },
    each: { type: Function, required: true },
    /** How many boxes the fullest board may have. */
    most: { type: Number, default: 84 },
});
const chosen = defineModel({ type: String, default: null });
const near = ref(null);
const worth = computed(() => { const top = Math.max(1, ...props.places.map(({ held }) => held ?? 0)); return [1, 2, 5, 10, 20, 50, 100, 200, 500, 1000, 5000, 10000].find((n) => top / n <= props.most) ?? 100000; });
const boards = computed(() => props.places.filter(({ held }) => held !== null && held !== undefined).map((one) => ({ ...one, boxes: one.held === 0 ? 0 : Math.max(1, Math.round(one.held / worth.value)) })));
/** How many columns of two the fullest board has: the boxes are as large as lets them stand on one board. */
const cols = computed(() => Math.max(1, ...boards.value.map(({ boxes }) => Math.ceil(boxes / 2))));
const away = (one) => (near.value ?? chosen.value) !== null && (near.value ?? chosen.value) !== one.key;
</script>

<template>
  <div class="shelves" :class="`hue-${hue}`">
    <ul class="shelves__all" :aria-label="label">
      <li v-for="(one, n) in boards" :key="one.key" :class="[one.hue ? `hue-${one.hue}` : null, { 'is-quiet': away(one) }]" :style="{ '--n': n, '--cols': cols }" @pointerenter="near = one.key" @pointerleave="near = null">
        <button type="button" class="shelves__way" :aria-pressed="chosen === one.key" @click="chosen = chosen === one.key ? null : one.key">
          <span class="shelves__name"><bdi>{{ one.name }}</bdi></span>
          <strong class="shelves__held"><FigureText :value="one.held" kind="count" /></strong>
          <span class="shelves__board" aria-hidden="true"><i v-for="box in one.boxes" :key="box" /></span>
        </button>
      </li>
    </ul>
    <p class="shelves__each">{{ each(worth) }}</p>
  </div>
</template>

<style scoped>
.shelves { container-type: inline-size; min-inline-size: 0; }
.shelves__all { display: grid; grid-template-columns: minmax(0, max-content) auto minmax(0, 1fr); gap: var(--space-3) var(--space-4); margin: 0; padding: 0; list-style: none; }
.shelves__all li, .shelves__way { display: grid; grid-column: 1 / -1; grid-template-columns: subgrid; }
.shelves__way { align-items: end; padding: 0; border: 0; background: none; color: inherit; font: inherit; text-align: start; cursor: pointer; }
.shelves__way:focus-visible { outline-offset: 4px; border-radius: var(--corner-small); }
.shelves__name { padding-block-end: var(--space-1); font-size: var(--type-2); font-weight: var(--weight-word); line-height: var(--leading-head); color: var(--text-2); overflow-wrap: anywhere; }
.shelves__held { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); text-align: end; }
.shelves__board { --box: clamp(6px, calc((100cqi - 340px) / var(--cols) - var(--space-1)), 28px); display: grid; grid-template-rows: repeat(2, var(--box)); grid-auto-flow: column; grid-auto-columns: var(--box); gap: var(--space-1); justify-content: start; padding: 0 var(--space-2) var(--space-1); border-block-end: 5px solid var(--rest-lit); border-radius: 0 0 var(--corner-mark) var(--corner-mark); transition: opacity var(--time-quick) var(--spring), border-color var(--time-quick) var(--spring); }
.shelves__board i { border-radius: var(--corner-mark); background: linear-gradient(165deg, var(--hue-lit), var(--hue) 60%); }
/* The boxes step back, the words stay: they are the way to the others. */
.is-quiet .shelves__board { opacity: 0.4; }
[aria-pressed='true'] .shelves__board { border-color: var(--now); }
[aria-pressed='true'] .shelves__name { color: var(--text); font-weight: var(--weight-name); }
@media (hover: hover) { .shelves__way:hover .shelves__name { color: var(--text); text-decoration: underline; text-underline-offset: 4px; } }
.shelves__each { margin: var(--space-2) 0 0; font-size: var(--type-0); color: var(--text-3); }
@media (max-width: 640px) { .shelves__all { grid-template-columns: minmax(0, 1fr) auto; } .shelves__board { grid-column: 1 / -1; --box: min(calc((100cqi - var(--space-4)) / var(--cols) - var(--space-1)), 28px); } }
@media (prefers-reduced-motion: no-preference) { .shelves__board { animation: mark-appear var(--time-slow) var(--spring) calc(var(--n) * 60ms) backwards; } }
</style>
