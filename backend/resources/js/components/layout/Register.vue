<script setup>
/*
 * A register: how many rows stand under the present narrowing, the few of them that are not ordinary, the one bar that
 * narrows it, and then the rows.
 *
 *     <Register :label="t('orders.title')" :noun="t('orders.title')" :held="686" :notes="[…]" drawn="…"
 *               :lenses="lenses" :on="lens" @lens="go">
 *         <template #drawing><Horizon … /></template>
 *         <template #second>…</template>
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
 * The head is the leading piece of the page. With a `drawing` it is tall and the list's own figures stand in it (`records/Horizon`,
 * `records/Beads`): pressed, they narrow the register too. A `second` figure stands at its end, and the exception then grips into the
 * corner under it. Without a drawing the head is one low piece and the exception stands beside it. `views` are the other ways the page has of telling
 * the same thing, before the lenses. The rows of a list beside its record
 * are pieces of their own; a table has one panel.
 *
 * `notes` is what changes how the rows are read — which states are in the list, what the amounts are in — in one line,
 * the rest a press away.
 */
import { computed, ref, useSlots } from 'vue';
import FigureText from '../ui/FigureText.vue';
import NoteLine from '../ui/NoteLine.vue';
import Piece from './Piece.vue';
import UiIcon from '../UiIcon.vue';
import { useGripping } from '../../composables/useGripping.js';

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
     * The rows that are not ordinary: `{ key, label, held, lens, hue }`. `held` is the server's own count and is left out
     * where there is none. A block of the signal while it holds anything, or of its `hue` where the
     * matter has one of its own: what is owed is coral.
     */
    exception: { type: Object, default: null },
    /** The matter of the leading piece: black, unless a page has one block of colour lead (customers: orchid). */
    hue: { type: String, default: 'ink' },
    /** What the drawing in the head is of: one line above it. */
    drawn: { type: String, default: null },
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
const slots = useSlots();
/* Asked while drawing: what stands in the slots of a page may come and go with its answers. */
const isTall = () => Boolean(slots.drawing);
const isCounted = computed(() => props.exception !== null && props.exception.held !== null && props.exception.held !== undefined);
/** The exception stands in the corner of the head where a second figure stands over it, and is a press where it narrows the list. */
const grips = () => isTall() && isCounted.value && Boolean(slots.second);
/** Its corner is taken out for the round button where it is tall enough to have one. */
const isTurned = () => isWide.value || !isTall();
const presses = computed(() => leads.value && props.exception.lens !== undefined);
const head = ref(null);
const isWide = useGripping(head);
const CORNER = [320, 138];
const BUTTON = [64, 64];
</script>

<template>
  <section class="reg" :aria-label="label">
    <header ref="head" class="reg__head" :class="{ 'is-wide': isWide, 'reg__head--tall': isTall(), 'reg__head--grips': grips(), 'reg__head--waits': exception && isCounted }">
      <Piece :hue="hue" class="reg__lead" :grips="grips() ? { be: CORNER } : {}">
        <div class="reg__held">
          <p class="reg__noun">{{ noun }}</p>
          <p class="reg__count">
            <FigureText v-if="counted" :value="held" kind="count" />
            <span v-else class="reg__coming" aria-hidden="true" />
          </p>
          <NoteLine v-if="notes.filter(Boolean).length > 0" class="reg__notes" :notes="notes" />
        </div>
        <div v-if="isTall()" class="reg__drawing">
          <p v-if="drawn" class="reg__drawn">{{ drawn }}</p>
          <slot name="drawing" />
        </div>
        <div v-if="$slots.second" class="reg__second"><slot name="second" /></div>
        <div v-if="$slots.acts" class="reg__acts"><slot name="acts" /></div>
      </Piece>
      <!--
          The exception leads by being the one block of the signal rather than by being drawn larger than the count it
          is a part of. Where nothing is waiting it is still said, quietly, because "none" is an answer.
      -->
      <component
        :is="presses ? 'button' : 'div'" v-if="exception && isCounted" :type="presses ? 'button' : null"
        class="reg__wait" :class="{ 'reg__wait--press': presses }"
        @click="presses ? emit('lens', exception.lens) : null"
      >
        <Piece :hue="leads ? exception.hue ?? 'lime' : null" class="reg__block" :cuts="presses && isTurned() ? { te: BUTTON } : {}">
          <span class="reg__noun">{{ exception.label }}</span>
          <span class="reg__count reg__count--wait"><FigureText :value="exception.held" kind="count" /></span>
          <span v-if="presses && !isTurned()" class="reg__on reg__on--in" aria-hidden="true"><UiIcon name="opens" class="mirror" :size="20" /></span>
          <template v-if="presses && isTurned()" #cut><span class="reg__on" aria-hidden="true"><UiIcon name="opens" class="mirror" :size="20" /></span></template>
        </Piece>
      </component>
    </header>

    <div v-if="lenses.length > 0 || $slots.bar || $slots.views" class="reg__narrow">
      <slot name="views" />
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
.reg { --table-inset: var(--space-5); --control-ground: var(--tile); display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--frame-gap); min-width: 0; color: var(--text); }

.reg__head { position: relative; display: flex; flex-wrap: wrap; gap: var(--frame-gap); min-width: 0; }
.reg__lead { flex: 1 1 24rem; display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-3) var(--space-6); min-block-size: 124px; padding: var(--space-4) var(--space-5); }
.reg__held { flex: 1 1 14rem; min-width: 0; }
.reg__noun { margin: 0; font-size: var(--type-2); font-weight: var(--weight-word); color: var(--text-2); }
.reg__count { margin: 0; font-size: var(--figure-lead); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.reg__notes { margin-block-start: var(--space-1); }
.reg__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-inline-start: auto; }
/* The place a figure will take, while it is on its way: the line keeps its height so nothing under it jumps. */
.reg__coming { display: inline-block; inline-size: 3ch; block-size: 0.62em; border-radius: var(--corner-mark); background: var(--up); }

/* What wants somebody. Where nothing waits it is a piece like the others. */
.reg__wait { flex: none; display: grid; inline-size: 310px; padding: 0; border: 0; border-radius: var(--corner-tile); background: none; color: inherit; font: inherit; text-align: start; }
.reg__wait--press { cursor: pointer; }
.reg__block { display: flex; flex-direction: column; justify-content: space-between; padding: var(--space-4) var(--space-5); }
.is-wide .reg__block .reg__noun { padding-inline-end: var(--space-7); font-weight: var(--weight-name); color: inherit; }
.reg__on { display: grid; place-items: center; border-radius: var(--corner-pill); background: var(--bone); color: var(--on-bone); transition: transform var(--time-quick) var(--spring); }
.reg__on--in { inline-size: 44px; block-size: 44px; margin-inline-start: auto; }
/* On black ground a black button has no edge: there it is of the block it belongs to. */
html[data-theme='dark'] .is-wide .reg__on { background: linear-gradient(var(--fill-a), var(--fill-b)); color: var(--on); }
@media (hover: hover) { .reg__wait--press:hover .reg__on { transform: scale(1.07); } }

/* The leading piece with its drawing: what it holds at the start, the drawing in the middle, a second figure at the end. */
.reg__head--tall .reg__lead { flex: 1 1 100%; display: grid; grid-template-columns: minmax(180px, 220px) minmax(0, 1fr); align-items: stretch; gap: var(--space-3) var(--space-6); min-block-size: 292px; padding: var(--space-5) var(--space-5) var(--space-3); }
.reg__head--tall .reg__held { display: flex; flex-direction: column; }
.reg__head--tall .reg__held > .reg__count { font-size: var(--figure-great); }
.reg__head--tall .reg__notes { margin-block-start: auto; padding-block: var(--space-3) var(--space-2); }
.reg__head--tall .reg__notes :deep(.note__lines) { white-space: normal; text-wrap: pretty; }
/* While a piece grows narrower its outline is still that of its former width. */
.reg__head :deep(.piece__form) { max-inline-size: 100%; overflow: clip; }
.reg__lead, .reg__drawing { min-inline-size: 0; max-inline-size: 100%; }
/* A handful of things needs no tall piece. */
.reg__head--tall .reg__lead:has(.beads--few) { min-block-size: 0; }
.reg__drawing { display: flex; flex-direction: column; min-width: 0; }
.reg__drawing > :last-child { flex: 1 1 auto; }
.reg__drawn { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: var(--weight-word); color: var(--text-2); }
.reg__second { min-width: 0; }
.reg__head--tall .reg__acts { position: absolute; inset-block-start: var(--space-4); inset-inline-end: var(--space-4); }
.is-wide.reg__head--tall .reg__lead:has(> .reg__second) { grid-template-columns: minmax(180px, 220px) minmax(0, 1fr) 280px; }
.is-wide.reg__head--grips .reg__wait { position: absolute; inset-block-end: 0; inset-inline-end: 0; block-size: 128px; }
.is-wide.reg__head--tall.reg__head--waits:not(.reg__head--grips) .reg__lead { flex: 1 1 0; }
.reg__head--tall:not(.is-wide) .reg__second { grid-column: 1; grid-row: 2; align-self: end; }
.reg__head--tall:not(.is-wide) .reg__drawing { grid-column: 2; grid-row: 1 / span 2; }
.reg__head--tall:not(.is-wide) .reg__wait { flex: 1 1 100%; }
.reg__head--tall:not(.is-wide) .reg__block { flex-direction: row; align-items: center; justify-content: flex-start; gap: var(--space-5); min-block-size: 76px; padding-block: var(--space-2); }

.reg__narrow { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.reg__lenses { display: flex; flex-wrap: wrap; gap: var(--space-1); min-width: 0; padding: var(--space-1); border-radius: var(--corner-tile); background: var(--tile); }
.reg__lens { display: inline-flex; align-items: center; gap: var(--space-2); min-height: 40px; padding-inline: var(--space-4); border: 0; border-radius: var(--corner-pill); background: none; color: var(--text-2); font: inherit; font-size: var(--type-1); font-weight: var(--weight-word); cursor: pointer; transition: background-color var(--time-quick) var(--spring), color var(--time-quick) var(--spring); }
.reg__lens:hover { background: var(--up); color: var(--text); }
.reg__lens--on, .reg__lens--on:hover { background: var(--bone); color: var(--on-bone); font-weight: var(--weight-name); }
.reg__many { font-size: var(--type-0); opacity: 0.8; }
.reg__bar { flex: 1 1 var(--bar-least, 20rem); min-width: 0; }

/* A table, or anything else that is not a list beside its record, lies on one panel. */
.reg__rows { min-width: 0; overflow: clip; border-radius: var(--corner-tile); background: linear-gradient(165deg, var(--fill-a), var(--fill-b)); box-shadow: inset 0 0 0 1px var(--lit-b), var(--sheet-shade); }
.reg__rows:has(> .both) { overflow: visible; border-radius: 0; background: none; box-shadow: none; }
.reg__foot { padding: 0 var(--space-3); }

@media (max-width: 640px) {
    .reg { --table-inset: var(--space-4); }
    .reg__lead, .reg__head--tall .reg__lead { flex: 1 1 100%; min-block-size: 0; padding: var(--space-4); }
    .reg__head--tall .reg__lead { grid-template-columns: minmax(0, 1fr); padding-block-end: var(--space-2); }
    .reg__head--tall .reg__lead:has(> .reg__second) { grid-template-columns: auto minmax(0, 1fr); }
    .reg__head--tall:not(.is-wide) .reg__held { display: contents; }
    .reg__head--tall:not(.is-wide) .reg__second { grid-column: 2; grid-row: 1 / span 2; align-self: end; }
    .reg__head--tall:not(.is-wide) .reg__notes { grid-column: 1 / -1; }
    .reg__head--tall:not(.is-wide) .reg__drawing { grid-column: 1 / -1; grid-row: auto; }
    .reg__head--tall .reg__held > .reg__count { font-size: var(--figure-lead); }
    .reg__head--tall .reg__notes { margin: 0; padding-block: var(--space-1) 0; }
    .reg__wait { flex: 1 1 100%; inline-size: auto; }
    .reg__block { min-block-size: 76px; padding: var(--space-2) var(--space-4); }
    .reg__count--wait { font-size: var(--type-5); }
    .reg__lenses { flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none; max-inline-size: 100%; }
    .reg__lens { flex: none; }
}
</style>
