<script setup>
/*
 * What every company still has open, one line for each company and a dot for each thing: breached in coral, past its day in amber,
 * where it stands unknown as rings, and questions nobody settled. A company whose count is not known says so in words, and none of
 * the lines is added to another. A figure is the way to its rows. Companies nothing can be counted of are named together under the others.
 */
import { computed } from 'vue';
import DotCount from '../../layout/DotCount.vue';
import FigureValue from '../../FigureValue.vue';
import OpenableName from '../../OpenableName.vue';
import { hasFigure } from '../../../lib/entitiesCompared.js';

const props = defineProps({
    /** `{ key, label, of }` */
    lines: { type: Array, required: true },
    entities: { type: Array, required: true },
    toFigure: { type: Function, required: true },
});
const HUES = { in_breach: 'coral', overdue: 'amber', unknown: 'graphite', questions: 'sky' };
const isSilent = (entity) => props.lines.every((line) => !hasFigure(line.of(entity)));
const counted = computed(() => props.entities.filter((entity) => !isSilent(entity)));
const silent = computed(() => props.entities.filter(isSilent));
const count = (metric) => Number(metric.value);
</script>

<template>
  <ul class="open">
    <li v-for="entity in counted" :key="entity.id">
      <p class="open__who"><OpenableName :to="entity.to"><bdi>{{ entity.name }}</bdi></OpenableName><span>{{ entity.about }}</span></p>
      <dl>
        <div v-for="line in lines" :key="line.key" :class="{ 'is-none': !hasFigure(line.of(entity)) || count(line.of(entity)) === 0 }">
          <dt>{{ line.label }}</dt>
          <dd>
            <OpenableName :to="hasFigure(line.of(entity)) ? toFigure(line, entity) : null"><FigureValue :metric="line.of(entity)" kind="count" /></OpenableName>
            <DotCount v-if="hasFigure(line.of(entity)) && count(line.of(entity)) > 0" :count="count(line.of(entity))" :hue="HUES[line.key]" :lines="2" />
          </dd>
        </div>
      </dl>
    </li>
    <li v-if="silent.length > 0" class="open__silent">
      <FigureValue :metric="lines[0].of(silent[0])" kind="count" />
      <p v-for="entity in silent" :key="entity.id"><OpenableName :to="entity.to"><bdi>{{ entity.name }}</bdi></OpenableName> <span>{{ entity.about }}</span></p>
    </li>
  </ul>
</template>

<style scoped>
.open { container-type: inline-size; display: grid; align-content: space-between; min-block-size: 100%; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.open li { display: grid; gap: var(--space-3) var(--space-5); min-width: 0; }
.open__who { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); }
.open__who :deep(a) { color: inherit; }
.open__who span { display: block; font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.open .open__silent { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.open__silent p { margin: 0; color: var(--text-2); }
.open__silent :deep(a) { color: inherit; }
.open__silent p span { color: var(--text-3); }
.open dl { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-3) var(--space-4); margin: 0; }
.open dt { font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-3); }
.open dd { display: grid; gap: var(--space-2); margin: 0; font-size: var(--figure-small); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.open dd :deep(a) { color: inherit; text-decoration: none; }
.open .is-none dd { font-size: var(--type-2); font-weight: var(--weight-text); color: var(--text-3); }
@container (min-width: 46rem) {
    .open li { grid-template-columns: minmax(0, 15rem) minmax(0, 1fr); }
    .open dl { grid-template-columns: repeat(4, minmax(0, 1fr)); }
}
</style>
