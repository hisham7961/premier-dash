<script setup>
/*
 * One question asked of several entities, line by line: a column for each of them, and none for all.
 *
 * On a narrow screen the same cells are read an entity at a time. They stand in the order of their
 * column there, so one entity's answers stay together under its name.
 */
import FigureValue from '../../FigureValue.vue';
import { decimalSign } from '../../../lib/money.js';
import { hasFigure } from '../../../lib/entitiesCompared.js';
import { isAvailable } from '../../../lib/metric.js';
import { sayFiguresAreSupposed } from '../../../composables/useEstimates.js';

defineProps({
    /** What the lines are, for the corner of the table. */
    heading: { type: String, required: true },
    /** `{ key, label, part, of, kind?, tone? }`, from `lib/entitiesCompared.js`. A new `part` begins under a rule. */
    lines: { type: Array, required: true },
    /** `{ id, name, about, to? }`, with whatever the lines read. */
    entities: { type: Array, required: true },
    /** Where one figure leads: `(line, entity) => address | null`. */
    toFigure: { type: Function, default: () => null },
});

// Every line that is an estimate is called one, so the word is not repeated in each cell.
sayFiguresAreSupposed();

/* A nought is set quieter than a figure, and a count that wants attention stands out from both. */
function weight(line, metric) {
    if (!hasFigure(metric)) return 'beside__figure--none';
    if (isAvailable(metric) && decimalSign(metric.value) === 0) return 'beside__figure--nought';

    return line.tone ? `beside__figure--${line.tone}` : null;
}
</script>

<template>
  <div class="frame">
    <table class="beside">
      <thead>
        <tr>
          <th scope="col" class="beside__corner">{{ heading }}</th>
          <th v-for="(entity, at) in entities" :key="entity.id" scope="col" class="beside__whose" :style="{ order: at }">
            <router-link v-if="entity.to" :to="entity.to" class="beside__name"><bdi>{{ entity.name }}</bdi></router-link>
            <bdi v-else class="beside__name">{{ entity.name }}</bdi>
            <span class="beside__about">{{ entity.about }}</span>
          </th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="(line, row) in lines" :key="line.key" :class="{ 'beside__part': row > 0 && lines[row - 1].part !== line.part }">
          <th scope="row" class="beside__line">{{ line.label }}</th>
          <td v-for="(entity, at) in entities" :key="entity.id" class="beside__cell" :data-label="line.label" :style="{ order: at }">
            <router-link v-if="hasFigure(line.of(entity)) && toFigure(line, entity)" :to="toFigure(line, entity)" class="beside__figure" :class="weight(line, line.of(entity))">
              <FigureValue :metric="line.of(entity)" :kind="line.kind" />
            </router-link>
            <span v-else class="beside__figure" :class="weight(line, line.of(entity))"><FigureValue :metric="line.of(entity)" :kind="line.kind" /></span>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<style scoped>
.frame {
    container-type: inline-size;
    overflow-x: auto;
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.beside { width: 100%; border-collapse: separate; border-spacing: 0; font-size: var(--type-1); }
.beside th, .beside td { padding: var(--space-3) var(--space-3); text-align: var(--side-of-figures); vertical-align: baseline; border-block-end: 1px solid var(--border); }
.beside tr:last-child > * { border-block-end: 0; }
.beside thead th { vertical-align: bottom; font-weight: var(--weight-word); line-height: var(--leading-body); background: var(--surface-sunken); }
.beside .beside__corner, .beside .beside__line {
    position: sticky;
    inset-inline-start: 0;
    width: 14rem;
    min-width: 11rem;
    text-align: start;
    font-size: var(--type-1);
    font-weight: var(--weight-word);
    line-height: var(--leading-body);
    color: var(--text-muted);
    background: var(--surface);
}
.beside .beside__corner { background: var(--surface-sunken); }
.beside__whose { min-width: 8.5rem; }
.beside__name { color: var(--text); text-decoration: none; text-wrap: balance; }
a.beside__name:hover { color: var(--brand-ink); text-decoration: underline; }
.beside__about { display: block; font-size: var(--type-0); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
.beside__part > * { border-block-start: 1px solid var(--border-control); }
.beside__figure { color: var(--text); text-decoration: none; font-weight: var(--weight-word); }
a.beside__figure:hover { text-decoration: underline; }
/* A column grows for its widest figure, so that a code is not dropped beneath its digits. */
.beside__figure :deep(.fig__run) { flex-wrap: nowrap; }
.beside__figure--nought, .beside__figure--none { font-weight: 400; color: var(--text-muted); }
.beside__figure--danger { color: var(--danger-text); }
.beside__figure--warning { color: var(--warning-text); }

@container (max-width: 40rem) {
    .beside { display: flex; flex-direction: column; }
    .beside thead, .beside tbody, .beside tr { display: contents; }
    .beside .beside__corner, .beside .beside__line { display: none; }
    .beside .beside__whose { padding-block: var(--space-4) var(--space-2); text-align: start; border-block-end: 0; }
    .beside .beside__cell {
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: var(--space-3);
        padding-block: var(--space-2);
        border-block: 0;
    }
    .beside .beside__cell::before { content: attr(data-label); flex: 0 1 auto; text-align: start; font-size: var(--type-1); color: var(--text-muted); }
    .beside .beside__part > .beside__cell { border-block-start: 1px solid var(--border); }
    .beside tr:last-child > .beside__cell { padding-block-end: var(--space-4); border-block-end: 1px solid var(--border-control); }
}
</style>
