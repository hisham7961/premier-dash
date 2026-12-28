<script setup>
/*
 * Many things over the same periods, each in a picture of its own and all on one scale, so that a line half as high is
 * half as much. The period under the finger is the same one in all of them.
 */
import { computed, ref } from 'vue';
import ChartFrame from './ChartFrame.vue';
import Spark from './Spark.vue';
import { isolateFigures } from '../figureText.js';
import { useOpening } from './pointer.js';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { known, reach, slotAt } from './scale.js';

const props = defineProps({
    ...frameProps,
    ...figureProps,
    /** `[{ key, name }]` */
    steps: { type: Array, required: true },
    /** `[{ key, name, values, colour?, note?, to? }]` */
    items: { type: Array, required: true },
    height: { type: Number, default: 72 },
    fromNought: { type: Boolean, default: true },
    /** `(item, index) => string|null`: the figure beside it, where the page says more than its size. */
    tell: { type: Function, default: null },
    /** Part of a drawing whose table has these figures. */
    bare: { type: Boolean, default: false },
});
const say = useSay(props);
const { t } = say;
const { opens } = useOpening();
const near = ref(null);
const scale = computed(() => reach(props.items.flatMap(({ values }) => values), { zero: props.fromNought }));
const shown = computed(() => near.value ?? props.steps.length - 1);
const told = (item) => props.tell?.(item, shown.value) ?? (known(item.values[shown.value]) === null ? say.unknown() : say.short(item.values[shown.value]));
function point(event) {
    const box = event.currentTarget.getBoundingClientRect();
    if (box.width) near.value = slotAt((event.clientX - box.left) / box.width, props.steps.length);
}
const table = computed(() => props.table ?? { head: [t('chart.kit.name'), ...props.steps.map(({ name }) => name)], rows: props.items.map((item) => ({ key: item.key, cells: [item.name, ...item.values.map((value) => say.full(value))] })) });
</script>

<template>
  <ChartFrame v-bind="frameOf(props)" :bare="bare" :notes="notes" :table="table" :height="height * 2" :state="state === 'ready' && items.length === 0 ? 'empty' : state">
    <p class="many__at">{{ isolateFigures(steps[shown]?.name ?? '') }}</p>
    <ul class="many">
      <li v-for="item in items" :key="item.key">
        <p><component :is="opens(item.to) ? 'router-link' : 'span'" class="many__name" :to="opens(item.to) ?? undefined"><bdi>{{ item.name }}</bdi></component><span class="many__figure">{{ told(item) }}<slot name="note" :item="item" :index="shown" /></span></p>
        <div aria-hidden="true" @pointermove="point" @pointerleave="near = null"><Spark :values="item.values" width="100%" :height="height" :scale="scale" :colour="item.colour ?? 'var(--b)'" :at="near" area /><i class="many__foot" /></div>
      </li>
    </ul>
  </ChartFrame>
</template>

<style scoped>
.many { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(200px, 44%), 1fr)); gap: var(--space-4) var(--space-5); margin: 0; padding: 0; list-style: none; }
/* A name that needs the line has it, and the pictures of a row still stand on one foot. */
.many li { display: flex; flex-direction: column; justify-content: space-between; min-inline-size: 0; }
.many p { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-2); margin: 0 0 var(--space-1); }
.many__name { max-inline-size: 100%; overflow-wrap: anywhere; color: var(--text-2); font-size: var(--type-0); }
a.many__name { text-decoration: underline; text-underline-offset: 3px; }
.many__figure { flex: none; font-size: var(--type-3); font-weight: var(--weight-name); }
.many div { position: relative; cursor: crosshair; touch-action: pan-y; }
.many__foot { position: absolute; inset-inline: 0; inset-block-end: 0; block-size: 1.5px; background: var(--rest); }
.many__at { margin: 0 0 var(--space-2); font-size: var(--type-0); color: var(--text-3); }
</style>
