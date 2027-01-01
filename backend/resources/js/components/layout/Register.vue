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
 * A list opens in one of six ways (`opening`), by what it is asked for:
 *
 *     corner   the count, the drawing beside it, a `second` figure at the end and the exception gripping into the corner under it
 *     across   the figures in one line with the exception in the corner above, and under them one drawing over the whole width
 *     beside   the count, the drawing next to it as high as it needs to be, and the exception next to both: for a drawing that says all there is to say
 *     blocks   no great drawing: the `second` figure is a block of its matter, beside it the count and what it is made of, then the exception
 *     band     nothing to draw: the count and what narrows the list stand on one low piece, and the rows begin under it
 *     line     no piece at all: another piece of the page leads already, so the name and the count stand in one line over the bar
 *
 * The drawing is made of the list's own figures (`records/Horizon`, `records/PartsBand`, `records/Shelves`): pressed, they narrow the register
 * too. Without one the head is a low piece and the exception stands beside it. A list narrowed to nothing has the low head, because the
 * drawing speaks of all of it. While the figures of the head are on their way (`coming`) their places are kept, so that nothing under it moves.
 * On a phone the drawing stands behind a press.
 *
 * `views` are the other ways the page has of telling the same thing, before the lenses. The rows of a list beside its record are pieces of
 * their own; a table has one panel. What stands now is chalk or ink in here, not lime: the one block of lime is the exception.
 *
 * `notes` is what changes how the rows are read — which states are in the list, what the amounts are in — in one line,
 * the rest a press away.
 */
import { computed, nextTick, provide, ref, useId, useSlots, watch } from 'vue';
import FigureText from '../ui/FigureText.vue';
import NoteLine from '../ui/NoteLine.vue';
import Piece from './Piece.vue';
import RegisterNarrow from './RegisterNarrow.vue';
import UiIcon from '../UiIcon.vue';
import { isInAHand, useFillsDown } from '../../composables/useFillsDown.js';
import { useGripping } from '../../composables/useGripping.js';
import { useMayAct } from '../../composables/useMayAct.js';
import { useI18n } from '../../i18n/index.js';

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
     * where there is none. `first: { name, note }` is the one of them that has waited longest, by name, with how long. A block of the signal while it holds anything, or of its `hue` where the
     * matter has one of its own: what is owed is coral.
     */
    exception: { type: Object, default: null },
    /** The matter of the leading piece: black, unless a page has one block of colour lead (customers: orchid). */
    hue: { type: String, default: 'ink' },
    /** `corner`, `across`, `beside`, `blocks`, `band` or `line`: how the head is laid out. */
    opening: { type: String, default: 'corner' },
    /** The matter of the second figure where it is a block of its own. */
    secondHue: { type: String, default: 'azure' },
    /** Whether the figures of the head are still on their way: their places are kept until they come. */
    coming: { type: Boolean, default: false },
    /** Whether anything of the head is still to come. In a hand, where nobody knows how high it will stand, the rows wait for it. */
    awaits: { type: Boolean, default: false },
    /** The list could not be had: its count will not come, and no place is kept for it. */
    lost: { type: Boolean, default: false },
    /** How high the head stands at a desk once all of it is there: so high is its place while it is coming. */
    stands: { type: Number, default: null },
    /** What the drawing in the head is of: one line above it. */
    drawn: { type: String, default: null },
    /** The narrowings worth a press: `[{ key, label, held }]`. The first is the whole register. */
    lenses: { type: Array, default: () => [] },
    /** Which of them is on. */
    on: { type: String, default: null },
});
const emit = defineEmits(['lens']);

const { t } = useI18n();
const id = useId();
const root = ref(null);
const leads = computed(() => props.exception !== null && (props.exception.held ?? 0) > 0);
const mayAct = useMayAct();

/*
 * A count that has not arrived yet is not a count that cannot be had. Until the server answers, the place the figure
 * will take is held open and says nothing; "not available" is reserved for a figure the server itself refused, and
 * printing it over every register for the second the request takes would teach the reader to disbelieve it.
 */
const counted = computed(() => props.held !== null && props.held !== undefined);
const slots = useSlots();
/** Narrowed to nothing: the drawing would speak of rows that are not here. */
const isNone = computed(() => props.held === 0);
/** The rows say in the whole window that there are none (`StateBlock`), and the count does not say it again. */
const isSaid = ref(false);
provide('register.nothing', isSaid);
/** The rows could not be had, and what stands in their place says why: the page need not tell it as well. */
const isMissed = ref(false);
provide('register.missed', isMissed);
/** What the second figure rests on where it is an estimate. It is read with the other notes, for the corner it stands in has no room. */
const rests = ref([]);
provide('register.rests', rests);
const says = computed(() => [...rests.value, ...props.notes].filter(Boolean));
/** Nor does the head wait for a count that will not come: what went wrong says so under it. */
const isBare = () => ((props.lost || isMissed.value) && !counted.value) || (isSaid.value && (isNone.value || (!counted.value && !props.coming)));
const isBlocks = computed(() => props.opening === 'blocks');
const isBand = computed(() => props.opening === 'band');
/* What narrows the rows is drawn anew where the head turns from one shape into the other: the field that was in use stays in use. */
watch(isBand, () => {
    const used = root.value?.contains(document.activeElement) ? document.activeElement.id : '';
    if (used) nextTick(() => document.getElementById(used)?.focus());
});
const narrows = () => props.lenses.length > 0 || Boolean(slots.bar || slots.views);
/* Asked while drawing: what stands in the slots of a page may come and go with its answers. */
const isTall = () => !isNone.value && !isBlocks.value && !isBand.value && Boolean(slots.drawing || props.coming);
const isCounted = computed(() => props.exception !== null && props.exception.held !== null && props.exception.held !== undefined);
/** The place of the exception, kept while its count is on its way. */
const isAwaited = computed(() => props.exception !== null && !isCounted.value && props.coming);
const hasSecond = () => !isNone.value && Boolean(slots.second || (props.coming && !isBand.value && props.opening !== 'beside'));
/** The exception stands in the corner of the head, and is a press where it narrows the list. */
const grips = () => isTall() && (isCounted.value || isAwaited.value) && (props.opening === 'across' || hasSecond());
/** Its corner is taken out for the round button where it is tall enough to have one. */
const isTurned = () => isWide.value || (isRoomy.value && !isTall() && !isBlocks.value);
/** On a phone the drawing and the notes stand behind one press. */
const folds = () => (isTall() && Boolean(slots.drawing)) || (isBlocks.value && !isNone.value && props.notes.some(Boolean));
const presses = computed(() => leads.value && props.exception.lens !== undefined);
const head = ref(null);
/* The second call tells the pieces under this one whether they grip, so it stands last. */
const isRoomy = useGripping(head, 620);
const isWide = useGripping(head);
const isDrawn = ref(false);
/** In a hand the blocks of the head stand under one another as well, and wait for the first of them. */
const matter = ref(null);
useFillsDown(computed(() => ((props.coming || props.awaits) && isInAHand() ? matter.value?.$el ?? head.value : null)));
const CORNER = [320, 138];
const BUTTON = [64, 64];
</script>

<template>
  <section ref="root" class="reg" :aria-label="label">
    <header v-if="opening === 'line'" class="reg__line">
      <h2>{{ noun }} <b v-if="counted && !isBare()"><FigureText :value="held" kind="count" /></b></h2>
      <NoteLine v-if="says.length > 0" class="reg__notes" :notes="says" />
      <div v-if="$slots.acts" class="reg__acts"><slot name="acts" /></div>
    </header>
    <header v-else v-show="!isBare() || (isBand && narrows()) || $slots.acts" ref="head" class="reg__head" :class="[`reg__head--${isTall() ? opening : isBlocks && !isNone ? 'blocks' : 'low'}`, { 'is-wide': isWide, 'is-drawn': isDrawn, 'reg__head--band': isBand, 'reg__head--tall': isTall(), 'reg__head--grips': grips(), 'reg__head--waits': isCounted || isAwaited, 'reg__head--kept': coming && stands }]" :style="coming && stands ? { '--stands': `${stands}px` } : null">
      <Piece v-if="isBlocks && hasSecond()" ref="matter" :hue="secondHue" class="reg__matter"><slot name="second"><span class="reg__coming" aria-hidden="true" /></slot></Piece>
      <Piece :hue="hue" class="reg__lead" :grips="grips() ? { [opening === 'across' ? 'te' : 'be']: CORNER } : {}">
        <div v-show="!isBare()" class="reg__held">
          <p class="reg__noun">{{ noun }}</p>
          <p class="reg__count">
            <FigureText v-if="counted" :value="held" kind="count" />
            <span v-else class="reg__coming" aria-hidden="true" />
          </p>
          <NoteLine v-if="says.length > 0" class="reg__notes" :notes="says" />
        </div>
        <div v-if="!isBlocks && hasSecond()" class="reg__second"><slot name="second"><span class="reg__coming" aria-hidden="true" /></slot></div>
        <div v-if="isTall() || (isBlocks && !isNone && $slots.drawing)" :id="`${id}drawing`" class="reg__drawing">
          <p v-if="drawn" class="reg__drawn">{{ drawn }}</p>
          <slot name="drawing"><span class="reg__bed" aria-hidden="true" /></slot>
        </div>
        <RegisterNarrow v-if="isBand && narrows()" class="reg__narrow" :label="label" :lenses="lenses" :on="on" @lens="emit('lens', $event)">
          <template v-if="$slots.views" #views><slot name="views" /></template>
          <template v-if="$slots.bar" #bar><slot name="bar" /></template>
        </RegisterNarrow>
        <div v-if="$slots.acts" class="reg__acts"><slot name="acts" /></div>
        <button v-if="folds()" type="button" class="reg__show" :aria-expanded="isDrawn" :aria-controls="`${id}drawing`" :aria-label="t('records.drawing')" @click="isDrawn = !isDrawn"><UiIcon name="statistics" :size="20" /></button>
      </Piece>
      <!--
          The exception leads by being the one block of the signal rather than by being drawn larger than the count it
          is a part of. Where nothing is waiting it is still said, quietly, because "none" is an answer.
      -->
      <component
        :is="presses ? 'button' : 'div'" v-if="exception && isCounted && !isNone" :type="presses ? 'button' : null"
        class="reg__wait" :class="{ 'reg__wait--press': presses }"
        @click="presses ? emit('lens', exception.lens) : null"
      >
        <Piece :hue="leads ? exception.hue ?? (mayAct ? 'lime' : 'graphite') : null" class="reg__block" :cuts="presses && isTurned() ? { te: BUTTON } : {}">
          <span class="reg__noun">{{ exception.label }}</span>
          <span class="reg__count reg__count--wait"><FigureText :value="exception.held" kind="count" /></span>
          <span v-if="leads && exception.first" class="reg__first"><b dir="auto">{{ exception.first.name }}</b><span v-if="exception.first.note">{{ exception.first.note }}</span></span>
          <span v-if="presses && !isTurned()" class="reg__on reg__on--in" aria-hidden="true"><UiIcon name="opens" class="mirror" :size="20" /></span>
          <template v-if="presses && isTurned()" #cut><span class="reg__on" aria-hidden="true"><UiIcon name="opens" class="mirror" :size="20" /></span></template>
        </Piece>
      </component>
      <div v-else-if="isAwaited && !isNone" class="reg__wait" aria-hidden="true"><Piece class="reg__block"><span class="reg__noun">{{ exception.label }}</span><span class="reg__coming" /></Piece></div>
    </header>

    <RegisterNarrow v-if="!isBand && narrows()" :label="label" :lenses="lenses" :on="on" @lens="emit('lens', $event)">
      <template v-if="$slots.views" #views><slot name="views" /></template>
      <template v-if="$slots.bar" #bar><slot name="bar" /></template>
    </RegisterNarrow>

    <div class="reg__rows"><slot /></div>
    <footer v-if="$slots.foot" class="reg__foot"><slot name="foot" /></footer>
  </section>
</template>

<style scoped>
.reg__line { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-4); padding: var(--space-3) var(--space-2) 0; }
.reg__line h2 { display: flex; align-items: baseline; gap: var(--space-3); margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); }
.reg__line b { font-weight: var(--weight-lead); }
.reg__line .reg__acts { margin-inline-start: auto; }
.reg { --table-inset: var(--space-5); --control-ground: var(--tile); --now: var(--bone); --on-now: var(--on-bone); display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--frame-gap); min-width: 0; color: var(--text); }

.reg__head { position: relative; display: flex; flex-wrap: wrap; gap: var(--frame-gap); min-width: 0; }
.reg__lead { flex: 1 1 24rem; display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-3) var(--space-6); min-block-size: 124px; padding: var(--space-4) var(--space-5); }
.reg__held { flex: 1 1 14rem; min-width: 0; }
.reg__noun { margin: 0; font-size: var(--type-2); font-weight: var(--weight-word); color: var(--text-2); }
.reg__count { margin: 0; font-size: var(--figure-lead); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.reg__notes { margin-block-start: var(--space-1); }
.reg__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-inline-start: auto; }
/* The place a figure will take, while it is on its way: the line keeps its height so nothing under it jumps. */
.reg__coming { display: inline-block; inline-size: 3ch; block-size: 0.62em; border-radius: var(--corner-mark); background: var(--up); }
:is(.reg__second, .reg__matter, .reg__block) > .reg__coming { font-size: var(--figure-large); }

/* What wants somebody. Where nothing waits it is a piece like the others. */
.reg__wait { flex: none; display: grid; inline-size: 310px; padding: 0; border: 0; border-radius: var(--corner-tile); background: none; color: inherit; font: inherit; text-align: start; }
.reg__wait--press { cursor: pointer; }
.reg__block { display: flex; flex-direction: column; justify-content: space-between; padding: var(--space-4) var(--space-5); }
.is-wide .reg__block .reg__noun { padding-inline-end: var(--space-7); font-weight: var(--weight-name); color: inherit; }
/* The one that has waited longest stands by name beside the count of all of them. */
.reg__block:has(> .reg__first) { display: grid; grid-template: auto minmax(0, 1fr) / auto minmax(0, 1fr); align-items: end; gap: 0 var(--space-4); }
.reg__block:has(> .reg__first) > .reg__noun { grid-column: 1 / -1; }
.reg__first { display: grid; min-width: 0; font-size: var(--type-1); line-height: var(--leading-head); }
.reg__first b { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 2; font-weight: var(--weight-name); overflow-wrap: anywhere; text-align: -webkit-match-parent; text-align: match-parent; }
.reg__head:not(.is-wide) .reg__block:has(> .reg__first) { grid-template: 'count noun on' auto 'count first on' auto / auto minmax(0, 1fr) auto; align-items: center; row-gap: 0; }
.reg__head:not(.is-wide) .reg__block:has(> .reg__first) > .reg__noun { grid-area: noun; align-self: end; }
.reg__head:not(.is-wide) .reg__first { grid-area: first; align-self: start; }
.reg__head:not(.is-wide) .reg__block:has(> .reg__first) > .reg__count { grid-area: count; }
.reg__head:not(.is-wide) .reg__block:has(> .reg__first) > .reg__on { grid-area: on; }
.reg__on { display: grid; place-items: center; border-radius: var(--corner-pill); background: var(--bone); color: var(--on-bone); transition: transform var(--time-quick) var(--spring); }
.reg__on--in { inline-size: 44px; block-size: 44px; margin-inline-start: auto; }
/* On black ground a black button has no edge: there it is of the block it belongs to. */
html[data-theme='dark'] .is-wide .reg__on { background: linear-gradient(var(--fill-a), var(--fill-b)); color: var(--on); }
@media (hover: hover) { .reg__wait--press:hover .reg__on { transform: scale(1.07); } }

/*
 * The ground of the leading piece lies under its outline as well, so that it can never be smaller than what stands on it: two plain blocks,
 * all but the corner its neighbour stands in.
 */
.reg__lead::before, .reg__lead::after { content: ''; position: absolute; z-index: -2; inset: 1px; border-radius: var(--corner-tile); background: var(--fill-b); }
.reg__lead::after { content: none; }
.is-wide.reg__head--grips .reg__lead::before { inset-inline-end: 332px; }
.is-wide.reg__head--grips .reg__lead::after { content: ''; inset-block-end: 150px; }
.is-wide.reg__head--grips.reg__head--across .reg__lead::after { inset-block: 150px 1px; }

/* The leading piece with its drawing: what it holds at the start, the drawing in the middle, a second figure at the end. */
.reg__head--tall .reg__lead { flex: 1 1 100%; display: grid; align-items: stretch; gap: var(--space-3) var(--space-6); padding: var(--space-5) var(--space-5) var(--space-3); }
.reg__head--tall .reg__held { display: flex; flex-direction: column; }
.reg__head--tall .reg__held > .reg__count { font-size: var(--figure-great); }
.reg__head--tall .reg__notes { padding-block: var(--space-3) var(--space-2); }
.reg__notes :deep(.note__lines) { white-space: normal; text-wrap: pretty; }
.reg__lead, .reg__drawing { min-inline-size: 0; max-inline-size: 100%; }
.reg__drawing { display: flex; flex-direction: column; min-width: 0; }
.reg__drawing > :last-child { flex: 1 1 auto; }
.reg__drawn { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: var(--weight-word); color: var(--text-2); }
.reg__bed { display: block; min-block-size: 96px; border-radius: var(--corner-inner); background: var(--up); opacity: 0.6; }
.reg__second { min-width: 0; }
.reg__show { display: none; }
.reg__head--tall .reg__acts { position: absolute; inset-block-start: var(--space-4); inset-inline-end: var(--space-4); }
.reg__head--tall:not(.is-wide) .reg__wait { flex: 1 1 100%; }
:is(.reg__head--tall, .reg__head--blocks):not(.is-wide) .reg__block { flex-direction: row; align-items: center; justify-content: flex-start; gap: var(--space-5); min-block-size: 76px; padding-block: var(--space-2); }

.reg__head--corner .reg__lead { grid-template: 'held drawing' auto 'second drawing' auto / minmax(180px, 220px) minmax(0, 1fr); min-block-size: 292px; }
/* Where nothing waits in its corner it is as high as what it draws: few dots make a low head. */
.is-wide.reg__head--corner:not(.reg__head--waits, .reg__head--kept, :has(.reg__second)) .reg__lead { min-block-size: 208px; }
.reg__head--corner .reg__held { grid-area: held; }
.reg__head--corner .reg__drawing { grid-area: drawing; }
.reg__head--corner .reg__second { grid-area: second; align-self: end; }
.reg__head--corner .reg__notes { margin-block-start: auto; }
.is-wide.reg__head--corner .reg__lead:has(> .reg__second) { grid-template: 'held drawing second' minmax(0, 1fr) / minmax(180px, 220px) minmax(0, 1fr) 280px; }
.is-wide.reg__head--corner .reg__second { align-self: start; }
.is-wide.reg__head--corner:not(:has(.reg__second)) .reg__lead { grid-template: 'held drawing' minmax(0, 1fr) / minmax(180px, 220px) minmax(0, 1fr); }
.is-wide.reg__head--corner.reg__head--grips .reg__wait { position: absolute; inset-block-end: 0; inset-inline-end: 0; block-size: 128px; }
.is-wide.reg__head--corner.reg__head--waits:not(.reg__head--grips) .reg__lead { flex: 1 1 0; }

/* The figures in one line, the exception in the corner over them, and what they are made of over the whole width. */
.reg__head--across .reg__lead { grid-template: 'second held' auto 'notes notes' auto 'drawing drawing' auto / auto minmax(0, 1fr); justify-items: start; min-block-size: 292px; column-gap: var(--space-8); }
.reg__head--across .reg__held { display: contents; }
.reg__head--across .reg__held > .reg__noun { grid-area: held; }
.reg__head--across .reg__held > .reg__count { grid-area: held; margin-block-start: calc(var(--space-6) + var(--space-1)); }
.reg__head--across .reg__second { grid-area: second; }
.reg__head--across .reg__second :deep(.hf__figure) { font-size: var(--figure-great); }
.reg__head--across .reg__second + .reg__drawing, .reg__head--across .reg__drawing { grid-area: drawing; justify-self: stretch; align-self: end; }
.reg__head--across .reg__lead:has(> .reg__second) .reg__held > .reg__count { margin-block-start: calc(var(--space-6) + var(--space-1)); font-size: var(--type-6); }
.reg__head--across .reg__lead:not(:has(> .reg__second)) { grid-template: 'held' auto 'notes' auto 'drawing' auto / minmax(0, 1fr); }
.reg__head--across .reg__notes { grid-area: notes; padding-block: 0; }
.is-wide.reg__head--across.reg__head--grips :is(.reg__held > *, .reg__notes) { max-inline-size: calc(100% - 330px); }
.is-wide.reg__head--across.reg__head--grips .reg__wait { position: absolute; inset-block-start: 0; inset-inline-end: 0; block-size: 128px; }

/* The count at the start and the drawing next to it: the head is as high as what is drawn, and the exception stands whole beside it. */
.reg__head--beside .reg__lead { grid-template: 'held drawing' auto / minmax(132px, auto) minmax(0, 1fr); column-gap: var(--space-7); padding-block: var(--space-4); }
.reg__head--beside .reg__held { grid-area: held; }
.reg__head--beside .reg__drawing { grid-area: drawing; }
.is-wide.reg__head--beside:has(> .reg__wait) .reg__lead { flex: 1 1 0; }
.is-wide.reg__head--beside .reg__wait { inline-size: 280px; }
.is-wide.reg__head--beside .reg__count--wait { font-size: var(--figure-great); }

/* A block of its matter, the count beside it, and what wants somebody: three pieces of three widths. */
.reg__matter { flex: 5 1 20rem; min-block-size: 168px; padding: var(--space-4) var(--space-5); }
.reg__matter :deep(.hf__figure) { font-size: var(--figure-great); }
.reg__head--blocks .reg__lead { flex: 6 1 24rem; align-items: flex-start; align-content: space-between; }
.reg__head--blocks .reg__held { flex: 1 1 100%; display: grid; grid-template: auto minmax(0, 1fr) / auto minmax(0, 1fr); column-gap: var(--space-6); }
.reg__head--blocks .reg__notes { grid-column: 2; grid-row: 1 / span 2; margin: 0; }
.reg__head--blocks .reg__drawing { flex: 1 1 100%; }
.reg__head--blocks .reg__wait { flex: 0 1 270px; }
.reg__head--blocks:not(.is-wide) .reg__held { display: block; }
.reg__head--blocks:not(.is-wide) .reg__notes { margin-block: var(--space-2) var(--space-3); }
.reg__head--blocks:not(.is-wide) .reg__wait { flex: 1 1 100%; }

/* While it is coming, the head has the height it will have. */
.is-wide.reg__head--kept :is(.reg__lead, .reg__matter) { min-block-size: var(--stands); }

/* What narrows the list stands on the head itself, over the list it opens its fields upon. */
.reg__head--band { z-index: 2; }
.reg__head--band .reg__lead { --control-ground: var(--control); align-items: center; row-gap: var(--space-3); padding-block: var(--space-4); }
.reg__head--band .reg__held { flex: 0 1 auto; min-inline-size: min(100%, 11rem); }
.reg__narrow { flex: 1 1 30rem; min-width: 0; }
.reg__head--band .reg__acts { margin-inline-start: 0; }

/* A table, or anything else that is not a list beside its record, lies on one panel. */
.reg__rows { min-width: 0; overflow: clip; border-radius: var(--corner-tile); background: linear-gradient(165deg, var(--fill-a), var(--fill-b)); box-shadow: inset 0 0 0 1px var(--lit-b), var(--sheet-shade); }
/* What is said under the last row keeps its distance to the round foot of the sheet. */
.reg__rows :deep(> .notes:last-child), .reg__rows :deep(> .answer > .notes:last-child) { padding-block-end: var(--space-4); }
.reg__rows:has(> .both) { overflow: visible; border-radius: 0; background: none; box-shadow: none; }
.reg__foot { padding: 0 var(--space-3); }

@media (max-width: 640px) {
    .reg { --table-inset: var(--space-4); }
    /* Under a note the acts have a row of their own and begin it. */
    .reg__line > .reg__notes + .reg__acts { margin: var(--space-2) 0 0; }
    /* The figures of the head in one line, and the drawing a press away: the rows begin in the first window. */
    .reg__lead, .reg__head--tall .reg__lead, .is-drawn.reg__head--tall .reg__lead { flex: 1 1 100%; grid-template: 'held second show' auto 'drawing drawing drawing' auto 'notes notes notes' auto / auto minmax(0, 1fr) auto; gap: 0 var(--space-4); min-block-size: 0; padding: var(--space-3) var(--space-4); }
    .reg__head--tall .reg__lead:has(> .reg__acts) { padding-block-end: var(--space-3); }
    .reg__head--tall .reg__held { display: contents; }
    .reg__head--tall .reg__held > .reg__noun { grid-area: held; }
    .reg__head--tall .reg__held > .reg__count, .reg__head--across .reg__lead:has(> .reg__second) .reg__held > .reg__count { grid-area: held; margin-block-start: var(--space-5); font-size: var(--type-5); }
    .reg__head--tall .reg__second { grid-area: second; align-self: start; }
    .reg__head--tall .reg__second :deep(.hf__figure) { margin: 0; font-size: var(--type-5); }
    .reg__head--tall .reg__second :deep(.hf__label) { line-height: var(--leading-body); }
    .reg__head--tall .reg__drawing { grid-area: drawing; margin-block-start: var(--space-3); }
    .reg__head--tall:not(.is-drawn) :is(.reg__drawing, .reg__notes, .reg__second .badge) { display: none; }
    .reg__head--tall .reg__notes { grid-area: notes; margin: 0; padding-block: var(--space-3) 0; }
    .reg__head--tall .reg__acts { position: static; grid-column: 1 / -1; }
    .reg__show { grid-area: show; display: grid; place-items: center; align-self: center; inline-size: 44px; block-size: 44px; padding: 0; border: 0; border-radius: var(--corner-pill); background: var(--up); color: var(--text); }
    .reg__show[aria-expanded='true'] { background: var(--bone); color: var(--on-bone); }
    /* Of one figure alone the word stands beside it, as on the block under it. */
    .reg__head--tall .reg__lead:not(:has(> .reg__second)) { grid-template: 'count noun show' auto 'drawing drawing drawing' auto 'notes notes notes' auto / auto minmax(0, 1fr) auto; align-items: center; padding-block: var(--space-2); }
    .reg__head--tall .reg__lead:not(:has(> .reg__second)) .reg__held > .reg__noun { grid-area: noun; }
    .reg__head--tall .reg__lead:not(:has(> .reg__second)) .reg__held > .reg__count { grid-area: count; margin-block-start: 0; }
    .reg__matter { flex: 1 1 100%; min-block-size: 0; padding: var(--space-3) var(--space-4); }
    .reg__matter :deep(.hf__figure) { margin: 0; font-size: var(--type-5); }
    .reg__head--blocks .reg__lead { padding-block: var(--space-3); }
    .reg__head--blocks .reg__held { display: flex; flex-wrap: wrap; align-items: baseline; flex: 1 1 0; gap: 0 var(--space-3); }
    .reg__head--blocks .reg__held > .reg__count { font-size: var(--type-5); }
    .reg__head--blocks .reg__drawing { order: 2; }
    .reg__head--blocks:not(.is-drawn) .reg__notes { display: none; }
    .reg__wait, .reg__head--blocks .reg__wait { flex: 1 1 100%; inline-size: auto; }
    .reg__head .reg__block { flex-direction: row; align-items: center; justify-content: flex-start; gap: var(--space-4); min-block-size: 56px; padding: var(--space-1) var(--space-4); }
    .reg__count--wait { order: -1; font-size: var(--type-5); }
    .reg__on--in { inline-size: 40px; block-size: 40px; }
}
</style>
