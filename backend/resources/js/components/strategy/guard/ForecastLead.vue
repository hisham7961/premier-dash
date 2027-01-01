<script setup>
/*
 * What one figure is expected to be next, large, with the ground it may move on, and over it what was said for the periods of that length before: a hatched
 * reach for what was expected, a full dot where it came in. A period that is over and whose dot stands outside its reach shows how far the forecast was off.
 */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import FigureValue from '../../FigureValue.vue';
import Range from '../../charts/Range.vue';
import Tile from '../../layout/Tile.vue';
import { decimalsOf, formatDecimal } from '../../../lib/money.js';
import { formatDate } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { percentOf, spanOf } from '../../../lib/strategy/guard.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ key, name, said, good }`: one figure and every forecast of it. */
    figure: { type: Object, required: true },
    grips: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.guard.forecasts.${key}`, values);
const LAST = 5;
const lengthOf = ({ days }) => Math.round((Date.parse(days[1]) - Date.parse(days[0])) / 2_629_800_000);
const newest = computed(() => [...props.figure.said].sort((a, b) => b.made_on.localeCompare(a.made_on) || lengthOf(a) - lengthOf(b)));
/** The nearest that is still ahead, as it was said last; where all are over, the last of them. */
const next = computed(() => newest.value.find(({ state }) => state === 'waiting') ?? newest.value[0]);
const alike = computed(() => props.figure.said.filter((one) => lengthOf(one) === lengthOf(next.value)).sort((a, b) => a.days[0].localeCompare(b.days[0]) || a.made_on.localeCompare(b.made_on)).slice(-LAST));
/** What came in is a dot in the drawing and a figure under it, so that nobody has to press for it. */
const cameIn = (metric) => (metric?.value ? word('cameIn', { what: [formatDecimal(metric.value, { decimals: decimalsOf(metric.value), locale: locale.value }), metric.currency].filter(Boolean).join(' ') }) : null);
const rows = computed(() => alike.value.map((one) => ({
    key: one.id, name: spanOf(one.days, locale.value), low: one.low?.value ?? null, middle: one.expected?.value ?? null, high: one.high?.value ?? null, actual: one.actual?.value ?? null,
    note: one.was_within === null ? null : inOneLine([word(one.was_within ? 'inside' : 'outside'), cameIn(one.actual), one.off_percent === null ? null : word('offByOf', { percent: percentOf(one.off_percent, locale.value) })].filter(Boolean), locale.value),
})));
</script>

<template>
  <Tile rank="lead" :title="figure.name" :period="spanOf(next.days, locale)" :wide="12" :grips="grips">
    <div class="next">
      <div class="next__head">
        <div><small>{{ word('expected') }}</small><p class="next__figure"><FigureText :metric="next.expected" :kind="next.kind" tone="neutral" /></p></div>
        <p class="next__reach"><small>{{ word('range') }}</small><span v-if="next.low && next.high"><FigureValue :metric="next.low" :kind="next.kind" /> – <FigureValue :metric="next.high" :kind="next.kind" /></span><span v-else>{{ word('noRange') }}</span></p>
        <p class="next__reach"><small>{{ word('madeOn') }}</small><span>{{ isolateFigures(formatDate(next.made_on, locale)) }}</span></p>
      </div>
      <Range :rows="rows" :currency="next.expected?.currency" :decimals="decimalsOf(next.expected?.value)" :height="rows.length * 72" :label="word('drawn', { name: figure.name })" />
      <p v-if="next.state !== 'waiting'">{{ word('aheadNone') }} {{ sentenceOf(next.state_said, locale) }}</p>
      <p class="next__how">{{ word('drawnHow') }}</p>
    </div>
  </Tile>
</template>

<style scoped>
.next { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); }
.next p { margin: 0; }
.next small { display: block; font-size: var(--type-1); font-weight: var(--weight-text); line-height: var(--leading-body); color: var(--text-3); }
.next__head { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-3) var(--space-6); }
.next .next__figure { font-size: var(--type-6); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.next .next__reach { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); }
.next .next__how { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
@media (max-width: 640px) { .next .next__figure { font-size: var(--type-5); } }
</style>
