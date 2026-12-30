<script setup>
/*
 * What the month may come to, by real use alone and with what it rests on: what is spent already, how far it goes on as before, hatched between
 * its two bounds, and the line of what the whole office may spend. Too little use is said, and no figure stands for it: a disc stands for each
 * call it takes, whole for those there are.
 */
import { computed } from 'vue';
import DotCount from '../../layout/DotCount.vue';
import FigureText from '../../ui/FigureText.vue';
import Stretch from '../../marks/Stretch.vue';
import { digitsFor, inDollars, written } from '../../../lib/workforce/cost.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    outlook: { type: Object, required: true },
    /** What the whole office may spend in the month, where it has such a limit. */
    limit: { type: String, default: null },
    /** Its name stands over it already. */
    named: Boolean,
});
const { t, tn, locale } = useI18n();
const say = (key, words) => t(`workforce.cost.outlook.${key}`, words);
const count = (value) => formatNumber(value, { locale: locale.value });
const digits = computed(() => digitsFor(props.outlook.amount, props.outlook.low, props.outlook.high));
const money = (amount) => written(amount, 'USD', locale.value, digits.value);
const isKnown = computed(() => props.outlook.state === 'estimated');

const over = ({ days, calls }) => ({ days: tn('workforce.cost.outlook.nDays', days), calls: tn('workforce.cost.outlook.nCalls', calls) });

const lines = computed(() => {
    const { basis, low, high, needs } = props.outlook;

    return (isKnown.value ? [
        low !== null && high !== null ? say('range', { low: money(low), high: money(high) }) : null,
    ] : [
        needs && say('needs', over(needs)),
        basis && say('had', over(basis)),
    ]).filter(Boolean);
});
/** What it rests on and takes for granted, behind the sentence that says how much was seen. */
const rests = computed(() => (isKnown.value ? say('basis', { ...over(props.outlook.basis), from: formatDate(props.outlook.basis.from, locale.value), to: formatDate(props.outlook.basis.to, locale.value) }) : null));
/** Where each amount stands on one measure, of a hundred. */
const drawn = computed(() => {
    if (!isKnown.value) return null;
    const { so_far: soFar, amount, low, high } = props.outlook;
    const whole = Math.max(...[soFar, amount, high, props.limit].map(Number)) * 1.02;
    const at = (value) => (Number(value) / whole) * 100;

    return { soFar: at(soFar), ahead: Math.max(0, at(amount) - at(soFar)), rest: high === null ? 0 : at(high) - Math.max(at(amount), at(soFar)), low: low === null ? null : at(low), limit: props.limit === null ? null : at(props.limit) };
});
</script>

<template>
  <section class="ahead" :aria-label="named ? null : say('title')">
    <h2 v-if="!named" class="ahead__title">{{ say('title') }}</h2>
    <template v-if="isKnown">
      <p class="ahead__figure"><span>{{ say('about') }}</span><FigureText :metric="{ ...inDollars(outlook.amount, digits), state: 'estimated' }" /></p>
      <div class="ahead__course" :class="{ 'ahead__course--bound': drawn.limit !== null }">
        <span class="ahead__track" aria-hidden="true"><Stretch look="full" hue="coral" :round="7" :style="{ inlineSize: `${drawn.soFar}%` }" /><Stretch v-if="drawn.ahead > 0" look="open" hue="coral" :round="7" :style="{ inlineSize: `${drawn.ahead}%` }" /><Stretch v-if="drawn.rest > 0" look="empty" :round="7" :style="{ inlineSize: `${drawn.rest}%` }" /></span>
        <span v-if="drawn.limit !== null" class="ahead__limit" :class="{ 'is-early': drawn.limit < 50 }" :style="{ insetInlineStart: `${drawn.limit}%` }"><b>{{ isolateFigures(say('allowed', { amount: written(limit, 'USD', locale, 2) })) }}</b></span>
      </div>
      <dl class="ahead__facts"><div><dt>{{ say('soFar') }}</dt><dd>{{ isolateFigures(money(outlook.so_far)) }}</dd></div><div><dt>{{ say('days') }}</dt><dd>{{ count(outlook.days_left) }}</dd></div></dl>
      <ul class="said"><li v-for="line in lines" :key="line">{{ isolateFigures(line) }}</li></ul>
      <details class="ahead__rests"><summary>{{ isolateFigures(rests) }}</summary><ul class="said"><li v-for="key in outlook.assumes ?? []" :key="key">{{ say(`assumes.${key}`) }}</li></ul></details>
    </template>
    <div v-else class="ahead__none">
      <p>{{ inLocale(outlook.said, 'text', locale) }}</p>
      <div>
        <DotCount v-if="outlook.basis && outlook.needs?.calls > outlook.basis.calls" :count="outlook.basis.calls" :of="outlook.needs.calls" :lines="1" />
        <ul class="said"><li v-for="line in lines" :key="line">{{ isolateFigures(line) }}</li></ul>
      </div>
    </div>
  </section>
</template>

<style scoped>
.ahead { display: grid; gap: var(--space-3); min-inline-size: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.ahead p { margin: 0; }
.ahead__title { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.ahead__figure { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-4); color: var(--text-2); }
.ahead__figure > :last-child { font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-figure); color: var(--text); }
.ahead__course { position: relative; }
.ahead__course--bound { padding-block-start: var(--space-5); }
.ahead__track { display: flex; gap: var(--space-1); block-size: 28px; background: var(--up); border-radius: var(--corner-small); overflow: hidden; }
.ahead__track > * { flex: none; block-size: 100%; }
.ahead__limit { position: absolute; inset-block: 0; inline-size: 2px; background: var(--text); }
.ahead__limit b { position: absolute; inset-block-start: 0; inset-inline-end: 0; padding: 0 var(--space-2); font-size: var(--type-0); font-weight: var(--weight-name); white-space: nowrap; color: var(--page); background: var(--text); border-radius: var(--corner-small); border-end-end-radius: 0; }
.ahead__limit.is-early b { inset-inline: 0 auto; border-end-end-radius: var(--corner-small); border-end-start-radius: 0; }
.ahead__facts { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-6); margin: 0; }
.ahead__facts dt { color: var(--text-3); }
.ahead__facts dd { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.ahead__none { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-6); }
.ahead__none > * { display: grid; flex: 1 1 240px; align-content: start; gap: var(--space-2); }
.ahead__rests { color: var(--text-3); }
.said { display: grid; gap: var(--space-1); max-width: 46rem; margin: 0; padding: 0; list-style: none; color: var(--text-3); }
</style>
