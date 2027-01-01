<script setup>
/*
 * How the work of one employee came out, drawn: the measure that speaks for it large, and a row for each other one that was counted. So many of so many are
 * as many places, filled or open, up to `MOST` of them; more, or a share, are a line with its goal as a mark. Where less is better what happened is coral.
 */
import { computed } from 'vue';
import StateMark from '../shared/StateMark.vue';
import { countsOf, markOf, measured, theMeasure } from '../../../lib/workforce/quality.js';
import { formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ measures: { type: Array, required: true } });

const MOST = 12;
const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.measures.${key}`, values);
const n = (value) => formatNumber(value, { locale: locale.value });
/** What stands under the name: the counts of a share, the goal, how far it was reached, and of how many it is a sample. */
const under = (one) => [
    one.share !== null ? countsOf(one, t, locale.value) : null,
    one.target === null ? null : word(one.more_is_better ? 'goalUp' : 'goalDown', { goal: `${Number(one.target)}%` }),
    one.state.code === 'sampled' ? word('sample', { n: n(one.sample), all: n(one.of_all) }) : null,
].filter(Boolean).map((line) => isolateFigures(line));
const row = (one) => ({
    key: one.key, name: inLocale(one, 'name', locale.value), said: isolateFigures(measured(one, t, locale.value)), under: under(one), isShort: one.reaches === false, isReached: one.reaches === true,
    isBad: one.more_is_better === false, state: ['verified', 'sampled'].includes(one.state.code) || one.why?.code === 'too_few_to_say' ? null : markOf('measure', one.state),
    dots: one.share === null && one.denominator <= MOST ? Array.from({ length: one.denominator }, (_, at) => at < one.numerator) : null,
    width: `${one.share ?? (one.numerator / one.denominator) * 100}%`, goal: one.share !== null && one.target !== null ? `${Number(one.target)}%` : null,
});
const first = computed(() => { const one = theMeasure(props.measures); return one ? row(one) : null; });
/** What there should be much of stands before what there should be little of. */
const rest = computed(() => props.measures.filter((one) => measured(one, t, locale.value) !== null && one.key !== first.value?.key).map(row).sort((one, other) => one.isBad - other.isBad));
const all = computed(() => [...(first.value ? [{ ...first.value, isFirst: true }] : []), ...rest.value]);
</script>

<template>
  <ul class="drawn">
    <li v-for="one in all" :key="one.key" :class="{ 'is-first': one.isFirst, 'is-bad': one.isBad }">
      <p class="drawn__name">{{ one.name }}</p>{{ ' ' }}
      <p class="drawn__said"><strong class="figures" :class="{ big: one.isFirst }">{{ one.said }}</strong></p>
      <div v-if="one.dots" class="drawn__dots" aria-hidden="true"><i v-for="(isDone, at) in one.dots" :key="at" :class="{ 'is-done': isDone }" /></div>
      <div v-else class="drawn__bar" aria-hidden="true"><i :style="{ inlineSize: one.width }" /><b v-if="one.goal" :style="{ insetInlineStart: one.goal }" /></div>
      <p v-if="one.under.length > 0 || one.isShort || one.isReached || one.state" class="drawn__under">
        <span v-for="line in one.under" :key="line">{{ line }}</span>
        <StateMark v-if="one.isShort" :told="{ tone: 'warning', icon: 'alert', en: word('short'), ar: word('short') }" /><span v-else-if="one.isReached">{{ word('reached') }}</span>
        <StateMark v-if="one.state" :told="one.state" />
      </p>
    </li>
  </ul>
</template>

<style scoped>
.drawn { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 240px), 1fr)); gap: var(--space-5) var(--space-6); grid-template-rows: minmax(auto, 1fr); flex: 1 1 auto; margin: 0; padding: 0; list-style: none; }
.drawn li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-content: start; align-items: baseline; gap: var(--space-2) var(--space-3); }
.drawn p { margin: 0; }
.drawn__name { font-size: var(--type-2); line-height: var(--leading-head); color: var(--text-2); overflow-wrap: anywhere; }
.drawn__said strong { font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-figure); }
.drawn__dots, .drawn__bar { grid-column: 1 / -1; align-self: stretch; min-block-size: 14px; }
.drawn__dots { display: flex; gap: var(--space-1); }
.drawn__dots i { flex: 1 1 0; border-radius: var(--corner-small); box-shadow: inset 0 0 0 1.5px var(--edge); }
.drawn__bar { position: relative; border-radius: var(--corner-small); background: var(--rest); }
.drawn__bar i { display: block; block-size: 100%; border-radius: inherit; }
.drawn__dots .is-done, .drawn__bar i { background: var(--teal-fill); box-shadow: none; }
.is-bad :is(.drawn__dots .is-done, .drawn__bar i) { background: var(--coral-fill); }
.drawn__bar b { position: absolute; inset-block: calc(-1 * var(--space-1)); inline-size: 2px; background: var(--text); }
.drawn__under { grid-column: 1 / -1; display: flex; flex-wrap: wrap; align-items: center; gap: 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.drawn .is-first { grid-column: 1 / -1; grid-template-rows: auto auto minmax(28px, 1fr); align-content: stretch; }
.is-first .drawn__name { grid-column: 1 / -1; font-size: var(--type-3); color: var(--text); }
.is-first .drawn__said { grid-column: 1 / -1; }
.is-first .drawn__said strong { font-size: var(--type-6); font-weight: var(--weight-lead); }
/* Where few were counted the first one takes the room there is. */
.is-first :is(.drawn__dots, .drawn__bar) { min-block-size: 28px; max-block-size: 168px; }
@media (max-width: 640px) { .is-first .drawn__said strong { font-size: var(--type-5); } .is-first .drawn__said { order: -1; } }
</style>
