<script setup>
/*
 * The same measure of several things with names of their own length: each name whole, a thick bar on one scale, and its figure. What
 * falls below nothing is hatched, what nobody knows a broken line, and the things that have none of it are named once under them.
 *
 * `bars`: { key, title, value, link }, as the server gives them.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import ViewFigure from '../ViewFigure.vue';
import WhyMissing from '../WhyMissing.vue';
import { isolateFigures } from '../../figureText.js';
import { formatList } from '../../../lib/format.js';
import { lengthOf, longestOf, placeOf } from '../../../lib/enterprise/figures.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    bars: { type: Array, required: true },
    measure: { type: String, default: null },
    hue: { type: String, default: 'violet' },
});
const { t, locale } = useI18n();
const longest = computed(() => longestOf(props.bars.map(({ value }) => value)));
const all = computed(() => props.bars.map((one) => ({ ...one, name: sentenceOf(one.title?.said ?? one.title, locale.value) ?? String(one.title ?? ''), length: lengthOf(one.value, longest.value), isBelow: placeOf(one.value) < 0 })));
/** Two and more with nothing at all are named in one line. */
const nothings = computed(() => { const none = all.value.filter(({ value }) => placeOf(value) === 0); return none.length > 1 ? none : []; });
const unknown = computed(() => { const none = all.value.filter(({ length }) => length === null); return none.length > 1 ? none : []; });
const shown = computed(() => all.value.filter((one) => !nothings.value.includes(one) && !unknown.value.includes(one)));
</script>

<template>
  <div class="long" :class="`hue-${hue}`">
    <p v-if="measure" class="long__measure">{{ measure }}</p>
    <ol class="long__all">
      <li v-for="one in shown" :key="one.key" class="long__one">
        <span class="long__name"><OpenableName :to="one.link"><bdi>{{ one.name }}</bdi></OpenableName></span>
        <span class="long__track" :class="{ 'long__track--none': one.length === null }" aria-hidden="true"><i v-if="one.length !== null" :class="{ 'is-below': one.isBelow }" :style="{ inlineSize: `${Math.max(1.5, one.length)}%` }" /></span>
        <span class="long__value"><ViewFigure :metric="one.value" /></span>
      </li>
    </ol>
    <p v-if="nothings.length > 0" class="long__none">{{ t('enterprise.ground.noneOf', { names: isolateFigures(formatList(nothings.map(({ name }) => name), locale)) }) }}</p>
    <p v-if="unknown.length > 0" class="long__none long__unknown"><i aria-hidden="true" />{{ t('enterprise.ground.notKnownOf', { names: isolateFigures(formatList(unknown.map(({ name }) => name), locale)) }) }}</p>
    <WhyMissing :figures="all.map(({ name, value }) => ({ label: name, metric: value }))" />
  </div>
</template>

<style scoped>
.long { display: grid; gap: var(--space-3); container-type: inline-size; }
.long__measure, .long__none { margin: 0; color: var(--text-3); font-size: var(--type-0); line-height: var(--leading-body); }
.long__unknown { display: flex; align-items: center; gap: var(--space-2); }
.long__unknown i { flex: none; inline-size: 34px; block-size: 14px; border-radius: var(--corner-mark); background: repeating-linear-gradient(135deg, var(--text-3) 0 1.5px, transparent 1.5px 5px); }
.long__all { display: grid; grid-template-columns: minmax(0, 2.2fr) minmax(0, 5fr) auto; gap: var(--space-2) var(--space-3); margin: 0; padding: 0; list-style: none; }
.long__one { display: grid; grid-column: 1 / -1; grid-template-columns: subgrid; align-items: center; }
.long__name { overflow-wrap: anywhere; font-size: var(--type-1); line-height: var(--leading-head); }
.long__track { block-size: 30px; }
.long__track i { display: block; block-size: 100%; border-radius: var(--corner-inner); background: var(--hue); }
.long__track i.is-below { border: 1px solid var(--coral-hue); background: repeating-linear-gradient(135deg, var(--coral-hue) 0 2px, transparent 2px 7px); }
.long__track--none { block-size: 0; border-block-start: 1px dashed var(--edge); }
.long__value { font-size: var(--type-1); font-weight: var(--weight-figure); white-space: nowrap; text-align: var(--side-of-figures); }
@container (max-width: 460px) {
    .long__unknown { display: flex; align-items: center; gap: var(--space-2); }
.long__unknown i { flex: none; inline-size: 34px; block-size: 14px; border-radius: var(--corner-mark); background: repeating-linear-gradient(135deg, var(--text-3) 0 1.5px, transparent 1.5px 5px); }
.long__all { grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-3); }
    .long__one { row-gap: var(--space-1); }
    .long__track { grid-column: 1 / -1; grid-row: 2; block-size: 18px; }
}
</style>
