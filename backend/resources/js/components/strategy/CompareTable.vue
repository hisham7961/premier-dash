<script setup>
/*
 * Things side by side, line by line: options, companies, brands, competitors, markets, versions of a plan.
 *
 * What tells them apart is the grid. A line on which every one of them says the same leaves it and is said once beneath,
 * and so are the lines nobody knows for any of them. One that says a single sentence to every line says it once, over the
 * height of the grid. The one that was chosen, or that is ours, stands on a ground of its own. Nothing is added up or put
 * in order. On a phone each line stands by itself and names whose every answer is.
 */
import { computed, useSlots } from 'vue';
import FactValue from './FactValue.vue';
import OpenableName from '../OpenableName.vue';
import UsualLine from './UsualLine.vue';
import { formatList } from '../../lib/format.js';
import { isolateFigures } from '../figureText.js';
import { provideUsual } from '../../composables/useUsual.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** `[{ key, name, to?, note?, chosen?, says? }]`, the columns. `chosen` is a word (`Chosen`, `Ours`) and marks the
     *  column; `says` stands for every line of a thing that has one answer to all of them. */
    things: { type: Array, required: true },
    /** `[{ key, label, note?, keep?, facts: { [key of the thing]: fact } }]`. A fact is what `FactValue` takes; one that is missing is not known.
     *  `none: { keys, says }` names the things that have nothing on this line: on a phone the sentence stands for them all.
     *  `keep` holds a line in the grid although all of them say the same. `group` names what a line and those after it are about. */
    lines: { type: Array, required: true },
    /** What is compared, for whoever hears the table. */
    caption: { type: String, required: true },
    /** Every answer is a figure: on a phone those of one line stand beside each other, each under the name of whose it is. */
    figures: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const slots = useSlots();

const told = computed(() => props.things.filter(({ says }) => !says));
const factOf = (line, thing) => line.facts?.[thing.key] ?? null;
const isNothing = (fact) => fact === null || !['figure', 'count', 'value', 'text', 'said', 'why_none'].some((key) => fact[key] !== null && fact[key] !== undefined && fact[key] !== '');
/** A line drawn by the page is the page's own: only what is a fact here can be weighed. */
const weighs = (line) => line.facts && !line.keep && !slots[`cell-${line.key}`] && told.value.length > 1;
const isUnknown = (line) => line.facts && !line.keep && !slots[`cell-${line.key}`] && props.things.length > 1 && told.value.every((thing) => isNothing(factOf(line, thing)));
const isSame = (line) => weighs(line) && !isUnknown(line) && new Set(told.value.map((thing) => JSON.stringify(factOf(line, thing)))).size === 1;

const apart = computed(() => props.lines.filter((line) => !isSame(line) && !isUnknown(line)));
/** Where they differ in nothing at all, the grid is what shows it. */
const grid = computed(() => (apart.value.length === 0 ? props.lines : apart.value));
const same = computed(() => (apart.value.length === 0 ? [] : props.lines.filter(isSame)));
const unknown = computed(() => (apart.value.length === 0 ? [] : props.lines.filter(isUnknown)));

const usual = provideUsual(() => grid.value.flatMap((line) => (slots[`cell-${line.key}`] ? [] : told.value.map((thing) => factOf(line, thing)))));
</script>

<template>
  <div class="compare" :class="{ 'is-figures': figures }">
    <div class="compare__open" tabindex="0" role="group" :aria-label="caption">
      <table :class="{ 'is-few': things.length < 4 }" :style="{ '--things': things.length }">
        <caption class="sr-only">{{ caption }}</caption>
        <thead>
          <tr>
            <th scope="col" class="compare__line"><span class="sr-only">{{ t('strategy.parts.compare.line') }}</span></th>
            <th v-for="thing in things" :key="thing.key" scope="col" :class="{ 'is-chosen': thing.chosen }">
              <span class="compare__head">
                <OpenableName class="compare__name" :to="thing.to ?? null"><bdi>{{ thing.name }}</bdi></OpenableName>
                <span v-if="typeof thing.chosen === 'string'" class="compare__chosen">{{ thing.chosen }}</span>
              </span>
              <span v-if="thing.note" class="compare__note">{{ isolateFigures(thing.note) }}</span>
            </th>
          </tr>
        </thead>
        <tbody>
          <template v-for="(line, at) in grid" :key="line.key">
            <tr v-if="line.group && line.group !== grid[at - 1]?.group"><th scope="rowgroup" class="compare__group" :colspan="things.length + 1">{{ line.group }}</th></tr>
            <tr>
              <th scope="row" class="compare__line">
                <slot name="line" :line="line">{{ line.label }}
                <span v-if="line.note" class="compare__note">{{ isolateFigures(line.note) }}</span></slot>
              </th>
              <template v-for="thing in things" :key="thing.key">
                <td v-if="thing.says && at === 0" class="compare__says" :rowspan="grid.length" :class="{ 'is-chosen': thing.chosen }">
                  <p class="compare__whose" aria-hidden="true"><bdi>{{ thing.name }}</bdi></p>
                  <p>{{ isolateFigures(thing.says) }}</p>
                </td>
                <td v-else-if="!thing.says" :class="{ 'compare__cell--none': line.none?.keys.includes(thing.key), 'is-chosen': thing.chosen }">
                  <p class="compare__whose" aria-hidden="true"><bdi>{{ thing.name }}</bdi></p>
                  <slot :name="`cell-${line.key}`" :fact="factOf(line, thing)" :thing="thing" :line="line">
                    <FactValue :fact="factOf(line, thing)" />
                  </slot>
                </td>
              </template>
              <td v-if="line.none" class="compare__rest" aria-hidden="true">{{ isolateFigures(line.none.says) }}</td>
            </tr>
          </template>
        </tbody>
      </table>
    </div>
    <div v-if="same.length > 0" class="compare__same">
      <p class="compare__heading">{{ t('strategy.parts.compare.same') }}</p>
      <dl>
        <div v-for="line in same" :key="line.key">
          <dt>{{ line.label }}<span v-if="line.note" class="compare__note">{{ isolateFigures(line.note) }}</span></dt>
          <dd><FactValue :fact="factOf(line, told[0])" /></dd>
        </div>
      </dl>
    </div>
    <p v-if="unknown.length > 0" class="compare__unknown">{{ t('strategy.parts.compare.unknown', { what: formatList(unknown.map(({ label }) => label), locale) }) }}</p>
    <UsualLine :usual="usual" />
  </div>
</template>

<style scoped>
.compare { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); padding: var(--box-inset, var(--space-5)); background: var(--box-ground, var(--tile)); border-radius: var(--corner-tile); }
.compare__open { container-type: inline-size; overflow-x: auto; }
.compare__open:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; border-radius: var(--corner-inner); }
/* Columns of one width: what is wider would seem to weigh more. */
table { width: 100%; min-width: calc(10rem + var(--things) * 11rem); border-collapse: separate; border-spacing: 0; table-layout: fixed; }
th, td { padding: var(--space-3) var(--space-4); text-align: start; vertical-align: top; }
thead th { padding-block: var(--space-4) var(--space-3); vertical-align: bottom; font-weight: 400; color: var(--text); border-block-end: 1px solid var(--line); overflow-wrap: anywhere; }
.compare__name { font-size: var(--type-3); line-height: var(--leading-head); font-weight: 500; color: var(--text); }
a.compare__name { text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 0.3em; }
a.compare__name:hover { text-decoration-color: currentColor; }
/* What a line is about stays in view while the columns are moved. */
.compare__line { position: sticky; inset-inline-start: 0; z-index: 1; width: 11rem; padding-inline-start: 0; font-size: var(--type-1); line-height: var(--leading-body); font-weight: 400; color: var(--text-2); background: var(--tile); }
/* Where all the columns have room nothing passes under it, and the ground of the piece shows. */
@container (min-width: 43rem) { .is-few .compare__line { background: none; } }
@container (min-width: 65rem) { .compare__line { background: none; } }
.compare__note { display: block; white-space: pre-line; margin-block-start: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); font-weight: 400; color: var(--text-3); }
.compare__group { padding-block: var(--space-5) var(--space-2); padding-inline-start: 0; font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.compare__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); }
.compare__chosen { padding: var(--space-1) var(--space-3); border-radius: var(--corner-pill); background: var(--bone); color: var(--on-bone); font-size: var(--type-1); line-height: var(--leading-body); }
.is-chosen { background: var(--up); }
thead .is-chosen { border-start-start-radius: var(--corner-inner); border-start-end-radius: var(--corner-inner); }
tbody tr:last-child .is-chosen, .compare__says.is-chosen { border-end-start-radius: var(--corner-inner); border-end-end-radius: var(--corner-inner); }
.compare__says { color: var(--text-2); font-size: var(--type-2); line-height: var(--leading-read); }
.compare__says p { max-width: 34ch; margin: 0; }
.compare__whose, .compare__rest { display: none; }
.compare__same { display: grid; gap: var(--space-2); }
.compare__heading, .compare__unknown { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.compare__same dl { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 15rem), 1fr)); gap: var(--space-3) var(--space-5); margin: 0; }
.compare__same dt { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.compare__same dd { margin: 0; }
@media (max-width: 640px) {
    .compare { padding: var(--box-inset, var(--space-4)); }
    .compare__open { overflow: visible; }
    table { min-width: 0; }
    table, tbody, th, td { display: block; }
    tbody { display: grid; gap: var(--space-5); }
    tbody tr { display: flex; flex-direction: column; }
    thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
    .compare__line { position: static; width: auto; padding: 0 0 var(--space-1); font-size: var(--type-2); font-weight: 500; color: var(--text); background: none; }
    .compare__line .compare__note { margin: 0; }
    /* A short answer stands beside the name of whose it is, all of them under one another. A longer one goes under it. */
    td { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); padding: var(--space-2) 0; }
    td > * { flex: 999 1 auto; max-width: 100%; min-width: 0; }
    td.is-chosen { margin-inline: calc(-1 * var(--space-3)); padding-inline: var(--space-3); border-radius: var(--corner-inner); }
    .compare__whose { display: block; flex: 1 0 42%; margin: 0; font-size: var(--type-1); color: var(--text-2); }
    /* Figures keep one line of three, and one too long for it goes under the others. */
    .is-figures tbody { gap: var(--space-4); }
    .is-figures tbody tr { flex-flow: row wrap; gap: var(--space-1) var(--space-3); }
    .is-figures .compare__line { flex: 1 0 100%; padding: 0; }
    .is-figures td { flex: 1 1 calc((100% - 2 * var(--space-3)) / 3); flex-direction: column; gap: 0; padding: 0; font-size: var(--type-1); white-space: nowrap; }
    .is-figures td > * { flex: none; font-size: var(--type-1); }
    .is-figures .compare__whose { font-size: var(--type-0); color: var(--text-3); }
    /* What one of them says to every line stands under the last of the first, and once. */
    .compare__says { order: 9; }
    .compare__says p:not(.compare__whose) { font-size: var(--type-1); }
    /* Those of whom nothing is known on this line are named in one sentence, and not in a cell each. */
    .compare__cell--none { position: absolute; width: 1px; height: 1px; padding: 0; overflow: hidden; clip-path: inset(50%); }
    .compare__rest { display: block; padding: var(--space-1) 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
}
</style>
