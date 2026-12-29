<script setup>
/*
 * Figures of a view beside each other: the first of them the largest, and under each its name how far it moved, what it was, what it
 * means and its course. Not one of them is a box: the piece they stand on is one.
 */
import { computed } from 'vue';
import BigFigure from '../opening/BigFigure.vue';
import ChangeBadge from '../../ChangeBadge.vue';
import OpenableName from '../../OpenableName.vue';
import Tiny from '../../marks/Tiny.vue';
import WhyMissing from '../WhyMissing.vue';
import { areAllEstimates } from '../../../lib/enterprise/composition.js';
import { hueOfFigure } from '../../../lib/enterprise/matters.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useTiles } from '../../../composables/useTiles.js';

const props = defineProps({ block: { type: Object, required: true } });
const { t } = useI18n();
const { read } = useTiles();
const all = computed(() => props.block.tiles.map(read));
const estimated = computed(() => areAllEstimates(props.block.tiles.map(({ value }) => value)));
</script>

<template>
  <div class="figures-of" :class="{ 'says-once': estimated }">
    <dl class="figures-of__all">
      <div v-for="one in all" :key="one.key" class="figures-of__one" :class="[`hue-${hueOfFigure(one.key)}`, { 'figures-of__one--leads': one.link }]">
        <dt><OpenableName :to="one.link" class="figures-of__link">{{ one.label }}</OpenableName></dt>
        <dd class="big figures-of__value"><BigFigure :metric="one.value" /></dd>
        <dd v-if="one.moved || one.before" class="figures-of__moved"><ChangeBadge v-if="one.moved" :percent="one.change" :said="one.moved" :favourable="one.welcome" :unjudged="one.welcome === null" /><span v-if="one.before" class="figures">{{ one.before }}</span></dd>
        <dd v-if="one.note" class="figures-of__note">{{ isolateFigures(one.note) }}</dd>
        <dd v-if="one.hasCourse" class="figures-of__course"><Tiny :values="one.course.map((value) => (value === null ? null : Number(value)))" :hue="hueOfFigure(one.key)" :height="36" :label="t('enterprise.ground.course', { title: one.label })" /></dd>
      </div>
    </dl>
    <p v-if="estimated" class="figures-of__once">{{ t('enterprise.ground.allEstimated') }}</p>
    <WhyMissing :figures="all.map(({ label, value }) => ({ label, metric: value }))" />
  </div>
</template>

<style scoped>
.figures-of { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.figures-of__all { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr)); gap: var(--space-5); margin: 0; }
.figures-of__one { min-width: 0; }
.figures-of dt { color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-head); }
.figures-of dd { margin: var(--space-2) 0 0; }
.figures-of__value { font-size: var(--figure-middle); }
.figures-of__one:first-child:not(:only-child) .figures-of__value { font-size: var(--type-5); line-height: var(--leading-tight); }
.figures-of__link { color: inherit; text-decoration-color: var(--edge); text-underline-offset: 0.3em; }
.figures-of__moved { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-2); color: var(--text-3); font-size: var(--type-0); }
.figures-of__note { color: var(--text-3); font-size: var(--type-0); line-height: var(--leading-body); }
@media (max-width: 640px) { .figures-of__all { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-4); } .figures-of__one:first-child:not(:only-child) { grid-column: 1 / -1; } }
.figures-of__once { margin: 0; color: var(--text-3); font-size: var(--type-0); }
</style>
