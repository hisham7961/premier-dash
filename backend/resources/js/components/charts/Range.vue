<script setup>
/*
 * What may come, in rows: for each case a hatched pill from the lowest to the highest and a mark at the middle. What
 * came is a full dot. A goal or a floor goes down through all of them. For a forecast over time there is `Course`.
 *
 *     <Range :rows="[{ key: 'calm', name: 'As now', low: '210000', middle: '248000', high: '281000' }]" :goals="[{ value: 200000, name: 'Floor' }]" currency="KWD" />
 */
import { computed, ref } from 'vue';
import ChartFrame from './ChartFrame.vue';
import { isolateFigures } from '../figureText.js';
import { toneOf } from './looks.js';
import { useOpening } from './pointer.js';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { down, known, percent, reach, thinned } from './scale.js';
import { useWidth } from './width.js';

const props = defineProps({
    ...frameProps,
    ...figureProps,
    /** `[{ key, name, low, middle, high, actual?, note?, isChosen?, to? }]` */
    rows: { type: Array, required: true },
    /** `[{ value, name }]` */
    goals: { type: Array, default: () => [] },
    fromNought: { type: Boolean, default: false },
    hue: { type: String, default: null },
    height: { type: Number, default: 200 },
});
const at = defineModel('at', { type: [String, Number], default: null });
const say = useSay(props);
const { t } = say;
const { opens } = useOpening();
const host = ref(null);
const width = useWidth(host, 640);
const scale = computed(() => reach([...props.rows.flatMap(({ low, middle, high, actual }) => [low, middle, high, actual]), ...props.goals.map(({ value }) => value)], { zero: props.fromNought, most: width.value < 420 ? 3 : 5 }));
const along = (value) => { const place = down(value, scale.value); return place === null ? null : 1 - place; };
const lines = computed(() => props.rows.map((row) => { const [from, to] = [along(row.low), along(row.high)]; return { row, from, long: from === null || to === null ? null : to - from, middle: along(row.middle), actual: along(row.actual), isAt: at.value === row.key || (at.value === null && row.isChosen) }; }));
const written = computed(() => thinned(scale.value.ticks.map(say.tick), width.value * 0.8));
const said = computed(() => [...(scale.value.low > 0 || scale.value.high < 0 ? [t('chart.kit.notFromNought')] : []), ...props.notes]);
const table = computed(() => props.table ?? { head: [t('chart.kit.name'), t('chart.kit.low'), t('chart.kit.middle'), t('chart.kit.high')], rows: [...props.rows.map((row) => ({ key: row.key, cells: [row.name, say.full(row.low), say.full(row.middle), say.full(row.high)] })), ...props.goals.map((goal) => ({ key: `goal-${goal.name}`, cells: [goal.name, '', say.full(goal.value), ''] }))] });
</script>

<template>
  <ChartFrame v-bind="frameOf(props)" :notes="said" :table="table" :height="height" :state="state === 'ready' && rows.length === 0 ? 'empty' : state">
    <div class="cases" :style="toneOf(hue)">
      <p v-if="goals.length > 0" class="cases__goals" aria-hidden="true"><span v-for="goal in goals" :key="goal.name" :style="{ '--x': along(goal.value) }">{{ isolateFigures(goal.name) }} {{ say.short(goal.value) }}</span></p>
      <ul ref="host">
        <li v-for="line in lines" :key="line.row.key" :class="{ 'is-at': line.isAt }" @pointerenter="at = line.row.key" @pointerleave="at = null">
          <p><component :is="opens(line.row.to) ? 'router-link' : 'span'" class="cases__name" :to="opens(line.row.to) ?? undefined">{{ isolateFigures(line.row.name) }}</component><strong>{{ say.full(line.row.middle) }}</strong></p>
          <div aria-hidden="true">
            <i v-if="line.long !== null" class="cases__pill" :style="{ insetInlineStart: percent(line.from), inlineSize: line.long > 0 ? `max(10px, ${percent(line.long)})` : '10px' }" />
            <i v-if="line.middle !== null" class="cases__middle" :style="{ insetInlineStart: percent(line.middle) }" />
            <i v-if="line.actual !== null" class="cases__actual" :style="{ insetInlineStart: percent(line.actual) }" />
            <i v-if="line.long === null && line.middle === null" class="cases__none" />
          </div>
          <small v-if="line.row.note">{{ isolateFigures(line.row.note) }}</small>
        </li>
        <i v-for="tick in scale.ticks" :key="tick" class="cases__rule" :style="{ insetInlineStart: percent(along(tick)) }" aria-hidden="true" />
        <i v-for="goal in goals" :key="goal.name" class="cases__goal" :style="{ insetInlineStart: percent(along(goal.value)) }" aria-hidden="true" />
      </ul>
      <p class="cases__scale" aria-hidden="true"><template v-for="(tick, index) in scale.ticks" :key="tick"><span v-if="written.has(index)" :style="{ '--x': along(tick) }">{{ say.tick(tick) }}</span></template></p>
    </div>
  </ChartFrame>
</template>

<style scoped>
.cases ul { position: relative; display: grid; gap: var(--space-4); margin: 0; padding: 0 0 var(--space-3); list-style: none; }
.cases li { position: relative; }
.cases li p { display: flex; justify-content: space-between; gap: var(--space-3); margin: 0 0 var(--space-2); }
.cases li :is(.cases__name, strong) { position: relative; z-index: 2; padding-inline: var(--space-1); margin-inline: -4px; background: var(--behind); border-radius: var(--corner-mark); }
.cases__name { min-inline-size: 0; color: var(--text-2); }
a.cases__name { text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 4px; }
.cases li strong { font-weight: var(--weight-name); }
.cases li small { color: var(--text-3); font-size: var(--type-0); }
.cases li div { position: relative; block-size: 30px; }
.cases li i { position: absolute; }
.cases__pill { inset-block: 0; border-radius: 15px; background: repeating-linear-gradient(135deg, var(--b) 0 2.6px, transparent 2.6px 7px), var(--behind); box-shadow: inset 0 0 0 1.5px color-mix(in srgb, var(--b) 60%, transparent); opacity: 0.75; }
.is-at .cases__pill { opacity: 1; box-shadow: inset 0 0 0 2px var(--b); }
.cases__middle { inset-block: -3px; inline-size: 4px; margin-inline-start: -2px; border-radius: 2px; background: var(--text); box-shadow: 0 0 0 2px var(--behind); }
.cases__actual { inset-block-start: 8px; inline-size: 14px; block-size: 14px; margin-inline-start: -7px; border-radius: 50%; background: var(--teal-hue); box-shadow: 0 0 0 2px var(--behind); }
/* On a block of a hue no other hue is told apart from it: what came is a dot in the ink of the block. */
.block .cases__actual { background: var(--on); }
.cases__none { inset: 0; border-radius: 15px; background: var(--hatching); opacity: 0.45; }
.cases__rule, .cases__goal { position: absolute; inset-block: 0; border-inline-start: 1.5px dotted var(--rest); }
.cases__goal { z-index: 1; border-inline-start: 1.5px dashed var(--watch); }
.cases__scale, .cases__goals { position: relative; block-size: 20px; margin: 0; container-type: inline-size; color: var(--text-3); font-size: var(--type-0); }
.cases__goals { color: var(--watch); block-size: 24px; }
.cases__scale span, .cases__goals span {
    --way: 1;
    position: absolute; inset-inline-start: 0; white-space: nowrap; transform: translateX(calc(var(--way) * clamp(0px, var(--x) * 100cqw - 50%, 100cqw - 100%)));
}
.cases__scale span:dir(rtl), .cases__goals span:dir(rtl) {
    --way: -1;
}
</style>
