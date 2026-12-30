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
import { toneOf } from './looks.js';
import { useOpening } from './pointer.js';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { known, percent } from './scale.js';

const props = defineProps({
    ...frameProps,
    ...figureProps,
    /** `[{ key, name, value, note?, to? }]` in the order they are passed. */
    steps: { type: Array, required: true },
    hue: { type: String, default: null },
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
    <ol class="steps" :style="toneOf(hue)">
      <template v-for="(row, index) in rows" :key="row.step.key">
        <li v-if="index > 0" class="steps__between" :class="{ 'is-blank': row.onward === null }" aria-hidden="true">
          <i v-if="row.wide !== null && row.was !== null" :style="{ '--w1': percent(row.was), '--w2': percent(row.wide) }" />
          <span v-if="row.onward !== null">{{ isolateFigures(t('chart.kit.ofBefore', { share: say.share(row.onward) })) }}</span>
        </li>
        <li class="steps__one">
          <p><component :is="opens(row.step.to) ? 'router-link' : 'span'" class="steps__name" :to="opens(row.step.to) ?? undefined">{{ isolateFigures(row.step.name) }}</component><strong>{{ say.full(row.step.value) }}</strong><small v-if="row.step.note">{{ isolateFigures(row.step.note) }}</small></p>
          <span class="steps__rail" aria-hidden="true"><i v-if="row.wide !== null" class="mk is-along mk--on" :style="{ '--n': index * 3, inlineSize: row.wide > 0 ? `max(6px, ${percent(row.wide)})` : 0 }" /><i v-else class="mk is-none" /></span>
        </li>
      </template>
    </ol>
  </ChartFrame>
</template>

<style scoped>
.steps { margin: 0; padding: 0; list-style: none; }
.steps__one p { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); margin: 0 0 var(--space-2); }
.steps__name { color: var(--text-2); }
a.steps__name { text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 4px; }
.steps__one strong { font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.steps__one small { color: var(--text-3); font-size: var(--type-0); }
.steps__rail { display: block; block-size: 40px; border-radius: var(--corner-small); background: color-mix(in srgb, var(--ring-rest) 40%, transparent); }
.steps__rail i { display: block; block-size: 100%; border-radius: var(--corner-small); }
.steps__between { position: relative; display: flex; align-items: center; block-size: 38px; margin-block-end: 6px; }
/* Between a step that is known and one that is not there is no share to tell. */
.steps__between.is-blank { block-size: var(--space-4); margin: 0; }
/* What stayed behind: the ground narrows from the width of the one to the width of the next. */
.steps__between i { position: absolute; inset: 0; background: linear-gradient(180deg, color-mix(in srgb, var(--b) 30%, transparent), color-mix(in srgb, var(--b) 8%, transparent)); clip-path: polygon(0 0, var(--w1) 0, var(--w2) 100%, 0 100%); }
:dir(rtl) > .steps__between i, .steps__between:dir(rtl) i { clip-path: polygon(100% 0, calc(100% - var(--w1)) 0, calc(100% - var(--w2)) 100%, 100% 100%); }
.steps__between span { position: relative; padding-inline-start: var(--space-4); color: var(--text); font-size: var(--type-0); font-weight: var(--weight-word); }
</style>
