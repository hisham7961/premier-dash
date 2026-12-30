<script setup>
/*
 * Two orders laid over each other, a figure where they meet: branches by hours, products by months. The ground says how
 * much, the figure is written where there is room for it.
 *
 *     <HeatGrid :rows="[{ key: 'a', name: 'Salmiya' }]" :columns="[{ key: 'sat', name: 'Sat' }]" :values="[['120.000']]" currency="KWD" />
 */
import { computed, ref } from 'vue';
import ChartFrame from './ChartFrame.vue';
import HeatScale from './HeatScale.vue';
import { isolateFigures } from '../figureText.js';
import { useI18n } from '../../i18n/index.js';
import { stepsOf } from './heat.js';
import { toneOf } from './looks.js';
import { usePointer } from './pointer.js';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { known, slotAt, thinned, wideAs } from './scale.js';
import { useWidth } from './width.js';

const props = defineProps({
    ...frameProps,
    ...figureProps,
    rows: { type: Array, required: true },
    columns: { type: Array, required: true },
    /** For each row its figures, one for each column. */
    values: { type: Array, required: true },
    /** `(row, column) => address` */
    to: { type: Function, default: () => null },
    /** The columns are time and run from left to right. */
    isTime: { type: Boolean, default: false },
    rowHeight: { type: Number, default: 40 },
    /** Each figure as a dot of its weight and not as a shaded square: when it happens is seen before how much. The figure is told by pointing. */
    dots: { type: Boolean, default: false },
    /** The hue of the matter. */
    hue: { type: String, default: null },
});
/** `[row, column]` as one number, counted along the rows. */
const at = defineModel('at', { type: Number, default: null });
const say = useSay(props);
const { t } = say;
const { direction } = useI18n();
const grid = ref(null);
const width = useWidth(grid, 640);
const wide = computed(() => props.columns.length);
const stepOf = computed(() => stepsOf(props.values.flat(), { evenly: true }));
const each = computed(() => width.value / Math.max(1, wide.value));
const cells = computed(() => props.rows.map((row, line) => props.columns.map((column, place) => { const value = props.values[line]?.[place] ?? null; return { value, ...stepOf.value(value), text: say.short(value) }; })));
/** The most of them all, the measure of the dots by their area. */
const most = computed(() => Math.max(1e-9, ...props.values.flat().map((value) => Math.abs(known(value) ?? 0))));
const weight = (value) => (known(value) === 0 ? '0%' : `${Math.max(14, Math.sqrt(Math.abs(known(value) ?? 0) / most.value) * 100).toFixed(1)}%`);
const longest = computed(() => Math.max(0, ...cells.value.flat().filter(({ value }) => known(value) !== null).map(({ text }) => text.length)));
const isWritten = computed(() => each.value > longest.value * 6.4 + 6);
const written = computed(() => thinned(props.columns.map(({ name }) => name), width.value, { room: 8 }));
/** A few names may take two lines in the width of their column. */
const isRoomy = computed(() => !props.isTime && each.value >= 48);
/** Where a word is wider than its column, all the names turn: none is broken and none is left out. */
const isTurned = computed(() => !props.isTime && each.value >= 18 && Math.max(0, ...props.columns.flatMap(({ name }) => String(name).split(/\s+/)).map((word) => wideAs(word, 7))) > each.value - 4);
/** Over its row in a hand a name takes as many lines as the longest of them needs. */
const lines = computed(() => Math.max(1, ...props.rows.map(({ name }) => Math.ceil(wideAs(name, 7) / Math.max(1, width.value)))));
const isMirrored = () => !props.isTime && grid.value !== null && globalThis.getComputedStyle(grid.value).direction === 'rtl';
const { at: found, on } = usePointer({
    count: () => props.rows.length * wide.value, chosen: at, mirrored: isMirrored, to: (index) => props.to(props.rows[Math.floor(index / wide.value)], props.columns[index % wide.value]),
    find: (event, box) => { const share = (event.clientX - box.left) / box.width; return slotAt((event.clientY - box.top) / box.height, props.rows.length) * wide.value + slotAt(isMirrored() ? 1 - share : share, wide.value); },
});
function keys(event) {
    const step = { ArrowDown: wide.value, ArrowUp: -wide.value }[event.key];
    if (!step) return on.keydown(event);
    event.preventDefault();
    const next = (found.value ?? 0) + step;
    if (next >= 0 && next < props.rows.length * wide.value) at.value = next;

    return undefined;
}
const spoken = computed(() => { if (found.value === null) return undefined; const [line, place] = [Math.floor(found.value / wide.value), found.value % wide.value]; return `${props.rows[line].name}, ${props.columns[place].name}: ${say.full(props.values[line]?.[place])}`; });
const table = computed(() => props.table ?? { head: [t('chart.kit.name'), ...props.columns.map(({ name }) => name)], rows: props.rows.map((row, line) => ({ key: row.key, cells: [row.name, ...props.columns.map((_, place) => say.full(props.values[line]?.[place]))] })) });
</script>

<template>
  <ChartFrame v-bind="frameOf(props)" :notes="notes" :table="table" :height="rows.length * rowHeight + 60" :state="state === 'ready' && rows.length === 0 ? 'empty' : state">
    <div class="board__room"><div class="board" :dir="isTime ? 'ltr' : undefined" :style="{ '--wide': wide, '--tall': `${rowHeight}px`, '--lines': lines, ...toneOf(hue) }">
      <p class="board__rows" :dir="direction" aria-hidden="true"><span v-for="row in rows" :key="row.key"><bdi>{{ row.name }}</bdi></span></p>
      <div ref="grid" class="board__field">
        <div v-for="(line, index) in cells" :key="rows[index].key" class="board__line" aria-hidden="true"><template v-if="dots"><i v-for="(cell, place) in line" :key="place" class="spot" :class="[`is-${cell.look}`, { 'is-under': known(cell.value) < 0, 'is-nought': known(cell.value) === 0, 'is-at': index * wide + place === found }]"><b :style="{ '--by': known(cell.value) === null ? '46%' : weight(cell.value) }" /></i></template><template v-else><i v-for="(cell, place) in line" :key="place" :class="['heat', `is-${cell.look}`, { 'is-at': index * wide + place === found, 'is-deep': cell.step > 3 }]" :data-step="cell.step">{{ isWritten && cell.look !== 'unknown' ? cell.text : '' }}</i></template></div>
        <div class="board__hold" tabindex="0" role="slider" :aria-label="label || title || ''" aria-valuemin="0" :aria-valuemax="rows.length * wide" :aria-valuenow="found === null ? 0 : found + 1" :aria-valuetext="spoken" @pointermove="on.pointermove" @pointerleave="on.pointerleave" @pointerdown="on.pointerdown" @click="on.click" @keydown="keys" />
      </div>
      <p class="board__names" :class="{ 'is-roomy': isRoomy && !isTurned, 'is-turned': isTurned }" aria-hidden="true"><span v-for="(column, index) in columns" :key="column.key"><b v-if="isRoomy || isTurned || written.has(index)" :dir="direction">{{ isolateFigures(column.name) }}</b></span></p>
    </div></div>
    <p class="board__foot"><span aria-hidden="true">{{ spoken ? isolateFigures(spoken) : '' }}</span><HeatScale v-if="!dots" :is-share="kind === 'percent'" :has-under="values.flat().some((value) => known(value) < 0)" :has-unknown="cells.flat().some(({ look }) => look === 'unknown')" /></p>
  </ChartFrame>
</template>

<style scoped>
.board { display: grid; grid-template-columns: minmax(0, max-content) minmax(0, 1fr); gap: var(--space-2) var(--space-3); font-size: var(--type-0); color: var(--text-2); }
.board p { margin: 0; }
.board__rows { display: grid; grid-auto-rows: var(--tall); gap: var(--space-1); max-inline-size: clamp(5rem, 24vw, 17rem); }
.board__rows span { align-content: center; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 3; overflow: clip; overflow-clip-margin: 1px; line-height: var(--leading-tight); overflow-wrap: anywhere; align-self: center; }
.board__field { position: relative; display: grid; gap: var(--space-1); }
.board__line { display: grid; grid-template-columns: repeat(var(--wide), minmax(0, 1fr)); gap: var(--space-1); block-size: var(--tall); }
.board__line i { display: grid; place-items: center; border-radius: var(--corner-small); font-style: normal; font-weight: var(--weight-word); color: var(--text); transition: scale var(--time-quick) var(--spring); white-space: nowrap; overflow: hidden; }
.board__line i.is-deep { color: var(--ink); }
.board__line i[data-step='5'] { color: var(--behind); }
.board__line i.is-at { box-shadow: 0 0 0 2px var(--behind), 0 0 0 4.5px var(--now); }
/* As dots: the ground of the matter for each, coral and open under nought, hatched where nobody knows. */
.board__line .spot { overflow: visible; }
.spot b { block-size: calc(min(var(--tall), 100cqi / var(--wide)) * 0.96); inline-size: auto; aspect-ratio: 1; scale: var(--by); border-radius: 50%; background: var(--b); transition: scale var(--time-base) var(--spring), background var(--time-quick); }
.spot.is-under b { background: none; box-shadow: inset 0 0 0 4px var(--coral-hue); }
.spot.is-nought b { background: var(--rest-lit); }
.spot.is-unknown b { background: repeating-linear-gradient(135deg, var(--hatch) 0 3px, transparent 3px 9px); box-shadow: inset 0 0 0 3px var(--rest-lit); }
.board__line .spot.is-at { box-shadow: none; }
.spot.is-at b { background: var(--now); box-shadow: 0 0 0 4px var(--behind), 0 0 0 7px var(--now); }
.board__field { container-type: inline-size; }
.board__hold { position: absolute; inset: 0; cursor: crosshair; touch-action: pan-y; }
.board__hold:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 4px; border-radius: var(--corner-mark); }
.board__names { grid-column: 2; display: grid; grid-template-columns: repeat(var(--wide), minmax(0, 1fr)); gap: var(--space-1); color: var(--text-3); }
.board__names span { display: grid; justify-content: center; min-inline-size: 0; white-space: nowrap; }
.board__names b { font-weight: 400; }
.board__names.is-roomy span { white-space: normal; text-align: center; }
.board__names.is-roomy b { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 4; line-height: var(--leading-head); overflow-wrap: anywhere; }
.board__names.is-turned span { justify-content: center; white-space: normal; }
.board__names.is-turned b { writing-mode: vertical-rl; max-block-size: 100%; max-inline-size: 8rem; overflow: hidden; line-height: var(--leading-head); }
/* A long time under a narrow grid ends where its column ends. */
.board__names:not(.is-roomy, .is-turned) span:last-child { justify-content: end; }
.board__room { container-type: inline-size; }
/* In a hand every row has its name over it, whole, and the squares have all of the width. A finger still finds a row by its share of the height. */
@container (max-width: 420px) {
    .board { grid-template-columns: minmax(0, 1fr); --own: calc(var(--space-2) + var(--lines) * var(--space-4)); }
    .board__rows { grid-area: 1 / 1; z-index: 1; align-self: start; grid-auto-rows: calc(var(--tall) + var(--own)); max-inline-size: none; pointer-events: none; }
    .board__rows span { align-self: start; padding-block-start: 5px; -webkit-line-clamp: none; font-size: var(--type-0); }
    .board__field { grid-area: 1 / 1; }
    .board__line { padding-block-start: var(--own); block-size: calc(var(--tall) + var(--own)); }
    .board__names { grid-column: 1; }
}
.board__foot { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 4px var(--space-4); min-block-size: 20px; margin: var(--space-3) 0 0; color: var(--text-2); font-size: var(--type-0); }
</style>
