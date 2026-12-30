<script setup>
/*
 * What stands around every drawing: the name of what is drawn, the days and the currency, a legend where names cannot
 * stand at the marks, what is not known, the way to the records, and the same figures as a table: always for a
 * screen reader, and by a button for everybody. A title names; it is never a sentence and carries no figure. What the
 * drawing shows is said under it, in `notes`, which stand in the quiet ink.
 *
 * The drawing itself is for the eye and hidden from a screen reader, but for the part of it the arrow keys move in.
 */
import { computed, ref } from 'vue';
import FrameActs from './FrameActs.vue';
import StateBlock from '../StateBlock.vue';
import { isolateFigures } from '../figureText.js';
import { useI18n } from '../../i18n/index.js';
import { useOpening } from './pointer.js';
import { frameProps } from './say.js';
import { toneOf } from './looks.js';

const props = defineProps({
    ...frameProps,
    currency: { type: String, default: null },
    /** `[{ key, name, look, colour? }]`. `look`: `solid`, `hatched`, `line`, `dashed`, `dot`, `ring`. */
    legend: { type: Array, default: () => [] },
    /** The period before can be laid over it. */
    canCompare: { type: Boolean, default: false },
    /** As tall as the drawing is, for what stands there in its place. */
    height: { type: Number, default: 240 },
    /** A part of another drawing, whose frame has the table. */
    bare: { type: Boolean, default: false },
    /** In a small tile: no button and no legend, and the table is there for a screen reader. */
    quiet: { type: Boolean, default: false },
    /** What it looks like while it waits: `columns`, `course`, `bars`, `round`, `cells`. */
    shape: { type: String, default: 'columns' },
});
/** Of how many parts the shape is made that waits or that will come. */
const PARTS = { columns: 9, bars: 5, round: 1, cells: 24 };
const compare = defineModel('compare', { type: Boolean, default: false });

const { t } = useI18n();
const { opens } = useOpening();
const isTable = ref(false);
const isReady = computed(() => props.state === 'ready');
const about = computed(() => [props.period, props.currency].filter(Boolean));
const recordsAt = computed(() => (props.records ? opens(props.records) : null));
const hasHead = computed(() => Boolean(props.title) || (Boolean(props.period) && about.value.length > 0));
const hasTable = computed(() => isReady.value && !props.bare && (props.table?.rows.length ?? 0) > 0);
const said = computed(() => [props.partly, ...props.notes].filter(Boolean));
const canAct = computed(() => isReady.value && !props.bare && !props.quiet && (hasTable.value || props.canCompare || recordsAt.value !== null));
const hasLegend = computed(() => props.legend.length > 0 && isReady.value && !props.quiet);
const actsUnder = computed(() => canAct.value && !hasHead.value && !hasLegend.value);
</script>

<template>
  <figure class="drawn" :class="{ 'drawn--bare': bare }" :aria-label="hasHead ? undefined : label || undefined">
    <figcaption v-if="hasHead" class="drawn__head">
      <component :is="`h${level}`" v-if="title" class="drawn__title">{{ isolateFigures(title) }}</component>
      <div class="drawn__side">
        <p v-if="about.length > 0" class="drawn__about"><span v-for="one in about" :key="one">{{ isolateFigures(one) }}</span></p>
        <!-- With a name over the drawing they stand beside it, and take no line of their own. -->
        <FrameActs v-if="canAct" v-model:compare="compare" v-model:table="isTable" :can-compare="canCompare" :records="recordsAt" :has-table="hasTable" />
      </div>
    </figcaption>
    <div v-if="hasLegend" class="drawn__keys">
      <ul class="drawn__legend"><li v-for="one in legend" :key="one.key"><i class="drawn__key" :class="`is-${one.look ?? 'solid'}`" :style="one.colour ? { '--of': one.colour, ...toneOf(one.colour) } : null" aria-hidden="true" /><span>{{ isolateFigures(one.name) }}</span></li></ul>
      <!-- Without a name over the drawing they stand at the end of what it means, and take no line of their own under it. -->
      <FrameActs v-if="canAct && !hasHead" v-model:compare="compare" v-model:table="isTable" :can-compare="canCompare" :records="recordsAt" :has-table="hasTable" />
    </div>

    <div v-if="state === 'loading'" class="drawn__wait" :class="`is-${shape}`" :style="{ blockSize: `${height}px` }" role="status" :aria-label="t('states.loading')">
      <svg v-if="shape === 'course'" viewBox="0 0 100 40" preserveAspectRatio="none" aria-hidden="true"><path d="M0 26C8 26 10 14 18 15S30 27 38 25 50 9 60 11 72 23 80 20 92 6 100 8V40H0Z" /></svg>
      <template v-else><i v-for="at in PARTS[shape]" :key="at" aria-hidden="true" /></template>
    </div>
    <div v-else-if="state === 'wrong'" class="drawn__wrong"><StateBlock state="error" :body="words" :retryable="again !== null" @retry="again?.()" /></div>
    <div v-else-if="state === 'empty'" class="drawn__nothing">
      <p class="drawn__empty">{{ isolateFigures(words ?? t('table.noResults')) }}</p>
      <!-- Under the words the outline of what will stand here, without a figure, where the piece was as tall as a drawing anyway. -->
      <div v-if="!quiet && height >= 180" class="drawn__wait is-outline" :class="`is-${shape}`" :style="{ blockSize: `${Math.min(height - 80, 200)}px` }" aria-hidden="true">
        <svg v-if="shape === 'course'" viewBox="0 0 100 40" preserveAspectRatio="none"><path d="M0 26C8 26 10 14 18 15S30 27 38 25 50 9 60 11 72 23 80 20 92 6 100 8" /></svg>
        <template v-else><i v-for="at in PARTS[shape]" :key="at" /></template>
      </div>
    </div>
    <template v-else>
      <div v-show="!isTable" class="drawn__body"><slot /></div>
      <!-- The table is there from the start: a screen reader finds it without the button, and a printed page keeps it. -->
      <div v-if="hasTable" :class="isTable ? 'drawn__table' : 'sr-only'" :style="isTable ? { maxBlockSize: `${Math.max(height, 240)}px` } : null" :tabindex="isTable ? 0 : undefined">
        <table>
          <caption :class="{ 'sr-only': isTable }">{{ isolateFigures(label || title) }}</caption>
          <thead v-if="table.head"><tr><th v-for="(name, at) in table.head" :key="at" scope="col">{{ isolateFigures(name) }}</th></tr></thead>
          <tbody>
            <tr v-for="row in table.rows" :key="row.key">
              <template v-for="(cell, at) in row.cells" :key="at"><th v-if="at === 0" scope="row">{{ isolateFigures(cell) }}</th><td v-else>{{ isolateFigures(cell) }}</td></template>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <div v-if="(said.length > 0 && isReady) || actsUnder" class="drawn__foot">
      <div v-if="said.length > 0" class="drawn__notes"><p v-for="line in said" :key="line">{{ isolateFigures(line) }}</p></div>
      <FrameActs v-if="actsUnder" v-model:compare="compare" v-model:table="isTable" :can-compare="canCompare" :records="recordsAt" :has-table="hasTable" />
    </div>
  </figure>
</template>

<style>
.drawn { contain: layout style; display: flex; flex-direction: column; margin: 0; min-inline-size: 0; inline-size: 100%; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); font-variant-numeric: tabular-nums; }
.drawn__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0 var(--space-4); min-block-size: 32px; margin-block-end: var(--space-3); }
.drawn__title { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); text-wrap: pretty; }
.drawn__side { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; min-inline-size: 0; gap: var(--space-2); margin-inline-start: auto; }
.drawn__about { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 0 var(--space-3); margin: 0; font-size: var(--type-0); color: var(--text-3); }
.drawn__keys { display: flex; align-items: flex-start; justify-content: space-between; gap: var(--space-3); margin-block-end: var(--space-3); }
.drawn__keys > .acts { flex: none; margin-block: -6px; }
.drawn__legend { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; padding: 0; list-style: none; font-size: var(--type-0); color: var(--text-2); }
.drawn__legend li { display: inline-flex; align-items: center; gap: var(--space-2); min-inline-size: 0; }
.drawn__key { flex: none; inline-size: 11px; block-size: 11px; border-radius: var(--corner-mark); background: linear-gradient(180deg, var(--b), var(--b)); }
.drawn__key.is-hatched { background: repeating-linear-gradient(135deg, var(--of, var(--hatch)) 0 1.5px, transparent 1.5px 4px); box-shadow: inset 0 0 0 1px var(--of, var(--hatch)); }
.drawn__key.is-line, .drawn__key.is-dashed { inline-size: 16px; block-size: 0; border-radius: 0; border-block-start: 3px solid var(--of, var(--b)); background: none; }
.drawn__key.is-dashed { border-block-start-style: dashed; }
.drawn__key.is-dot { border-radius: 50%; }
.drawn__key.is-corner { inline-size: 9px; block-size: 9px; rotate: 45deg; border-radius: 2px; }
.drawn__key.is-ring { border-radius: 50%; background: none; box-shadow: inset 0 0 0 2.5px var(--of, var(--b)); }
.drawn__body { position: relative; min-inline-size: 0; }
.drawn__empty { margin: 0; padding-block: var(--space-3) var(--space-4); color: var(--text-2); font-size: var(--type-2); }
/* The shape of what will stand there, and a light that passes over it three times. */
.drawn__wait { position: relative; overflow: hidden; display: flex; align-items: flex-end; gap: 2%; padding-block-end: 28px; }
.drawn__wait i { flex: 1; block-size: 46%; border-radius: var(--corner-small) var(--corner-small) var(--corner-mark) var(--corner-mark); background: linear-gradient(180deg, color-mix(in srgb, var(--b) 26%, transparent), color-mix(in srgb, var(--b) 7%, transparent)); }
.drawn__wait i:nth-child(3n + 1) { block-size: 62%; }
.drawn__wait i:nth-child(4n) { block-size: 82%; }
.drawn__wait svg { inline-size: 100%; block-size: 100%; fill: color-mix(in srgb, var(--b) 16%, transparent); }
.drawn__wait.is-bars { flex-direction: column; align-items: stretch; justify-content: space-evenly; padding: 0; }
.drawn__wait.is-bars i { flex: none; block-size: 20px; border-radius: var(--corner-small); inline-size: 92%; }
.drawn__wait.is-bars i:nth-child(2) { inline-size: 71%; } .drawn__wait.is-bars i:nth-child(3) { inline-size: 54%; } .drawn__wait.is-bars i:nth-child(4) { inline-size: 36%; } .drawn__wait.is-bars i:nth-child(5) { inline-size: 22%; }
.drawn__wait.is-round { align-items: center; justify-content: center; padding: 0; }
.drawn__wait.is-round i { flex: none; block-size: 82%; aspect-ratio: 1; border-radius: 50%; background: none; border: 24px solid color-mix(in srgb, var(--b) 18%, transparent); }
.drawn__wait.is-cells { flex-wrap: wrap; align-content: space-evenly; gap: var(--space-1); padding: 0; }
.drawn__wait.is-cells i { flex: 0 0 calc(12.5% - 5px); block-size: calc(33% - 5px); border-radius: 9px; }
/* Not on its way but not there yet: its edges alone, and no light over them. */
.drawn__wait.is-outline i { background: none; box-shadow: inset 0 0 0 1.5px var(--rest); }
.drawn__wait.is-outline.is-round i { border-width: 1.5px; box-shadow: none; }
.drawn__wait.is-outline svg { fill: none; stroke: var(--rest-lit); stroke-width: 2; }
.drawn__wait.is-outline path { vector-effect: non-scaling-stroke; }
.drawn__wrong { container-type: inline-size; }
@media (prefers-reduced-motion: no-preference) {
    .drawn__wait:not(.is-outline)::after { content: ''; position: absolute; inset: 0; background: linear-gradient(90deg, transparent, color-mix(in srgb, var(--behind) 60%, transparent), transparent); transform: translateX(-100%); animation: wait-over var(--time-slow) ease-in-out var(--time-quick) 3; }
}
@keyframes wait-over { to { transform: translateX(100%); } }
.drawn__foot { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); min-block-size: 32px; margin-block-start: var(--space-1); }
.drawn__notes { min-inline-size: 0; color: var(--text-3); font-size: var(--type-0); }
.drawn__notes p { margin: 0; padding-block: 2px; max-inline-size: 68ch; }
.drawn__table { overflow: auto; overscroll-behavior: contain; }
.drawn__table table { inline-size: 100%; border-collapse: collapse; }
.drawn__table :is(th, td) { padding-block: 9px; padding-inline: 0 var(--space-3); border-block-start: 1px solid var(--line); font-weight: 400; white-space: nowrap; }
.drawn__table th { text-align: start; color: var(--text-2); }
.drawn__table thead th { position: sticky; inset-block-start: 0; border: 0; background: var(--behind); color: var(--text-3); font-size: var(--type-0); }
/* Amounts end at the right of their column in both languages, so that their points stand under one another. */
.drawn__table td { direction: ltr; text-align: end; font-weight: 550; }
.drawn__table thead th:not(:first-child) { direction: ltr; text-align: end; }
.drawn__clip { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.drawn__two { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow-wrap: anywhere; }
.drawn__table:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; }
</style>
