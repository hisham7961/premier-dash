<script setup>
/*
 * One large tile ruled inside: a register, a statement, a record or a paper. No box in the box.
 *
 *     <Sheet :title="…" :period="…" :notes="[…]">
 *         <template #acts>…</template>
 *         <SheetPart :title="…"> … </SheetPart>
 *         <SheetPart :title="…" flush><DataTable … /></SheetPart>
 *         <template #margin>…</template>
 *     </Sheet>
 *
 * `margin` is the column beside a paper: who signed, what it stands on, the days that count. On a phone it follows the paper.
 * `apart` lets each part lie on a piece of its own, for a record: the parts are then many small papers beside the one that is long, and
 * the margin holds what it comes to, what belongs to it and where it is filed.
 * `reads` sets the text of a paper that is read and not looked up. `foot` stands under an edge line.
 */
import { computed, provide, useId } from 'vue';
import NoteLine from '../ui/NoteLine.vue';

const props = defineProps({
    title: { type: String, default: null },
    period: { type: String, default: null },
    /** What changes how it is read: in one line, in sight. */
    notes: { type: Array, default: () => [] },
    level: { type: Number, default: 2 },
    reads: { type: Boolean, default: false },
    /** What stands right above says the name already: it is then only read aloud. */
    quiet: { type: Boolean, default: false },
    /** Each part on a piece of its own. */
    apart: { type: Boolean, default: false },
});

const heading = useId();
provide('table.named', { 'aria-labelledby': heading });
// With no name of its own its parts stand where that name would: the names of a page go down one step at a time.
provide('sheet.step', computed(() => (props.title ? null : props.level)));
</script>

<template>
  <section class="sheet" :class="{ 'sheet--margin': $slots.margin, 'sheet--reads': reads, 'sheet--apart': apart }" :aria-labelledby="title ? heading : null">
    <component :is="`h${level}`" v-if="title && quiet" :id="heading" class="sr-only">{{ title }}</component>
    <header v-if="(title && !quiet) || notes.length > 0 || $slots.acts" class="sheet__head">
      <div class="sheet__names">
        <component :is="`h${level}`" v-if="title && !quiet" :id="heading" class="sheet__title">{{ title }}<span v-if="period" class="sheet__period">{{ ' ' }}<bdi>{{ period }}</bdi></span></component>
        <NoteLine v-if="notes.length > 0" :notes="notes" />
      </div>
      <div v-if="$slots.acts" class="sheet__acts"><slot name="acts" /></div>
    </header>
    <div class="sheet__open">
      <div class="sheet__body"><slot /></div>
      <aside v-if="$slots.margin" class="sheet__margin"><slot name="margin" /></aside>
    </div>
    <footer v-if="$slots.foot" class="sheet__foot"><slot name="foot" /></footer>
  </section>
</template>

<style scoped>
.sheet {
    --table-inset: var(--space-5);
    --control-ground: var(--up);
    /*
     * The sheet answers to its own width, not the window's. The same record stands on a page of its own and beside a
     * register, where the column it is given is a good deal narrower than the window; a margin held open by a window
     * measurement took 300px off a column that had 500 to give, and the lines of the document were cut.
     */
    container-type: inline-size;
    min-width: 0;
    overflow: clip;
    background: linear-gradient(165deg, var(--fill-a), var(--fill-b));
    border-radius: var(--corner-tile);
    box-shadow: inset 0 0 0 1px var(--lit-b), var(--sheet-shade);
    color: var(--text);
}
/* What a filter bar opens reaches over the edge of its sheet and over the one that follows. */
.sheet:has(.filters__more[open]) { position: relative; z-index: 2; overflow: visible; }
.sheet__head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: var(--space-2) var(--space-4); padding: var(--space-5) var(--table-inset) var(--space-3); }
.sheet__names { flex: 1 1 14rem; min-width: 0; }
.sheet__title { margin: 0; font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.sheet__period { color: var(--text-3); font-weight: 400; }
/* A choice wider than the sheet moves inside its own box, and none of it is cut away. */
.sheet__acts { display: flex; flex-wrap: wrap; min-width: 0; max-width: 100%; align-items: center; gap: var(--space-2); }
.sheet__open, .sheet__body, .sheet__margin { min-width: 0; }
.sheet__margin { padding: var(--space-5) var(--table-inset); border-block-start: 1px solid var(--line); color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.sheet__foot { padding: var(--space-4) var(--table-inset); border-block-start: 1px solid var(--line); }
.sheet--reads .sheet__body { font-size: var(--type-3); line-height: var(--leading-read); }
.sheet--reads .sheet__body :deep(p) { max-width: 68ch; }
@media (max-width: 640px) { .sheet { --table-inset: var(--space-4); } }
@container (min-width: 60rem) {
    .sheet--margin:not(.sheet--apart) .sheet__open { display: grid; grid-template-columns: minmax(0, 1fr) 17rem; border-block-start: 1px solid var(--line); }
    .sheet--margin:not(.sheet--apart) .sheet__margin { border-block-start: 0; border-inline-start: 1px solid var(--line); }
}
.sheet--apart { overflow: visible; border-radius: 0; background: none; box-shadow: none; }
.sheet--apart > .sheet__head { padding: 0 var(--space-3) var(--space-3); }
.sheet--apart .sheet__open { border: 0; }
.sheet--apart .sheet__open, .sheet--apart .sheet__body, .sheet--apart .sheet__margin { display: grid; align-content: start; gap: var(--frame-gap); }
.sheet--apart .sheet__margin { grid-template-columns: repeat(auto-fit, minmax(min(100%, 19rem), 1fr)); padding: 0; border: 0; color: inherit; }
/* Several short papers of one record stand beside each other: `<div class="papers">` round their parts. */
.sheet--apart :deep(.papers) { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 18rem), 1fr)); gap: var(--frame-gap); }
.sheet--apart :deep(.part) { overflow: clip; border: 0; border-radius: var(--corner-tile); background: linear-gradient(165deg, var(--fill-a), var(--fill-b)); box-shadow: inset 0 0 0 1px var(--lit-b), var(--sheet-shade); }
/* The margin stands beside the papers where the lines of a document keep all their columns next to it. */
@container (min-width: 76rem) { .sheet--apart.sheet--margin .sheet__open { grid-template-columns: minmax(0, 1fr) 24rem; border: 0; } .sheet--apart.sheet--margin .sheet__margin { grid-template-columns: minmax(0, 1fr); border: 0; } }
/* A table in it lies on the same ground. */
:deep(.table-wrap:not(.table-wrap--framed)) { background: none; }
</style>
