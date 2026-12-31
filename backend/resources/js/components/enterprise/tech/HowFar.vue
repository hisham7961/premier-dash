<script setup>
/*
 * How far every project of a company is of the hundred of its plan, a lane each on one scale. Full is what is shown, hatched what may be and
 * nobody tells, and the rest of the lane is still to come. A plan whose lane is hatched all over is one nothing is told of; one that waits for a
 * yes is an outline.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import Stretch from '../../marks/Stretch.vue';
import ViewFigure from '../ViewFigure.vue';
import { isAvailable, isRange, rangeOf } from '../../../lib/metric.js';

const props = defineProps({
    /** `[{ key, name, plan, to, progress, waits }]`: `waits` is the word for a plan nobody has answered yet. */
    projects: { type: Array, required: true },
});

const isKnown = (progress) => isAvailable(progress) || isRange(progress);
const share = (value) => Math.min(100, Math.max(0, Number(value)));
/** The parts of a lane in percent of it: what is shown, and what may be beyond that. */
const laneOf = ({ progress, waits }) => {
    if (waits) return [{ key: 'waits', look: 'empty', wide: 100 }];
    if (isAvailable(progress)) return [{ key: 'shown', look: 'full', wide: share(progress.value) }];
    if (!isRange(progress)) return [{ key: 'untold', look: 'unknown', wide: 100 }];
    const { low, high } = rangeOf(progress);

    return [{ key: 'shown', look: 'full', wide: share(low) }, { key: 'untold', look: 'unknown', wide: share(high) - share(low) }];
};
const lanes = computed(() => props.projects.map((one) => ({ ...one, parts: laneOf(one).filter(({ wide }) => wide > 0) })));
</script>

<template>
  <ul class="far">
    <li v-for="one in lanes" :key="one.key">
      <div class="far__words">
        <p class="far__project"><OpenableName :to="one.to"><bdi>{{ one.name }}</bdi></OpenableName></p>
        <p class="far__plan"><bdi>{{ one.plan }}</bdi></p>
      </div>
      <p class="far__figure" :class="{ 'far__figure--waits': one.waits || !isKnown(one.progress) }"><template v-if="one.waits">{{ one.waits }}</template><ViewFigure v-else :metric="one.progress" /></p>
      <span class="far__lane" :class="{ 'far__lane--waits': one.waits }"><Stretch v-for="part in one.parts" :key="part.key" :look="part.look" hue="teal" :round="7" :style="{ inlineSize: `${part.wide}%` }" /></span>
    </li>
  </ul>
</template>

<style scoped>
.far { display: grid; gap: var(--space-6); margin: var(--space-5) 0 0; padding: 0; list-style: none; }
.far p { margin: 0; overflow-wrap: anywhere; }
.far li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: end; gap: var(--space-3) var(--space-4); }
.far__project { font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.far .far__plan { margin-block-start: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.far__figure { font-size: var(--type-5); font-weight: var(--weight-figure); line-height: var(--leading-tight); text-align: end; }
.far .far__figure--waits { font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text-2); }
.far__lane { display: flex; grid-column: 1 / -1; block-size: 28px; overflow: hidden; border-radius: var(--corner-small); background: var(--up); }
.far__lane--waits { background: none; }
@media (max-width: 640px) {
    .far li { grid-template-columns: minmax(0, 1fr); }
    .far__figure { text-align: start; }
}
</style>
