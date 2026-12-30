<script setup>
/*
 * The days of one experiment, from the first to the last: what is gone is solid, what is still to come is hatched, and so is what was planned
 * and never ran because it was ended before. Of one that has no last day the line is left open. Time runs from left to right.
 */
import { computed } from 'vue';
import Stretch from '../../marks/Stretch.vue';
import { formatDate } from '../../../lib/format.js';
import { today } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true }, hue: { type: String, default: 'sky' }, /** On a block of colour, in its ink. */ inked: Boolean });
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.marketing.${key}`, values);
const at = (day) => Date.parse(`${day}T00:00:00Z`);
const said = computed(() => {
    const { starts_on: first, ends_on: last, planned_until: planned, state } = props.one;
    if (!first) return null;
    const isOver = ['ended', 'read'].includes(state);
    const end = isOver && planned && planned > last ? planned : last;
    const till = isOver ? last : state === 'running' ? today() : first;
    const whole = end ? Math.max(1, at(end) - at(first)) : null;
    // The day it is to end may have passed while it still runs: then the whole of it is gone. One day long is still a day.
    const gone = whole === null ? (state === 'drafted' ? 0 : 62) : state === 'drafted' ? 0 : first === end ? 100 : Math.min(100, Math.max(0, ((at(till) - at(first)) / whole) * 100));

    return { gone, isNow: state === 'running', ends: [[word('firstDay'), first], ...(isOver && end !== last ? [[word('lastDay'), last], [word('plannedUntil'), end]] : [[word('lastDay'), end]])].map(([name, day]) => ({ name, day: day ? formatDate(day, locale.value) : word('noDays') })) };
});
</script>

<template>
  <div class="days" :class="{ 'days--inked': inked }">
    <p v-if="!said" class="days__none">{{ word('noDays') }}</p>
    <template v-else>
      <div class="days__line" dir="ltr" aria-hidden="true">
        <Stretch v-if="said.gone > 0" :hue="hue" :round="12" class="days__part" :style="{ inlineSize: `${said.gone}%` }" />
        <Stretch v-if="said.gone < 100" :look="inked ? 'inked' : 'open'" :hue="hue" :round="12" class="days__part days__rest" :style="{ insetInlineStart: `${said.gone}%`, inlineSize: `${100 - said.gone}%` }" />
        <span v-if="said.isNow && said.gone < 100" class="days__now" :style="{ insetInlineStart: `${said.gone}%` }"><b>{{ word('todayIs') }}</b></span>
      </div>
      <dl dir="ltr"><div v-for="end in said.ends" :key="end.name"><dt>{{ end.name }}</dt><dd><bdi>{{ end.day }}</bdi></dd></div></dl>
    </template>
  </div>
</template>

<style scoped>
.days { display: grid; gap: var(--space-3); margin-block-start: auto; padding-block-start: var(--space-6); }
.days__line { position: relative; block-size: 44px; }
.days__part { position: absolute; inset-block: 0; block-size: 100%; }
.days__now { position: absolute; inset-block: calc(var(--space-2) * -1); inline-size: 4px; margin-inline-start: -1px; border-radius: var(--corner-pill); background: var(--text); }
.days__now b { position: absolute; inset-block-end: 100%; inset-inline-start: 50%; font-size: var(--type-0); font-weight: var(--weight-name); white-space: nowrap; translate: -50% 0; }
.days--inked .days__line :deep(.stretch--full rect) { fill: currentColor; }
.days dl { display: flex; justify-content: space-between; gap: var(--space-4); margin: 0; font-size: var(--type-1); }
.days dl > div:last-child { text-align: right; }
.days dt { color: var(--text-2); }
.days--inked dt { color: inherit; }
.days dd { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.days__none { margin: 0; font-size: var(--type-1); color: var(--text-2); }
</style>
