<script setup>
/* The steps somebody or something goes through. A step nobody measures keeps its place, with a broken line and why. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import ViewFigure from '../ViewFigure.vue';
import WhyMissing from '../WhyMissing.vue';
import { isAvailable } from '../../../lib/metric.js';
import { lengthOf, longestOf, written } from '../../../lib/enterprise/figures.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ block: { type: Object, required: true } });
const { t, tn, locale } = useI18n();

const longest = computed(() => longestOf(props.block.stages.map(({ value }) => value)));
const stages = computed(() => props.block.stages.map((stage) => ({
    ...stage,
    name: sentenceOf(stage.title, locale.value),
    length: lengthOf(stage.value, longest.value),
    before: isAvailable(stage.of_before) ? t('enterprise.ground.ofBefore', { share: written(stage.of_before, { t, tn, locale: locale.value }) }) : null,
})));
</script>

<template>
  <div class="funnel">
    <ol class="funnel__all">
      <li v-for="stage in stages" :key="stage.key" class="stage">
        <span class="stage__name"><OpenableName :to="stage.link">{{ stage.name }}</OpenableName></span>
        <span class="stage__value figure-column"><ViewFigure :metric="stage.value" /></span>
        <span class="stage__track" :class="{ 'stage__track--none': stage.length === null }" aria-hidden="true"><span v-if="stage.length" class="stage__fill" :style="{ inlineSize: `${stage.length}%` }" /></span>
        <span v-if="stage.before" class="stage__before figures">{{ stage.before }}</span>
      </li>
    </ol>
    <WhyMissing :figures="stages.map(({ name, value }) => ({ label: name, metric: value }))" />
  </div>
</template>

<style scoped>
.funnel { display: grid; gap: var(--space-3); padding: var(--space-4) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.funnel__all { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-3) var(--space-4); margin: 0; padding: 0; list-style: none; }
.stage { display: grid; grid-column: 1 / -1; grid-template-columns: subgrid; align-items: baseline; gap: var(--space-1) var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); }
.stage__name { min-width: 0; font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.stage__value { font-weight: 500; color: var(--text); text-align: var(--side-of-figures); }
.stage__track { grid-column: 1 / -1; height: 18px; }
.stage__track--none { border: 1px dashed var(--border-strong); border-radius: var(--corner-mark); }
.stage__fill { display: block; height: 100%; background: var(--brand-500); border-start-end-radius: var(--corner-mark); border-end-end-radius: var(--corner-mark); }
.stage__before { grid-column: 1 / -1; font-size: var(--type-1); color: var(--text-muted); }
</style>
