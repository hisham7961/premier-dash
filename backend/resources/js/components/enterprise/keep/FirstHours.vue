<script setup>
/*
 * The time from the moment it is gone to the moment work goes on, with each step planted on it at the minute it is to be done by. The time is full
 * where a trial showed that the plan works and hatched as long as nobody tried it. A step that would come after work goes on again is coral. The
 * way grows by hour, day and week and not by minutes, so that a quarter of an hour and a fortnight both have room. Time runs to the right in both
 * languages. A step without a time stands only in the list under it.
 */
import { computed, ref } from 'vue';
import Stretch from '../../marks/Stretch.vue';
import { useWidth } from '../../charts/width.js';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';
import { away, toward } from '../../../lib/pointed.js';

const props = defineProps({
    /** As the server sends them: `[{ text, who, within_minutes }]`. */
    steps: { type: Array, required: true },
    back: { type: Number, default: null },
    isTried: { type: Boolean, required: true },
    near: { type: Number, default: null },
});
const emit = defineEmits(['update:near']);
const { t, locale } = useI18n();
const word = (key) => t(`enterprise.keep.${key}`);
const host = ref(null);
const width = useWidth(host, 760);

const LINES = [[60, 'hour'], [1440, 'day'], [10_080, 'week'], [43_200, 'month']];
const DISC = 34;
const planted = computed(() => props.steps.map((step, at) => ({ at, minutes: step.within_minutes })).filter(({ minutes }) => minutes > 0).sort((one, other) => one.minutes - other.minutes));
const told = computed(() => [props.back, ...planted.value.map(({ minutes }) => minutes)].filter((one) => one > 0));
const least = computed(() => Math.min(...told.value) / 3);
const most = computed(() => Math.max(...told.value));
const farOf = (minutes) => (Math.log(minutes / least.value) / Math.log(most.value / least.value)) * 100;
/** Steps that fall on the same moment stand over each other, each on its own stem. */
const flags = computed(() => {
    const ends = [];

    return planted.value.map((one) => {
        const x = (farOf(one.minutes) / 100) * width.value;
        let row = ends.findIndex((end) => x - end >= DISC + 4);
        if (row === -1) row = ends.length;
        ends[row] = x;

        return { ...one, x: Math.min(x, width.value - DISC / 2), row, isLate: props.back !== null && one.minutes > props.back };
    });
});
const rows = computed(() => Math.max(1, ...flags.value.map(({ row }) => row + 1)));
const end = computed(() => (props.back > 0 ? farOf(props.back) : 100));
const lines = computed(() => LINES.filter(([minutes]) => minutes > least.value * 1.4 && minutes < most.value * 0.98).map(([minutes, key]) => ({ key, at: farOf(minutes) })));
const named = computed(() => lines.value.filter(({ at }, index, all) => at > 14 && at < 90 && (index === 0 || ((at - all[index - 1].at) / 100) * width.value > 60)));
</script>

<template>
  <div v-if="told.length > 0" ref="host" class="hours" dir="ltr" aria-hidden="true" v-on="away(() => { emit('update:near', null); })">
    <div class="hours__flags" :style="{ blockSize: `${rows * (DISC + 6) + 12}px` }">
      <span v-for="one in flags" :key="one.at" :class="[one.isLate ? 'hue-coral' : 'hue-teal', { 'is-far': near !== null && near !== one.at }]" :style="{ insetInlineStart: `${one.x}px`, blockSize: `${(one.row + 1) * (DISC + 6) + 12}px`, zIndex: rows - one.row }" v-on="toward(() => { emit('update:near', one.at); })"><b>{{ formatNumber(one.at + 1, { locale }) }}</b></span>
    </div>
    <div class="hours__way">
      <Stretch :look="back === null ? 'empty' : isTried ? 'full' : 'open'" hue="teal" :round="8" :style="{ inlineSize: `${end}%` }" />
      <i v-for="line in lines" :key="line.key" :style="{ insetInlineStart: `${line.at}%` }" />
    </div>
    <p class="hours__scale"><span>{{ word('gone') }}</span><span v-for="line in named" :key="line.key" class="is-between" :style="{ insetInlineStart: `${line.at}%` }">{{ word(`rings.${line.key}`) }}</span><span v-if="back !== null && end > 90">{{ word('back') }}</span></p>
  </div>
</template>

<style scoped>
.hours__flags { position: relative; }
.hours__flags span { position: absolute; inset-block-end: 0; inline-size: 2px; transform: translateX(-50%); background: var(--hue); transition: background var(--time-quick); }
.hours__flags span.is-far { --hue: var(--up); --on: var(--text-2); }
.hours__flags b { position: absolute; inset-block-start: 0; inset-inline-start: 50%; display: grid; place-items: center; inline-size: 34px; block-size: 34px; font-size: var(--type-2); font-weight: var(--weight-lead); line-height: var(--leading-tight); font-variant-numeric: tabular-nums; color: var(--on); background: var(--hue); border-radius: 50%; transform: translateX(-50%); }
.hours__way { position: relative; block-size: 28px; background: var(--up); border-radius: var(--corner-mark); }
.hours__way :deep(svg) { display: block; block-size: 100%; }
.hours__way i { position: absolute; inset-block: 0; inline-size: 1px; background: var(--border-strong); }
.hours__scale { position: relative; display: flex; justify-content: space-between; margin: var(--space-2) 0 0; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-2); }
.hours__scale .is-between { position: absolute; white-space: nowrap; transform: translateX(-50%); }
</style>
