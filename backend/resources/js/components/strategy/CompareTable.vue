<script setup>
/*
 * Things side by side, line by line: companies, brands, competitors, markets, versions of a plan.
 *
 * Nothing in it is added up or put in order. A line that means different things for two of them says so
 * under its name. On a phone each line is a card that names whose every answer is.
 */
import { isolateFigures } from '../figureText.js';
import FactValue from './FactValue.vue';
import OpenableName from '../OpenableName.vue';
import { useI18n } from '../../i18n/index.js';

defineProps({
    /** `[{ key, name, to?, note? }]`, the columns. */
    things: { type: Array, required: true },
    /** `[{ key, label, note?, facts: { [key of the thing]: fact } }]`. A fact is what `FactValue` takes; one that is missing is not known.
     *  `none: { keys, says }` names the things that have nothing on this line: on a phone the sentence stands for them all. */
    lines: { type: Array, required: true },
    /** What is compared, for whoever hears the table. */
    caption: { type: String, required: true },
});

const { t } = useI18n();
</script>

<template>
  <div class="compare" tabindex="0" role="region" :aria-label="caption">
    <table :style="{ '--things': things.length }">
      <caption class="sr-only">{{ caption }}</caption>
      <thead>
        <tr>
          <th scope="col" class="compare__line"><span class="sr-only">{{ t('strategy.parts.compare.line') }}</span></th>
          <th v-for="thing in things" :key="thing.key" scope="col">
            <OpenableName :to="thing.to ?? null"><bdi>{{ thing.name }}</bdi></OpenableName>
            <span v-if="thing.note" class="compare__note">{{ isolateFigures(thing.note) }}</span>
          </th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="line in lines" :key="line.key">
          <th scope="row" class="compare__line">
            {{ line.label }}
            <span v-if="line.note" class="compare__note">{{ isolateFigures(line.note) }}</span>
          </th>
          <td v-for="thing in things" :key="thing.key" :class="{ 'compare__cell--none': line.none?.keys.includes(thing.key) }">
            <p class="compare__whose" aria-hidden="true"><bdi>{{ thing.name }}</bdi></p>
            <slot :name="`cell-${line.key}`" :fact="line.facts?.[thing.key] ?? null" :thing="thing" :line="line">
              <FactValue :fact="line.facts?.[thing.key] ?? null" />
            </slot>
          </td>
          <td v-if="line.none" class="compare__rest" aria-hidden="true">{{ isolateFigures(line.none.says) }}</td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<style scoped>
.compare { overflow-x: auto; background: var(--surface); border-radius: var(--radius-lg); }
.compare:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: 2px; }
table { width: 100%; min-width: calc(11rem + var(--things) * 11rem); border-collapse: separate; border-spacing: 0; table-layout: fixed; }
th, td { padding: var(--space-3) var(--space-4); text-align: start; vertical-align: top; }
thead th { font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--text); border-block-end: 1px solid var(--border); overflow-wrap: anywhere; }
tbody tr + tr > * { border-block-start: 1px solid var(--border); }
/* What a line is about stays in view while the columns are moved. */
.compare__line { position: sticky; inset-inline-start: 0; z-index: 1; width: 11rem; font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--text); background: var(--surface); }
.compare__note { display: block; white-space: pre-line; margin-block-start: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); font-weight: 400; color: var(--text-muted); }
.compare__whose, .compare__rest { display: none; }
@media (max-width: 640px) {
    .compare { overflow: visible; background: none; border: 0; border-radius: 0; }
    table { min-width: 0; }
    table, tbody, tr, th, td { display: block; }
    thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
    tbody tr { margin-block-end: var(--space-2); background: var(--surface); border-radius: var(--radius-lg); }
    tbody tr + tr > * { border-block-start: 0; }
    .compare__line { position: static; width: auto; padding: var(--space-3) var(--space-4) var(--space-1); font-size: var(--type-2); background: none; }
    /* A short answer stands beside the name of whose it is, all of them under one another. A longer one goes under it. */
    td { display: flex; flex-wrap: wrap; align-items: baseline; gap: 2px 5%; padding: var(--space-3) var(--space-4); }
    td > * { flex: 999 1 auto; max-width: 100%; min-width: 0; }
    tbody tr > td + td { border-block-start: 1px solid var(--border); }
    .compare__whose { display: block; flex: 1 0 42%; margin: 0; font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
    /* Those of whom nothing is known on this line are named in one sentence, and not in a cell each. */
    .compare__cell--none { position: absolute; width: 1px; height: 1px; padding: 0; overflow: hidden; clip-path: inset(50%); border: 0; }
    tbody tr > .compare__rest { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
}
</style>
