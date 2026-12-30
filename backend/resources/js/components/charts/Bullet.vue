<script setup>
/*
 * What was reached against what was planned: a hatched pill as long as the plan, filled as far as it is reached. What
 * goes past the plan runs over its mark. Every row is measured in per cent of its own plan, so that a small plan and a
 * large one can be read beside each other; the scale says so. With `amounts` they share one scale of amounts instead.
 *
 *     <Bullet :items="[{ key: 'jan', name: 'Nakheel', value: '82000.000', plan: '90000.000', expected: '96000.000' }]" currency="KWD" />
 */
import { computed, nextTick, ref, watch } from 'vue';
import ChartFrame from './ChartFrame.vue';
import { isolate, isolateFigures } from '../figureText.js';
import { toneOf } from './looks.js';
import { useOpening } from './pointer.js';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { known, percent, reach } from './scale.js';
import { goesFrom } from '../../lib/motion.js';

const props = defineProps({
    ...frameProps,
    ...figureProps,
    /** `[{ key, name, value, plan, expected?, note?, isShort?, to? }]`. `isShort` marks what is behind; without it nothing is said about that. */
    items: { type: Array, required: true },
    amounts: { type: Boolean, default: false },
    planName: { type: String, default: null },
    hue: { type: String, default: null },
    height: { type: Number, default: 200 },
});
const say = useSay(props);
const { t } = say;
const { opens } = useOpening();
/** Nothing is a share of a plan of nought. */
const partOf = (value, plan) => { const [one, whole] = [known(value), known(plan)]; if (one === null) return null; return props.amounts ? one : whole > 0 ? one / whole : null; };
const rows = computed(() => props.items.map((item) => ({ item, reached: partOf(item.value, item.plan), goal: props.amounts ? known(item.plan) : known(item.plan) > 0 ? 1 : null, expected: partOf(item.expected, item.plan), share: known(item.plan) > 0 && known(item.value) !== null ? known(item.value) / known(item.plan) : null })));
const scale = computed(() => { const most = Math.max(props.amounts ? 0 : 1, ...rows.value.flatMap(({ reached, goal, expected }) => [reached, goal, expected].map((one) => one ?? 0))); return reach([most], { round: false }); });
/** Somebody who planned three and made thirty does not press everybody else into a corner: the row says it goes on. */
const end = computed(() => (props.amounts ? scale.value.high : Math.min(scale.value.high, 1.6)));
const along = (value) => Math.min(1, Math.max(0, value / end.value));
const drawn = computed(() => rows.value.map((row) => ({ ...row, bar: row.reached === null ? null : along(row.reached), mark: row.goal === null ? null : along(row.goal), ahead: row.expected === null ? null : along(row.expected), isPast: row.reached !== null && row.reached > end.value * 1.0001 })));
const ticks = computed(() => (props.amounts ? reach([end.value], { most: 4 }).ticks : [0, 0.5, 1, 1.5]).filter((tick) => tick <= end.value * 1.001));
const legend = computed(() => [{ key: 'plan', name: props.planName ?? t('chart.kit.plan'), look: 'hatched' }, ...(rows.value.some(({ expected }) => expected !== null) ? [{ key: 'ahead', name: t('chart.kit.forecast'), look: 'dashed' }] : [])]);
const table = computed(() => props.table ?? { head: [t('chart.kit.name'), t('chart.kit.amount'), props.planName ?? t('chart.kit.plan'), t('chart.kit.share'), ...(legend.value.length > 1 ? [t('chart.kit.forecast')] : [])], rows: rows.value.map(({ item, share }) => ({ key: item.key, cells: [item.name, say.full(item.value), say.full(item.plan), say.share(share), ...(legend.value.length > 1 ? [say.full(item.expected)] : [])] })) });

const list = ref(null);
watch(drawn, (now, was) => nextTick(() => list.value?.querySelectorAll('[data-bar]').forEach((el) => {
    const of = (all) => { const row = all.find(({ item }) => String(item.key) === el.dataset.bar); return row?.bar === null || !row ? null : { at: 0, length: row.bar }; };
    goesFrom(el, of(was), of(now), { axis: 'x' });
})));
</script>

<template>
  <ChartFrame v-bind="frameOf(props)" :legend="legend" :notes="notes" :table="table" :height="height" :state="state === 'ready' && items.length === 0 ? 'empty' : state">
    <ul ref="list" class="goals" :style="toneOf(hue)">
      <li v-for="row in drawn" :key="row.item.key" :class="{ 'is-short': row.item.isShort }">
        <p><component :is="opens(row.item.to) ? 'router-link' : 'span'" class="goals__name" :to="opens(row.item.to) ?? undefined"><bdi>{{ row.item.name }}</bdi></component><strong>{{ row.share === null ? say.full(row.item.value) : say.share(row.share, 0) }}</strong></p>
        <div aria-hidden="true">
          <i v-if="row.mark !== null" class="goals__plan" :style="{ inlineSize: percent(row.mark) }" />
          <i v-if="row.bar !== null" :data-bar="row.item.key" class="goals__bar mk is-along mk--on" :class="{ 'is-on': row.isPast }" :style="{ inlineSize: row.bar > 0 ? `max(6px, ${percent(row.bar)})` : 0 }" />
          <i v-else-if="row.mark === null" class="goals__none mk is-none" />
          <i v-if="row.ahead !== null" class="goals__ahead" :style="{ insetInlineStart: percent(row.ahead) }" />
          <i v-if="row.mark !== null" class="goals__mark" :style="{ insetInlineStart: percent(row.mark) }" />
        </div>
        <small><slot name="note" :item="row.item">{{ row.item.note ?? isolateFigures(t('chart.kit.doneOf', { done: say.short(row.item.value), all: say.short(row.item.plan) })) }}</slot></small>
      </li>
      <li class="goals__scale" aria-hidden="true"><span v-for="tick in ticks" :key="tick" :style="{ '--x': tick / end }">{{ amounts ? say.tick(tick) : isolate(say.share(tick, 0)) }}</span></li>
    </ul>
  </ChartFrame>
</template>

<style scoped>
.goals { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.goals p { display: flex; justify-content: space-between; gap: var(--space-3); margin: 0 0 var(--space-2); }
.goals strong { font-weight: var(--weight-name); font-size: var(--type-3); line-height: var(--leading-tight); }
.goals__name { min-inline-size: 0; color: var(--text); overflow-wrap: anywhere; }
a.goals__name { text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 4px; }
.goals div { position: relative; block-size: 32px; border-radius: var(--corner-pill); background: color-mix(in srgb, var(--ring-rest) 55%, transparent); }
.goals small { display: block; margin-block-start: var(--space-1); color: var(--text-3); font-size: var(--type-0); }
.goals i { position: absolute; }
.goals__plan { inset-block: 0; inset-inline-start: 0; border-radius: var(--corner-pill); background: var(--hatching); box-shadow: inset 0 0 0 1px var(--rest-lit); opacity: 0.8; }
.goals__bar { inset-block: 5px; inset-inline-start: 5px; margin-inline-end: var(--space-1); max-inline-size: calc(100% - 5px); border-radius: var(--corner-small); }
.is-short { --a: var(--coral-lit); --b: var(--coral-hue); --c: var(--coral-deep); }
.goals__bar.is-on { border-start-end-radius: 0; border-end-end-radius: 0; mask-image: linear-gradient(to right, black 88%, transparent); }
:dir(rtl) > .goals__bar.is-on { mask-image: linear-gradient(to left, black 88%, transparent); }
.goals__mark { inset-block: -4px; inline-size: 4px; margin-inline-start: -4px; border-radius: 2px; background: var(--text); box-shadow: 0 0 0 2px var(--behind); }
.goals__ahead { inset-block: 1px; border-inline-start: 2.5px dashed var(--text); }
.goals__none { inset: 5px; border-radius: var(--corner-small); }
.goals__scale {
    --way: 1;
    position: relative; block-size: 16px; margin-block-start: calc(-1 * var(--space-2)); container-type: inline-size; color: var(--text-3); font-size: var(--type-0);
}
.goals__scale:dir(rtl) {
    --way: -1;
}
.goals__scale span { position: absolute; inset-inline-start: 0; white-space: nowrap; transform: translateX(calc(var(--way) * clamp(0px, var(--x) * 100cqw - 50%, 100cqw - 100%))); }
</style>
