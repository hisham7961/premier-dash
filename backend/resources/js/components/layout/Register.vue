<script setup>
/*
 * A register: how many rows stand under the present narrowing, the few of them that are not ordinary, the one bar that
 * narrows it, and then the rows.
 *
 *     <Register :label="t('orders.title')" :noun="t('orders.title')" :held="686" :notes="[…]"
 *               :lenses="lenses" :on="lens" @lens="go">
 *         <template #acts>…</template>
 *         <template #bar><FilterBar … /></template>
 *         <ListAndReading … />
 *         <template #foot><TablePager … /></template>
 *     </Register>
 *
 * What leads is not the first page of rows. It is the count, and beside it the exception: the rows somebody has to do
 * something about, with the press that turns the register into them. A lens is a narrowing the server itself knows; one
 * whose count nobody can state honestly carries none rather than a guess.
 *
 * `notes` is what changes how the rows are read — which states are in the list, what the amounts are in — in one line,
 * the rest a press away.
 */
import { computed } from 'vue';
import FigureText from '../ui/FigureText.vue';
import NoteLine from '../ui/NoteLine.vue';

const props = defineProps({
    /** What the list is called for whoever cannot see it. */
    label: { type: String, required: true },
    /** The word for one row's kind, over the count. */
    noun: { type: String, required: true },
    /** How many rows the present narrowing holds, as the server counted them. */
    held: { type: Number, default: null },
    /** What changes how the rows are read: the states included, what the amounts are in. */
    notes: { type: Array, default: () => [] },
    /**
     * The rows that are not ordinary: `{ key, label, held, lens }`. `held` is the server's own count and is left out
     * where there is none. Standing on the signal while it holds anything.
     */
    exception: { type: Object, default: null },
    /** The narrowings worth a press: `[{ key, label, held }]`. The first is the whole register. */
    lenses: { type: Array, default: () => [] },
    /** Which of them is on. */
    on: { type: String, default: null },
});
const emit = defineEmits(['lens']);

const leads = computed(() => props.exception !== null && (props.exception.held ?? 0) > 0);

/*
 * A count that has not arrived yet is not a count that cannot be had. Until the server answers, the place the figure
 * will take is held open and says nothing; "not available" is reserved for a figure the server itself refused, and
 * printing it over every register for the second the request takes would teach the reader to disbelieve it.
 */
const counted = computed(() => props.held !== null && props.held !== undefined);
const exceptionCounted = computed(() => props.exception !== null && props.exception.held !== null && props.exception.held !== undefined);
</script>

<template>
  <section class="reg" :aria-label="label">
    <header class="reg__head">
      <div class="reg__held">
        <p class="reg__noun">{{ noun }}</p>
        <p class="reg__count">
          <FigureText v-if="counted" :value="held" kind="count" />
          <span v-else class="reg__coming" aria-hidden="true" />
        </p>
        <NoteLine v-if="notes.filter(Boolean).length > 0" class="reg__notes" :notes="notes" />
      </div>
      <!--
          The exception leads, and it leads by standing on the signal rather than by being drawn larger than the count it
          is a part of. Where nothing is waiting it is still said, quietly, because "none" is an answer.
      -->
      <component
        :is="exception.lens === undefined || !leads ? 'div' : 'button'" v-if="exception && exceptionCounted"
        :type="exception.lens === undefined || !leads ? null : 'button'"
        class="reg__wait" :class="{ 'on-signal': leads, 'reg__wait--press': leads && exception.lens !== undefined }"
        @click="leads && exception.lens !== undefined ? emit('lens', exception.lens) : null"
      >
        <span class="reg__noun">{{ exception.label }}</span>
        <span class="reg__count reg__count--wait"><FigureText :value="exception.held" kind="count" /></span>
      </component>
      <div v-if="$slots.acts" class="reg__acts"><slot name="acts" /></div>
    </header>

    <div v-if="lenses.length > 0 || $slots.bar" class="reg__narrow">
      <div v-if="lenses.length > 0" class="reg__lenses" role="group" :aria-label="label">
        <button
          v-for="lens in lenses" :key="lens.key" type="button" class="reg__lens"
          :class="{ 'reg__lens--on': lens.key === on }" :aria-pressed="lens.key === on"
          @click="emit('lens', lens.key)"
        >{{ lens.label }}{{ ' ' }}<span v-if="lens.held !== null && lens.held !== undefined" class="reg__many"><FigureText :value="lens.held" kind="count" /></span></button>
      </div>
      <div v-if="$slots.bar" class="reg__bar"><slot name="bar" /></div>
    </div>

    <div class="reg__rows"><slot /></div>
    <footer v-if="$slots.foot" class="reg__foot"><slot name="foot" /></footer>
  </section>
</template>

<style scoped>
.reg {
    --table-inset: var(--space-5);
    --control-ground: var(--up);
    min-width: 0;
    overflow: clip;
    background: linear-gradient(165deg, var(--tile-a), var(--tile-b));
    border-radius: var(--corner-tile);
    box-shadow: inset 0 0 0 1px var(--rim-b), inset 0 1px 0 var(--rim-a), var(--tile-shade);
    color: var(--text);
}
.reg__head { display: flex; flex-wrap: wrap; align-items: flex-start; gap: var(--space-4) var(--space-6); padding: var(--space-5) var(--table-inset) var(--space-4); }
.reg__held { flex: 1 1 16rem; min-width: 0; }
.reg__noun { margin: 0; font-size: var(--type-1); color: var(--text-3); }
.reg__count { margin: 0; font-size: var(--type-6); font-weight: 750; letter-spacing: -0.04em; line-height: var(--leading-tight); }
.reg__notes { margin-block-start: var(--space-2); }
.reg__wait {
    flex: 0 1 auto;
    display: block;
    padding: var(--space-3) var(--space-4);
    border: 0;
    border-radius: var(--corner-inner);
    font: inherit;
    text-align: start;
}
/* The place a figure will take, while it is on its way: the line keeps its height so nothing under it jumps. */
.reg__coming { display: inline-block; inline-size: 3ch; block-size: 0.62em; border-radius: var(--corner-mark); background: var(--up); }
/*
 * Nothing waiting has no ground of its own: the signal is for the one thing on the screen that wants somebody. The ink
 * is left alone where the signal is under it, because the signal names its own: a button that reset its colour to the
 * page's took the page's light ink onto a citron ground, and the figure the block exists to show could not be read.
 */
.reg__wait:not(.on-signal) { background: none; color: inherit; }
.reg__wait--press { cursor: pointer; }
.reg__wait .reg__noun { display: block; }
.reg__count--wait { display: block; font-size: var(--type-5); }
.reg__wait--press:hover .reg__count--wait { text-decoration: underline; }
.reg__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-inline-start: auto; }

.reg__narrow { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-3) var(--space-4); padding: var(--space-3) var(--table-inset); border-block-start: 1px solid var(--line); }
.reg__lenses { display: flex; flex-wrap: wrap; gap: var(--space-1); min-width: 0; }
.reg__lens {
    display: inline-flex;
    align-items: center;
    gap: var(--space-2);
    min-height: 44px;
    padding-inline: var(--space-4);
    border: 0;
    border-radius: var(--corner-pill);
    background: none;
    color: var(--text-2);
    font: inherit;
    font-size: var(--type-1);
    cursor: pointer;
    transition: background-color var(--time-quick) var(--spring), color var(--time-quick) var(--spring);
}
.reg__lens:hover { background: var(--control); color: var(--text); }
.reg__lens--on { background: var(--bone); color: var(--on-bone); }
.reg__many { font-size: var(--type-0); }
.reg__bar { flex: 1 1 20rem; min-width: 0; }

.reg__rows { min-width: 0; border-block-start: 1px solid var(--line); }
.reg__foot { padding: var(--space-3) var(--table-inset); border-block-start: 1px solid var(--edge); }

@media (max-width: 640px) {
    .reg { --table-inset: var(--space-4); }
    .reg__head { gap: var(--space-3); }
    .reg__wait { flex: 1 1 100%; }
    .reg__count { font-size: var(--type-5); }
    .reg__count--wait { font-size: var(--type-4); }
}
</style>
