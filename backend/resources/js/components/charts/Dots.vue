<script setup>
/*
 * Work that can be counted: a dot for each piece, full where it is done, a coral rhomb where it is late, a ring where it waits.
 * Where there are too many to be seen one dot stands for ten, or a hundred, and the drawing says so.
 *
 *     <Dots :done="14" :all="21" :late="3" name="Tasks" />
 */
import { computed } from 'vue';
import ChartFrame from './ChartFrame.vue';
import { toneOf } from './looks.js';
import { figureProps, frameOf, frameProps, useSay } from './say.js';
import { known } from './scale.js';

const props = defineProps({
    ...frameProps,
    ...figureProps,
    name: { type: String, default: null },
    done: { type: [Number, String], default: null },
    all: { type: [Number, String], default: null },
    /** Of what is not done, how many are late. */
    late: { type: [Number, String], default: 0 },
    lateName: { type: String, default: null },
    /** The most dots a reader still takes in. */
    most: { type: Number, default: 60 },
    hue: { type: String, default: null },
    bare: { type: Boolean, default: false },
});
const say = useSay(props);
const { t } = say;
const whole = computed(() => known(props.all));
const each = computed(() => { let one = 1; while ((whole.value ?? 0) / one > props.most) one *= 10; return one; });
/** Something done is never drawn as nothing done, and something open never as nothing open. */
const scaled = (count, least = 0) => Math.max(count > 0 ? least : 0, Math.floor(count / each.value));
const dots = computed(() => {
    if (whole.value === null || known(props.done) === null) return [];
    const total = Math.ceil(whole.value / each.value);
    const left = whole.value - known(props.done);
    const done = left > 0 ? Math.min(total - 1, scaled(known(props.done), 1)) : total;
    const late = Math.min(total - done, scaled(known(props.late) ?? 0, 1));

    return Array.from({ length: total }, (_, index) => (index < done ? 'done' : index < done + late ? 'late' : 'open'));
});
const said = computed(() => (dots.value.length === 0 ? say.unknown() : t('chart.kit.doneOf', { done: say.count(known(props.done)), all: say.count(whole.value) })));
const notes = computed(() => [...(each.value > 1 ? [t('chart.kit.eachDot', { n: say.count(each.value) })] : []), ...props.notes]);
const table = computed(() => props.table ?? { head: [t('chart.kit.name'), t('chart.kit.amount')], rows: [{ key: 'done', cells: [props.name ?? props.title ?? props.label, said.value] }, ...(props.lateName && known(props.late) ? [{ key: 'late', cells: [props.lateName, say.count(known(props.late))] }] : [])] });
</script>

<template>
  <ChartFrame v-bind="frameOf(props)" :bare="bare" :notes="notes" :table="table">
    <div aria-hidden="true" :style="toneOf(hue)">
      <p class="work"><span v-if="name">{{ name }}</span><strong>{{ said }}</strong><b v-if="lateName && known(late) > 0">{{ lateName }} {{ say.count(known(late)) }}</b></p>
      <p v-if="dots.length > 0" class="work__dots"><i v-for="(look, index) in dots" :key="index" class="mk--in" :style="{ '--n': index / 2 }" :class="`is-${look}`" /></p>
      <p v-else class="work__none" />
    </div>
  </ChartFrame>
</template>

<style scoped>
.work { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); margin: 0 0 var(--space-2); color: var(--text-2); font-size: var(--type-1); }
.work strong { font-weight: var(--weight-name); font-size: var(--type-3); color: var(--text); }
.work b { font-weight: var(--weight-name); color: var(--out); }
.work__dots { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0; }
.work__dots i { inline-size: 18px; block-size: 18px; border-radius: 50%; box-shadow: inset 0 0 0 2px var(--rest-lit); }
.work__dots .is-done { background: var(--b); box-shadow: none; }
.work__dots .is-late { background: var(--coral-hue); box-shadow: none; clip-path: polygon(50% 0, 100% 50%, 50% 100%, 0 50%); border-radius: 0; }
.work__none { block-size: 18px; margin: 0; border-radius: 9px; background: var(--hatching); opacity: 0.4; }
</style>
