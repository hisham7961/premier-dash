<script setup>
/*
 * How many came as far as each step, with what stayed behind between two of them. Every step says its count, its share
 * of the first, and between them what part went on.
 *
 *     <Funnel :steps="[{ key: 'visit', name: 'Visits', value: 41200 }, { key: 'order', name: 'Orders', value: 1240 }]" />
 */
import { computed } from 'vue';
import ChartFrame from './ChartFrame.vue';
import { isolateFigures } from '../figureText.js';
import { useOpening } from './pointer.js';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { known, percent } from './scale.js';

const props = defineProps({
    ...frameProps,
    ...figureProps,
    /** `[{ key, name, value, note?, to? }]` in the order they are passed. */
    steps: { type: Array, required: true },
    height: { type: Number, default: 260 },
});
const say = useSay(props);
const { t } = say;
const { opens } = useOpening();
const most = computed(() => Math.max(0, ...props.steps.map(({ value }) => known(value) ?? 0)));
const first = computed(() => known(props.steps[0]?.value));
const rows = computed(() => props.steps.map((step, index) => {
    const value = known(step.value);
    const before = index > 0 ? known(props.steps[index - 1].value) : null;

    return { step, value, wide: value === null || most.value === 0 ? null : value / most.value, was: before === null || most.value === 0 ? null : before / most.value, ofAll: value === null || !first.value ? null : value / first.value, onward: value === null || !before ? null : value / before };
}));
const table = computed(() => props.table ?? { head: [t('chart.kit.name'), t('chart.kit.amount'), t('chart.kit.share')], rows: rows.value.map(({ step, onward, ofAll }, index) => ({ key: step.key, cells: [step.name, say.full(step.value), index === 0 ? say.share(ofAll) : t('chart.kit.ofBefore', { share: say.share(onward) })] })) });
</script>

<template>
  <ChartFrame v-bind="frameOf(props)" :notes="notes" :table="table" :height="height" :state="state === 'ready' && steps.length === 0 ? 'empty' : state">
    <ol class="steps">
      <template v-for="(row, index) in rows" :key="row.step.key">
        <li v-if="index > 0" class="steps__between" aria-hidden="true">
          <i v-if="row.wide !== null && row.was !== null" :style="{ '--a': percent(row.was), '--b': percent(row.wide) }" />
          <span>{{ row.onward === null ? say.unknown() : isolateFigures(t('chart.kit.ofBefore', { share: say.share(row.onward) })) }}</span>
        </li>
        <li class="steps__one">
          <p><component :is="opens(row.step.to) ? 'router-link' : 'span'" class="steps__name" :to="opens(row.step.to) ?? undefined">{{ isolateFigures(row.step.name) }}</component><strong>{{ say.full(row.step.value) }}</strong><small v-if="row.step.note">{{ isolateFigures(row.step.note) }}</small></p>
          <span class="steps__rail" aria-hidden="true"><i v-if="row.wide !== null" :class="{ 'is-last': index === rows.length - 1 }" :style="{ inlineSize: `max(6px, ${percent(row.wide)})` }" /><i v-else class="is-none" /></span>
        </li>
      </template>
    </ol>
  </ChartFrame>
</template>

<style scoped>
.steps { margin: 0; padding: 0; list-style: none; }
.steps__one p { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); margin: 0 0 6px; }
.steps__name { color: var(--text-2); }
a.steps__name { text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 4px; }
.steps__one strong { font-size: var(--type-3); font-weight: 500; }
.steps__one small { color: var(--text-3); font-size: var(--type-0); }
.steps__rail { display: block; block-size: 30px; }
.steps__rail i { display: block; block-size: 100%; border-radius: 10px; background: var(--body); }
.steps__rail i.is-last { background: var(--bone); }
.steps__rail i.is-none { background: var(--hatching); opacity: 0.4; }
.steps__between { position: relative; display: flex; align-items: center; block-size: 34px; margin-block-end: 8px; }
.steps__between i { position: absolute; inset: 0; background: var(--up); clip-path: polygon(0 0, var(--a) 0, var(--b) 100%, 0 100%); }
:dir(rtl) > .steps__between i, .steps__between:dir(rtl) i { clip-path: polygon(100% 0, calc(100% - var(--a)) 0, calc(100% - var(--b)) 100%, 100% 100%); }
.steps__between span { position: relative; padding-inline-start: var(--space-3); color: var(--text-2); font-size: var(--type-0); }
</style>
