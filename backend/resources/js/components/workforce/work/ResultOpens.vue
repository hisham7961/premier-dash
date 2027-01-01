<script setup>
/*
 * What a result says first: who made it, the figure that leads with what it was before, the lines no figure tells, and one drawing of its rows.
 * It fills the piece that leads, on the page of the result and on that of the project it ends.
 */
import { computed } from 'vue';
import Bars from '../../charts/Bars.vue';
import Pair from '../../marks/Pair.vue';
import Posts from '../../marks/Posts.vue';
import ResultValue from './ResultValue.vue';
import SinceWhen from '../shared/SinceWhen.vue';
import WhoLine from '../shared/WhoLine.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { comma, inLocale, inOneLine, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    result: { type: Object, required: true },
    /** The first known figure with what it `was`, or null. */
    leading: { type: Object, default: null },
    lines: { type: Array, required: true },
    /** `drawnOf`, or null where no table can stand on one scale. */
    drawn: { type: Object, default: null },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.work.result.${key}`, values);
const say = (line) => isolateFigures(inLocale(line, 'text', locale.value));
const n = (value) => formatNumber(value, { locale: locale.value });

const isSmall = useNarrow('row');
const isFigureFirst = computed(() => isSmall.value && props.leading !== null);
const MOST = 6;
const name = (called) => (called !== null && typeof called === 'object' ? saidIn(called, locale.value) ?? called.title : String(called ?? ''));
const day = (value) => formatDate(value, locale.value);
const items = computed(() => (props.drawn?.rows ?? []).slice(0, props.drawn?.isTime ? undefined : MOST).map(({ key, called, at }) => ({ key, name: props.drawn.isTime ? day(called) : name(called), short: props.drawn.isTime ? day(called).replace(/[\s,]*\d{4}$/u, '') : undefined, value: at?.value ?? null, isUnsure: at?.estimated === true })));
const drawing = computed(() => (props.drawn === null ? null : inOneLine([saidIn(props.drawn.table.title, locale.value), saidIn(props.drawn.column.label, locale.value)], locale.value)));
const part = computed(() => (props.drawn && !props.drawn.isTime && props.drawn.rows.length > MOST ? word('largest', { n: n(MOST), of: n(props.drawn.rows.length) }) : null));
</script>

<template>
  <div class="opens">
    <!-- On a phone the figure stands over who made it, so that it is in sight without a move. -->
    <div v-if="!isFigureFirst" class="opens__who"><WhoLine :who="result.who" :size="44" /><SinceWhen :on="result.at" /></div>
    <div v-if="leading" class="opens__figure">
      <p class="opens__label">{{ isolateFigures(saidIn(leading.label, locale)) }}</p>
      <p class="opens__value big"><ResultValue :value="leading" /></p>
      <p v-if="leading.as_of" class="opens__label">{{ isolateFigures(`${word('asOf')} ${formatDate(leading.as_of, locale)}`) }}</p>
      <div v-if="leading.was" class="opens__was"><Pair :now="leading.value" :before="leading.was.value" :hue="leading.hue" :open="leading.estimated" /><p>{{ word('before') }} <ResultValue :value="leading.was" /><template v-if="leading.was.as_of">{{ comma(locale) }}</template><span v-if="leading.was.as_of">{{ isolateFigures(day(leading.was.as_of)) }}</span></p></div>
    </div>
    <div v-if="isFigureFirst" class="opens__who"><WhoLine :who="result.who" :size="44" /><SinceWhen :on="result.at" /></div>
    <div v-if="lines.length > 0" class="opens__lines"><p v-for="(line, at) in lines" :key="at" :class="{ 'opens__first': at === 0 && !leading }">{{ say(line) }}</p></div>
    <div v-if="drawn" class="opens__drawing">
      <p class="opens__label"><strong>{{ isolateFigures(drawing) }}</strong>{{ ' ' }}<span v-if="part">{{ isolateFigures(part) }}</span><span v-if="drawn.isUnsure">{{ word('estimated') }}</span></p>
      <Posts v-if="drawn.isTime" :items="items" :hue="drawn.hue" :label="drawing" :currency="drawn.currency" :kind="drawn.unit" :now="-1" :height="196" :feet="false" ends />
      <Bars v-else bare :items="items" :hue="drawn.hue" :label="drawing" :currency="drawn.currency" :kind="drawn.unit" />
    </div>
  </div>
</template>

<style scoped>
.opens { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); flex: 1 1 auto; align-content: space-between; }
.opens p { margin: 0; overflow-wrap: anywhere; }
.opens__who { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.opens__label { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.opens__label strong { font-weight: var(--weight-name); color: var(--text); }
.opens__value { font-size: var(--type-6); font-weight: var(--weight-lead); }
.opens__value :deep(.value__how) { font-size: var(--type-1); font-weight: var(--weight-text); }
.opens__was { display: grid; gap: var(--space-2); max-inline-size: 420px; margin-block-start: var(--space-3); font-size: var(--type-1); color: var(--text-2); }
.opens__was :deep(.value__how) { display: inline; }
.opens__lines { display: grid; gap: var(--space-2); max-width: 64ch; font-size: var(--type-2); line-height: var(--leading-read); }
.opens__first { font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-name); }
.opens__drawing { display: grid; gap: var(--space-3); min-width: 0; }
@media (max-width: 640px) { .opens__value { font-size: var(--type-5); } .opens__figure > .opens__label:first-child { margin-block-start: calc(-1 * var(--space-2)); } .opens__first { font-size: var(--type-4); } }
</style>
