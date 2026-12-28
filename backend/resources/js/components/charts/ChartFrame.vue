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
});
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
const canAct = computed(() => isReady.value && !props.bare && (hasTable.value || props.canCompare || recordsAt.value !== null));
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
    <ul v-if="legend.length > 0 && isReady" class="drawn__legend">
      <li v-for="one in legend" :key="one.key"><i class="drawn__key" :class="`is-${one.look ?? 'solid'}`" :style="one.colour ? { '--of': one.colour } : null" aria-hidden="true" /><span>{{ isolateFigures(one.name) }}</span></li>
    </ul>

    <div v-if="state === 'loading'" class="drawn__wait" :style="{ blockSize: `${height}px` }" role="status" :aria-label="t('states.loading')"><i v-for="at in 9" :key="at" aria-hidden="true" /></div>
    <StateBlock v-else-if="state === 'wrong'" state="error" :body="words" :retryable="again !== null" @retry="again?.()" />
    <p v-else-if="state === 'empty'" class="drawn__empty">{{ isolateFigures(words ?? t('table.noResults')) }}</p>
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

    <div v-if="(said.length > 0 && isReady) || (canAct && !hasHead)" class="drawn__foot">
      <div v-if="said.length > 0" class="drawn__notes"><p v-for="line in said" :key="line">{{ isolateFigures(line) }}</p></div>
      <FrameActs v-if="canAct && !hasHead" v-model:compare="compare" v-model:table="isTable" :can-compare="canCompare" :records="recordsAt" :has-table="hasTable" />
    </div>
  </figure>
</template>

<style>
/*
 * What every drawing shares. One rule of texture holds in the whole product: solid happened; hatched did not, or is
 * not known; grooves are what is under the finger. It stands here once, for all of them.
 */
.drawn, .texture {
    --hatching: repeating-linear-gradient(135deg, var(--edge) 0 1.5px, transparent 1.5px 6px);
    /* The same in the colour of whatever it lies on. */
    --hatching-own: repeating-linear-gradient(135deg, currentColor 0 1.5px, transparent 1.5px 6px);
    --behind: var(--tile);
    --shade: color-mix(in srgb, var(--scrim) 45%, transparent);
    --grooves: repeating-linear-gradient(0deg, color-mix(in srgb, var(--on-bone) 45%, transparent) 0 1px, transparent 1px 5px);
    --grooves-across: repeating-linear-gradient(90deg, color-mix(in srgb, var(--on-bone) 45%, transparent) 0 1px, transparent 1px 5px);
}
.drawn { contain: layout style; display: flex; flex-direction: column; margin: 0; min-inline-size: 0; inline-size: 100%; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); font-variant-numeric: tabular-nums; }
.drawn__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0 var(--space-4); min-block-size: 32px; margin-block-end: var(--space-3); }
.drawn__title { margin: 0; font-size: var(--type-2); font-weight: 500; line-height: var(--leading-head); color: var(--text); text-wrap: pretty; }
.drawn__side { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; min-inline-size: 0; gap: var(--space-2); margin-inline-start: auto; }
.drawn__about { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 0 var(--space-3); margin: 0; font-size: var(--type-0); color: var(--text-3); }
.drawn__legend { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0 0 var(--space-3); padding: 0; list-style: none; font-size: var(--type-0); color: var(--text-2); }
.drawn__legend li { display: inline-flex; align-items: center; gap: 6px; min-inline-size: 0; }
.drawn__key { flex: none; inline-size: 16px; block-size: 10px; border-radius: 3px; background: var(--of, var(--body)); }
.drawn__key.is-solid { box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--edge) 55%, transparent); }
.drawn__key.is-hatched { background: repeating-linear-gradient(135deg, var(--of, var(--edge)) 0 1.5px, transparent 1.5px 4.5px); box-shadow: inset 0 0 0 1px var(--of, var(--edge)); }
.drawn__key.is-line, .drawn__key.is-dashed { block-size: 0; border-radius: 0; border-block-start: 2px solid var(--of, var(--text)); background: none; }
.drawn__key.is-dashed { border-block-start-style: dashed; }
.drawn__key.is-dot { inline-size: 8px; block-size: 8px; border-radius: 50%; }
.drawn__key:is(.is-square, .is-corner) { inline-size: 9px; block-size: 9px; border-radius: 2px; }
.drawn__key.is-corner { rotate: 45deg; }
.drawn__key.is-ring { inline-size: 9px; block-size: 9px; border-radius: 50%; background: none; box-shadow: inset 0 0 0 2px var(--of, var(--text)); }
.drawn__body { position: relative; min-inline-size: 0; }
.drawn__empty { margin: 0; padding-block: var(--space-5); color: var(--text-2); font-size: var(--type-2); }
.drawn__wait { display: flex; align-items: flex-end; gap: 2%; padding-block-end: 28px; opacity: 0.8; }
.drawn__wait i { flex: 1; block-size: 46%; border-radius: 12px 12px 4px 4px; background: var(--up); }
.drawn__wait i:nth-child(3n + 1) { block-size: 62%; }
.drawn__wait i:nth-child(4n) { block-size: 78%; }
.drawn__foot { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); min-block-size: 32px; margin-block-start: var(--space-1); }
.drawn__notes { min-inline-size: 0; color: var(--text-3); font-size: var(--type-0); }
.drawn__notes p { margin: 0; padding-block: 2px; max-inline-size: 68ch; }
.drawn__table { overflow: auto; overscroll-behavior: contain; }
.drawn__table table { inline-size: 100%; border-collapse: collapse; }
.drawn__table :is(th, td) { padding-block: 9px; padding-inline: 0 var(--space-3); border-block-start: 1px solid var(--line); font-weight: 400; white-space: nowrap; }
.drawn__table th { text-align: start; color: var(--text-2); }
.drawn__table thead th { position: sticky; inset-block-start: 0; border: 0; background: var(--behind); color: var(--text-3); font-size: var(--type-0); }
/* Amounts end at the right of their column in both languages, so that their points stand under one another. */
.drawn__table td { direction: ltr; text-align: end; }
.drawn__table thead th:not(:first-child) { direction: ltr; text-align: end; }
.drawn__float { background: var(--float); color: var(--text); border-radius: var(--corner-inner); box-shadow: 0 12px 32px var(--shade); }
.drawn__clip { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.drawn__two { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 2; overflow-wrap: anywhere; }
.drawn__table:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; }
@media (forced-colors: active) { .drawn i { forced-color-adjust: none; } }
</style>
