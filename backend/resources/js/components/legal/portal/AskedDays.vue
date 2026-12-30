<script setup>
/*
 * The days between a question and the day its answer is wanted by, a square each: whole for those gone, hatched for those left, today in a
 * ring, coral after the day it was wanted by. Once it is answered the days it did not need are bare. What the first and the last of them are is
 * said under them, and for a question of one day that is all. Where they are too many to be counted the squares stand close, like a band. Time runs from left to right in both languages.
 */
import { computed, useId } from 'vue';
import { today } from '../../../lib/legalRisk.js';

const props = defineProps({
    /** The day it was asked, and in `begins` what is said of it. */
    from: { type: String, required: true },
    begins: { type: String, required: true },
    /** The day it is wanted by, where there is one. */
    until: { type: String, default: null },
    ends: { type: String, default: null },
    /** The day it was answered. Until then today stands for it. */
    settled: { type: String, default: null },
    /** It is waited for no longer and nobody says since when: its days are bare. */
    isOver: { type: Boolean, default: false },
});

/** The hatching is drawn here and not taken from the document, for it is written in the ink of the block it stands on. */
const hatch = useId();
const MOST = 120;
const dayOf = (value) => Math.round(Date.parse(`${value.slice(0, 10)}T00:00:00Z`) / 86_400_000);
const squares = computed(() => {
    const first = dayOf(props.from);
    const isPast = props.isOver && !props.settled;
    const stop = isPast ? first : dayOf(props.settled ?? today());
    const wanted = props.until ? dayOf(props.until) : null;
    const last = Math.max(first, stop, wanted ?? 0);
    const each = Math.max(1, Math.ceil((last - first + 1) / MOST));

    return Array.from({ length: Math.ceil((last - first + 1) / each) }, (_, n) => first + n * each).map((day) => {
        const isGone = day <= stop;

        return { day, look: isGone ? (wanted !== null && day > wanted ? 'late' : 'gone') : props.settled || isPast ? 'spare' : 'left', isNow: !props.settled && !isPast && stop >= day && stop < day + each };
    });
});
const isMany = computed(() => squares.value.length > 31);
</script>

<template>
  <div class="asked">
    <div v-if="squares.length > 1" class="asked__days" :class="{ 'asked__days--many': isMany }" :style="{ '--n': squares.length }" aria-hidden="true">
      <svg class="asked__hatch"><pattern :id="hatch" width="6" height="6" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="2" height="6" fill="currentColor" /></pattern></svg>
      <i v-for="one in squares" :key="one.day" :class="[`is-${one.look}`, { 'is-now': one.isNow }]"><svg v-if="one.look === 'left'"><rect width="100%" height="100%" :fill="`url(#${hatch})`" /></svg></i>
    </div>
    <div class="asked__ends" :class="{ 'asked__ends--along': squares.length > 1 }"><p>{{ begins }}</p><p v-if="ends">{{ ends }}</p></div>
  </div>
</template>

<style scoped>
.asked { --mark: var(--sky-hue); display: grid; gap: var(--space-2); min-width: 0; container-type: inline-size; }
.asked__days { display: grid; grid-template-columns: repeat(var(--n), minmax(0, 1fr)); gap: var(--space-1); padding: var(--space-1); color: var(--mark); direction: ltr; }
.asked__days svg { display: block; inline-size: 100%; block-size: 100%; }
.asked__days .asked__hatch { position: absolute; inline-size: 0; block-size: 0; }
.asked__days--many { gap: 0; }
.asked__days i { block-size: var(--space-6); border-radius: var(--space-2); background: var(--mark); }
.asked__days--many i { border-inline-end: 1px solid transparent; border-radius: 0; background-clip: padding-box; }
.asked__days .is-late { background: var(--coral-hue); }
.asked__days .is-left { overflow: hidden; background: none; box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--mark) 55%, transparent); }
.asked__days .is-spare { background: none; box-shadow: inset 0 0 0 1px var(--hatch); }
.asked__days .is-now { outline: 2px solid var(--text); outline-offset: 2px; }
.asked .asked__ends { display: grid; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.asked .asked__ends p { margin: 0; font-size: inherit; }
@container (min-width: 25rem) {
    .asked .asked__ends--along { display: flex; justify-content: space-between; gap: var(--space-4); direction: ltr; }
    .asked__ends--along p { unicode-bidi: plaintext; }
}
/* On a block of colour everything takes its ink. */
:global(.block .asked) { --mark: var(--on); }
:global(.block .asked .asked__days .is-late) { background: var(--on); }
</style>
