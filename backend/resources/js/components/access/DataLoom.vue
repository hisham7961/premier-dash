<script setup>
/*
 * What comes into the house, by what it is about: a bead for every set of data, and one broad current for each matter. As much of the
 * current as came on time runs whole; what is late runs beside it hatched, what fails is torn, and what never came is dots.
 *
 *     <DataLoom :groups="[{ key, name, sets: [{ key, name, state: 'on' | 'late' | 'wrong' | 'never' }] }]" :words="{ late, wrong, never, on }" />
 *
 * With `v-model:chosen` each matter is a press: the one that is chosen keeps its light and the others step back.
 */
import { computed, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';

const props = defineProps({ groups: { type: Array, required: true }, words: { type: Object, required: true } });
const chosen = defineModel('chosen', { type: String, default: undefined });
const presses = computed(() => chosen.value !== undefined);
const id = useId();
const STATES = ['on', 'late', 'wrong', 'never'];
const ROW = 58;
const way = ref(null);
const names = ref(null);
const wide = ref(320);
const middles = ref([]);
let sized = null;
function measure() {
    if (!way.value?.clientWidth || !names.value?.children) return;
    wide.value = way.value.clientWidth;
    middles.value = [...names.value.children].map((one) => one.offsetTop + one.offsetHeight / 2);
}
onMounted(() => {
    measure();
    if (typeof ResizeObserver === 'undefined') return;
    sized = new ResizeObserver(measure);
    sized.observe(way.value);
    sized.observe(names.value);
});
onBeforeUnmount(() => sized?.disconnect());
watch(() => props.groups, measure, { flush: 'post' });

const middleOf = (i) => middles.value[i] ?? i * ROW + ROW / 2;
const high = computed(() => middleOf(props.groups.length - 1) + ROW / 2);
const all = computed(() => props.groups.reduce((sum, { sets }) => sum + sets.length, 0));
/** So broad that they stand on each other's shoulders where they come in, and none is lost where it begins. */
const broad = (many) => 5 + (many / Math.max(1, all.value)) * 74;
const bands = computed(() => {
    const total = props.groups.reduce((sum, { sets }) => sum + broad(sets.length) + 3, 0);
    let to = high.value / 2 - total / 2;

    return props.groups.flatMap(({ key, sets }, i) => {
        const whole = broad(sets.length);
        let at = -whole / 2;
        const middle = to + whole / 2;
        to += whole + 3;

        return STATES.map((state) => ({ state, of: sets.filter((one) => one.state === state).length })).filter(({ of }) => of > 0).map(({ state, of }) => {
            const w = (whole * of) / sets.length;
            const [from, end] = [middleOf(i) + at + w / 2, middle + at + w / 2];
            at += w;

            return { key: `${key}${state}`, of: key, state, w, d: `M0 ${from.toFixed(1)}C${(wide.value * 0.45).toFixed(1)} ${from.toFixed(1)} ${(wide.value * 0.5).toFixed(1)} ${end.toFixed(1)} ${wide.value} ${end.toFixed(1)}` };
        });
    });
});
const shown = computed(() => STATES.filter((state) => props.groups.some(({ sets }) => sets.some((one) => one.state === state))));
</script>

<template>
  <div class="loom">
    <div class="loom__in">
      <ul ref="names" class="loom__names">
        <li v-for="group in groups" :key="group.key" :class="{ 'is-chosen': presses && chosen === group.key }">
          <button v-if="presses" type="button" class="loom__name" :aria-pressed="String(chosen === group.key)" @click="chosen = chosen === group.key ? null : group.key">{{ group.name }}</button>
          <span v-else class="loom__name">{{ group.name }}</span>
          <span class="loom__sets"><i v-for="one in group.sets" :key="one.key" class="loom__bead" :class="`loom__bead--${one.state}`" :title="`${one.name}: ${words[one.state]}`" /></span>
        </li>
      </ul>
      <div ref="way" class="loom__ways" aria-hidden="true">
        <svg :width="wide" :height="high" :viewBox="`0 0 ${wide} ${high}`">
          <defs>
            <linearGradient :id="`${id}g`" gradientUnits="userSpaceOnUse" x1="0" :x2="wide" y1="0" y2="0"><stop offset="0" class="loom__a" /><stop offset="1" class="loom__b" /></linearGradient>
            <pattern :id="`${id}h`" width="9" height="9" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="9" height="9" class="loom__rest" /><rect width="4" height="9" class="loom__line" /></pattern>
          </defs>
          <path v-for="one in bands" :key="one.key" :d="one.d" class="loom__way" :class="[`loom__way--${one.state}`, { 'is-back': chosen && chosen !== one.of }]" :stroke-width="one.state === 'never' ? 3 : one.w" :stroke="one.state === 'on' ? `url(#${id}g)` : one.state === 'late' ? `url(#${id}h)` : null" />
        </svg>
      </div>
      <span class="loom__house" aria-hidden="true"><svg viewBox="0 0 40 40"><path d="M14 33V8h8.5a8 8 0 0 1 0 16H14" /></svg></span>
    </div>
    <ul class="loom__key"><li v-for="state in shown" :key="state"><i class="loom__bead" :class="`loom__bead--${state}`" aria-hidden="true" />{{ words[state] }}</li></ul>
  </div>
</template>

<style scoped>
.loom { container-type: inline-size; display: grid; gap: var(--space-4); }
.loom__in { display: grid; grid-template-columns: minmax(0, max-content) minmax(40px, 1fr) auto; align-items: center; }
.loom__names { position: relative; display: grid; margin: 0; padding: 0; list-style: none; }
.loom__names li { position: relative; display: grid; align-content: center; gap: var(--space-1); min-block-size: 58px; padding-inline-end: var(--space-3); }
.loom__name { font-size: var(--type-2); font-weight: var(--weight-word); line-height: var(--leading-head); }
button.loom__name { position: static; padding: 0; border: 0; background: none; color: inherit; font-family: inherit; text-align: start; cursor: pointer; }
/* The whole of a matter is the press. */
button.loom__name::after { content: ''; position: absolute; inset: 0 calc(-1 * var(--space-2)) 0 calc(-1 * var(--space-3)); border-radius: var(--corner-inner); }
button.loom__name:hover::after { background: color-mix(in srgb, var(--text) 5%, transparent); }
.is-chosen > button.loom__name::after { background: color-mix(in srgb, var(--text) 9%, transparent); }
button.loom__name:focus-visible { outline: none; }
button.loom__name:focus-visible::after { outline: 2px solid var(--text); }
.loom__way { transition: stroke-opacity var(--time-quick) var(--spring); }
.loom__way.is-back { stroke-opacity: 0.25; }
.loom__sets { display: flex; flex-wrap: wrap; gap: var(--space-1); max-inline-size: 190px; }
.loom__ways { align-self: stretch; min-inline-size: 0; overflow: hidden; }
.loom__ways svg { display: block; }
html[dir='rtl'] .loom__ways svg { transform: scaleX(-1); }
.loom__way { fill: none; }
.loom__way--wrong { stroke: var(--coral-hue); stroke-dasharray: 90 26; }
.loom__way--never { stroke: var(--text-3); stroke-dasharray: 0.1 9; stroke-linecap: round; }
.loom__a { stop-color: var(--teal-hue); }
.loom__b { stop-color: var(--aqua-hue); }
.loom__rest { fill: color-mix(in srgb, var(--amber-hue) 26%, transparent); }
.loom__line { fill: var(--amber-hue); }
.loom__bead { flex: none; inline-size: 12px; block-size: 12px; border-radius: var(--corner-pill); background: var(--teal-hue); }
.loom__bead--late { background: var(--amber-hue); }
.loom__bead--wrong { background: var(--coral-hue); }
.loom__bead--never { background: transparent; box-shadow: inset 0 0 0 1.5px var(--text-3); }
.loom__house { display: grid; place-items: center; inline-size: 96px; block-size: 96px; border-radius: var(--corner-tile); background: var(--teal-fill); color: var(--teal-on); }
.loom__house svg { inline-size: 58px; }
.loom__house path { fill: none; stroke: currentColor; stroke-width: 6.4; stroke-linecap: round; stroke-linejoin: round; }
.loom__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: 0; padding: 0; color: var(--text-2); font-size: var(--type-1); list-style: none; }
.loom__key li { display: flex; align-items: center; gap: var(--space-2); }
@container (max-width: 520px) { .loom__in { grid-template-columns: minmax(0, 3fr) minmax(40px, 2fr) auto; } .loom__house { inline-size: 60px; block-size: 60px; border-radius: var(--corner-inner); } .loom__house svg { inline-size: 36px; } }
</style>
