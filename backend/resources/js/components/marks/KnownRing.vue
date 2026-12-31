<script setup>
/*
 * How far a company is known: a petal for each question about it, set round a ring by the part of the company it asks after. A petal is
 * full once its question is settled, hatched where nobody knows, and a groove while it is open; a bead at its tip says that something was
 * found for it and waits for a word. The one that is asked now stands out of the ring. A petal is found by the mouse, a finger or the
 * arrow keys, and opens its question; at rest the middle says how many are settled.
 */
import { computed, ref, useId } from 'vue';
import FigureText from '../ui/FigureText.vue';
import { fillOf } from '../charts/looks.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** `[{ key, part, name, stands, state, waits, isNow }]`: in the order they stand round the ring, those of one part beside each other. */
    petals: { type: Array, required: true },
    done: { type: Number, required: true },
    /** What stands under the figure in the middle. */
    of: { type: String, required: true },
    label: { type: String, required: true },
});
const emit = defineEmits(['open']);
const { t } = useI18n();
const name = useId();
const near = ref(null);

const PART = 0.7;
const places = computed(() => {
    let at = 0;
    const steps = props.petals.map((one, index) => { if (index > 0) at += one.part === props.petals[index - 1].part ? 1 : 1 + PART; return at; });
    const all = at + 1 + PART;

    return props.petals.map((one, index) => ({ ...one, turn: (steps[index] * 360) / all }));
});
const held = computed(() => props.petals.findIndex(({ key }) => key === near.value));
const read = computed(() => props.petals[held.value] ?? null);
function go(event) {
    if (event.ctrlKey || event.metaKey || event.altKey) return;
    if (['Enter', ' '].includes(event.key) && read.value) { event.preventDefault(); emit('open', read.value.key); return; }
    const end = props.petals.length - 1;
    const step = { ArrowDown: 1, ArrowUp: -1, ArrowLeft: document.dir === 'rtl' ? 1 : -1, ArrowRight: document.dir === 'rtl' ? -1 : 1 }[event.key];
    const to = event.key === 'Home' ? 0 : event.key === 'End' ? end : step === undefined ? null : (held.value + step + end + 1) % (end + 1);
    if (to === null || end < 0) return;
    event.preventDefault();
    near.value = props.petals[to].key;
}
</script>

<template>
  <div class="known">
    <div class="known__drawn">
      <svg viewBox="-112 -112 224 224" role="listbox" tabindex="0" :aria-label="label" :aria-activedescendant="held < 0 ? null : `${name}-${held}`" :class="{ 'is-pointed': read }"
        @keydown="go" @focus="near ??= petals.find(({ isNow }) => isNow)?.key ?? petals[0]?.key ?? null" @blur="near = null" @pointerleave="near = null">
        <g v-for="(one, index) in places" :id="`${name}-${index}`" :key="one.key" role="option" :aria-label="`${one.name} ${one.stands}`" :aria-selected="one.isNow" class="petal" :class="[`petal--${one.state}`, { 'is-now': one.isNow, 'is-near': one.key === near }]"
          :transform="`rotate(${one.turn})`" @pointerenter="near = one.key" @click="emit('open', one.key)">
          <rect x="-7" y="-112" width="14" height="62" class="petal__room" />
          <rect x="-4.5" y="-98" width="9" height="42" rx="4.5" class="petal__mark" :fill="one.state === 'not_known' ? fillOf('hatch', 'plain') : null" />
          <circle v-if="one.waits" cy="-106" r="3.4" class="petal__bead" />
        </g>
      </svg>
      <div class="known__middle" aria-hidden="true">
        <template v-if="read"><span class="known__part">{{ read.partName }}</span><span class="known__name">{{ read.name }}</span></template>
        <template v-else><strong><FigureText :value="String(done)" kind="count" /></strong><span class="known__part">{{ of }}</span></template>
      </div>
    </div>
    <ul class="known__key" aria-hidden="true">
      <li><i class="is-done" />{{ t('strategy.know.onboarding.states.done') }}</li>
      <li v-if="petals.some(({ waits }) => waits)"><i class="is-found" />{{ t('strategy.know.onboarding.states.to_confirm') }}</li>
      <li v-if="petals.some(({ state }) => state === 'not_known')"><svg width="8" height="16"><rect width="8" height="16" rx="4" :fill="fillOf('hatch', 'plain')" /></svg>{{ t('strategy.know.onboarding.states.not_known') }}</li>
      <li v-if="petals.some(({ state }) => ['to_answer', 'to_confirm'].includes(state))"><i />{{ t('strategy.know.onboarding.states.to_answer') }}</li>
    </ul>
  </div>
</template>

<style scoped>
.known { display: grid; justify-items: center; gap: var(--space-3); min-width: 0; }
.known__drawn { position: relative; inline-size: 100%; max-inline-size: 292px; aspect-ratio: 1; }
svg[role] { display: block; inline-size: 100%; block-size: 100%; border-radius: 50%; }
[dir='rtl'] svg[role] { transform: scaleX(-1); }
svg:focus:not(:focus-visible) { outline: none; }
svg:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: var(--space-1); }
.petal { cursor: pointer; }
.petal__room { fill: transparent; }
.petal__mark { transition: fill var(--time-quick), opacity var(--time-quick), transform var(--time-quick); }
.petal:is(.petal--to_answer, .petal--to_confirm) .petal__mark { fill: var(--control); stroke: var(--edge); stroke-width: 1; }
.petal--done .petal__mark { fill: var(--teal-hue); }
.petal__bead { fill: var(--violet-lit); }
.petal.is-now .petal__mark { fill: var(--bone); stroke: none; transform: translateY(-5px); }
.petal.is-now .petal__bead { transform: translateY(-3px); }
.is-pointed .petal:not(.is-near, .is-now) .petal__mark { opacity: 0.45; }
.petal.is-near .petal__mark { stroke: var(--text); stroke-width: 2; }
.known__middle { position: absolute; inset: 27%; display: grid; align-content: center; justify-items: center; gap: var(--space-1); text-align: center; pointer-events: none; }
.known__middle strong { font-size: var(--type-7); line-height: var(--leading-tight); font-weight: var(--weight-lead); color: var(--text); }
.known__part { font-size: var(--type-1); line-height: var(--leading-head); color: var(--text-3); }
.known__name { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 4; font-size: var(--type-1); line-height: var(--leading-head); font-weight: var(--weight-name); color: var(--text); text-wrap: balance; }
.known__key { display: flex; flex-wrap: wrap; justify-content: center; gap: var(--space-1) var(--space-4); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); color: var(--text-2); }
.known__key li { display: inline-flex; align-items: center; gap: var(--space-2); }
.known__key i { inline-size: 8px; block-size: 16px; border-radius: var(--corner-pill); background: var(--control); box-shadow: inset 0 0 0 1px var(--edge); }
.known__key .is-done { background: var(--teal-hue); box-shadow: none; }
.known__key .is-found { block-size: 8px; background: var(--violet-lit); box-shadow: none; }
@media (max-width: 40rem) { .known__drawn { max-inline-size: 256px; } }
</style>
