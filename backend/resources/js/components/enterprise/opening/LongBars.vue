<script setup>
/*
 * The same measure of several things with names of their own length: each name whole, a thick bar on one scale, and its figure. What
 * falls below nothing is hatched, what nobody knows a broken line, and the things that have none of it are named once under them.
 *
 * A figure known between two others is solid to the lower and hatched to the higher. With `of` every bar lies on the way of the
 * whole it is counted in; a bar with a goal of its own lies on the way to that, with a mark where it began and hatched as far as it
 * is expected to come. What a figure was before is the thin bar under it.
 *
 * With `isPast` a bar may go beyond its goal: the mark then stands where the goal was, and what lies behind it takes the colour of `beyond`.
 *
 * `bars`: { key, title, value, link, says?, before?, was?, hue?, of?, from?, soon?, isSaid? }, the first four as the server gives them.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import ViewFigure from '../ViewFigure.vue';
import WhyMissing from '../WhyMissing.vue';
import { isolateFigures } from '../../figureText.js';
import ChangeBadge from '../../ChangeBadge.vue';
import { formatList } from '../../../lib/format.js';
import { isRange, rangeOf } from '../../../lib/metric.js';
import { lengthOf, longestOf, placeOf, written } from '../../../lib/enterprise/figures.js';
import { shortName } from '../../../lib/enterprise/named.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    bars: { type: Array, required: true },
    measure: { type: String, default: null },
    hue: { type: String, default: 'violet' },
    /** The figure all of them are counted in. */
    of: { type: Object, default: null },
    /** What an estimate rests on is said by the piece around it. */
    bare: Boolean,
});
const { t, tn, locale } = useI18n();
const say = (metric) => written(metric, { t, tn, locale: locale.value });
/** The two ends of a figure that is known between them. */
const endsOf = (metric) => { const { low, high } = rangeOf(metric); return [low, high].map((value) => ({ state: 'ok', value })); };
const longest = computed(() => (props.of ? placeOf(props.of) : longestOf(props.bars.flatMap(({ value, was = null }) => (isRange(value) ? endsOf(value) : [value, was])))));
const all = computed(() => props.bars.map((one) => {
    const goal = one.of ? placeOf(one.of) : null;
    const isPast = one.isPast === true && goal > 0 && placeOf(one.value) > goal;
    const own = isPast ? placeOf(one.value) : goal ?? longest.value;
    const [low, high] = isRange(one.value) ? endsOf(one.value) : [one.value, one.soon ?? null];
    const long = (metric) => { const length = lengthOf(metric, own); return length === null ? null : Math.min(100, length); };

    return { ...one, name: sentenceOf(one.title?.said ?? one.title, locale.value) ?? String(one.title ?? ''), length: long(low), open: long(high), reach: isPast ? (goal / own) * 100 : null, begins: placeOf(one.from ?? null) > 0 ? long(one.from) : null, was: one.was ? long(one.was) : null, isBelow: placeOf(one.value) < 0 };
}));
/** Two and more with nothing at all are named in one line. */
const nothings = computed(() => { const none = all.value.filter(({ value }) => placeOf(value) === 0); return none.length > 1 ? none : []; });
const unknown = computed(() => { const none = all.value.filter(({ length }) => length === null); return none.length > 1 ? none : []; });
const shown = computed(() => all.value.filter((one) => !nothings.value.includes(one) && !unknown.value.includes(one)));
</script>

<template>
  <div class="long" :class="[`hue-${hue}`, { 'long--many': shown.length > 5 }]">
    <p v-if="measure" class="long__measure">{{ measure }}</p>
    <ol class="long__all">
      <li v-for="one in shown" :key="one.key" class="long__one" :class="{ 'long__one--between': isRange(one.value) }">
        <span class="long__name"><OpenableName :to="one.link"><bdi>{{ one.name }}</bdi></OpenableName><small v-if="one.says">{{ isolateFigures(sentenceOf(one.says, locale)) }}</small></span>
        <span class="long__track" :class="[one.hue ? `hue-${one.hue}` : null, { 'long__track--none': one.length === null, 'long__track--of': (of || one.of) && one.length !== null, 'long__track--was': one.was != null }]" aria-hidden="true">
          <i v-if="one.open !== null && one.open > (one.length ?? 0)" class="is-open" :style="{ inlineSize: `${one.open}%` }" />
          <i v-if="one.length > 0" :class="{ 'is-below': one.isBelow }" :style="{ inlineSize: `${Math.max(1.5, one.length)}%` }" />
          <i v-if="one.reach !== null" class="is-past" :class="`hue-${one.beyond ?? 'coral'}`" :style="{ insetInlineStart: `${one.reach}%` }" />
          <i v-if="one.begins !== null" class="is-from" :style="{ insetInlineStart: `${one.begins}%` }" />
          <i v-if="one.was != null" class="is-was" :style="{ inlineSize: `${Math.max(1.5, one.was)}%` }" />
        </span>
        <span class="long__value"><span :class="{ 'sr-only': one.isSaid }"><ViewFigure :metric="one.value" /></span><small v-if="one.of">{{ t('enterprise.ground.ofGoal', { goal: say(one.of) }) }}</small><small v-if="one.moved || one.before"><ChangeBadge v-if="one.moved" :percent="one.change" :said="one.moved" :favourable="one.welcome" :unjudged="one.welcome === null" />{{ ' ' }}<span v-if="one.before" class="figures">{{ one.before }}</span></small></span>
      </li>
    </ol>
    <p v-if="nothings.length > 0" class="long__none">{{ t('enterprise.ground.noneOf', { names: isolateFigures(formatList(nothings.map(({ name }) => name), locale)) }) }}</p>
    <p v-if="unknown.length > 0" class="long__none long__unknown"><i aria-hidden="true" />{{ t('enterprise.ground.notKnownOf', { names: isolateFigures(formatList(unknown.map(({ name }) => name), locale)) }) }}</p>
    <WhyMissing v-if="!bare" :figures="all.map(({ name, value }) => ({ label: shortName(name), metric: value }))" />
  </div>
</template>

<style scoped>
.long { display: grid; gap: var(--space-3); container-type: inline-size; }
/* A few bars part the height that a tall piece leaves them, and grow with it up to a measure. */
@media (min-width: 900px) {
    .long { display: flex; flex-direction: column; }
    .long__all { flex: 1 1 auto; grid-auto-rows: minmax(min-content, 88px); align-content: center; }
    .long .long__track { block-size: 100%; min-block-size: 30px; max-block-size: 52px; }
    /* Six and more are a ranking that is read down in one look, and no longer a tower beside which every other piece stands empty. */
    .long--many .long__all { grid-auto-rows: minmax(min-content, 60px); }
    .long.long--many .long__track { max-block-size: 38px; }
    .long .long__track--none { block-size: 0; min-block-size: 0; }
}
.long__measure, .long__none { margin: 0; color: var(--text-3); font-size: var(--type-0); line-height: var(--leading-body); }
.long__unknown { display: flex; align-items: center; gap: var(--space-2); }
.long__unknown i { flex: none; inline-size: 34px; block-size: 14px; border-radius: var(--corner-mark); background: repeating-linear-gradient(135deg, var(--text-3) 0 1.5px, transparent 1.5px 5px); }
.long__all { display: grid; grid-template-columns: minmax(0, 2.2fr) minmax(0, 5fr) auto; gap: var(--space-2) var(--space-3); margin: 0; padding: 0; list-style: none; }
.long__one { display: grid; grid-column: 1 / -1; grid-template-columns: subgrid; align-items: center; }
.long__name { overflow-wrap: anywhere; font-size: var(--type-1); line-height: var(--leading-head); }
.long__name small, .long__value small { display: block; margin-block-start: var(--space-1); color: var(--text-3); font-size: var(--type-0); font-weight: var(--weight-word); line-height: var(--leading-body); }
.long__track { position: relative; block-size: 30px; }
.long__track--of { border-radius: var(--corner-inner); background: var(--rest); }
.long__track i.is-open { position: absolute; inset-block: 0; inset-inline-start: 0; background: repeating-linear-gradient(135deg, var(--hue) 0 2px, transparent 2px 7px); }
.long__track i:not(.is-open, .is-from, .is-was, .is-past) { position: relative; }
.long__track i.is-from { position: absolute; inset-block: calc(-1 * var(--space-1)); inline-size: 2px; block-size: auto; border-radius: 0; background: var(--text); }
.long__track i.is-past { position: absolute; inset-block: 0; inset-inline-end: 0; block-size: auto; border-start-start-radius: 0; border-end-start-radius: 0; border-inline-start: 3px solid var(--text); background: var(--hue); }
.long__track--was { display: grid; grid-template-rows: 1fr auto; gap: var(--space-1); }
.long__track i.is-was { block-size: 6px; border-radius: var(--corner-mark); background: var(--text-3); }
.long__track i { display: block; block-size: 100%; border-radius: var(--corner-inner); background: var(--hue); }
.long__track i.is-below { border: 1px solid var(--coral-hue); background: repeating-linear-gradient(135deg, var(--coral-hue) 0 2px, transparent 2px 7px); }
.long__track--none { block-size: 0; border-block-start: 1px dashed var(--edge); }
.long__value { font-size: var(--type-1); font-weight: var(--weight-figure); white-space: nowrap; text-align: var(--side-of-figures); }
@container (max-width: 460px) {
    .long__all { grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-3); }
    .long__one { row-gap: var(--space-1); }
    .long__track { grid-column: 1 / -1; grid-row: 2; block-size: 18px; }
    /* Two amounts have no room beside a name: they stand under the bar they are the ends of. */
    .long__one--between .long__name { grid-column: 1 / -1; }
    .long__one--between .long__value { grid-column: 1 / -1; grid-row: 3; text-align: start; }
}
</style>
