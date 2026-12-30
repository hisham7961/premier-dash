<script setup>
/*
 * The same measure for several things, the largest first. The bar stands for the first measure alone: a second one is
 * written beside it, for two measures on one length would be two scales in one picture.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import ViewFigure from '../ViewFigure.vue';
import WhyMissing from '../WhyMissing.vue';
import { isolateFigures } from '../../figureText.js';
import { formatBucket } from '../../../lib/format.js';
import { lengthOf, longestOf, placeOf } from '../../../lib/enterprise/figures.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ block: { type: Object, required: true } });
const { t, locale } = useI18n();
const said = (one) => sentenceOf(one, locale.value);

/** A month that came as its number is written as one is. */
const monthOf = (title) => (typeof title === 'string' && /^\d{4}-(0[1-9]|1[0-2])$/.test(title) ? formatBucket(`${title}-01`, 'month', locale.value, { long: true }) : null);

const longest = computed(() => longestOf(props.block.bars.map(({ value }) => value)));
const bars = computed(() => props.block.bars.map((bar) => ({
    ...bar, name: monthOf(bar.title) ?? said(bar.title), length: lengthOf(bar.value, longest.value), isBelow: placeOf(bar.value) < 0,
})));
/** Why one is missing is said of both measures, the second one with its name. */
const figures = computed(() => bars.value.flatMap(({ name, value, beside }) => [
    { label: name, metric: value }, ...(props.block.second && beside ? [{ label: [name, said(props.block.second)].join(t('enterprise.ground.apart')), metric: beside }] : []),
]));
</script>

<template>
  <div class="bars">
    <p class="bars__head" aria-hidden="true"><span>{{ said(block.measure) }}</span><span v-if="block.second" class="bars__second">{{ said(block.second) }}</span></p>
    <ol class="bars__all" :class="{ 'bars__all--two': block.second }">
      <li v-for="bar in bars" :key="bar.key" class="bar">
        <span class="bar__name"><OpenableName :to="bar.link"><bdi>{{ bar.name }}</bdi></OpenableName></span>
        <span class="bar__value figure-column"><span class="sr-only">{{ said(block.measure) }}</span>{{ ' ' }}<ViewFigure :metric="bar.value" /></span>
        <span v-if="block.second" class="bar__beside figure-column"><template v-if="bar.beside"><span class="sr-only">{{ said(block.second) }}</span>{{ ' ' }}<ViewFigure :metric="bar.beside" /></template></span>
        <span class="bar__track" :class="{ 'bar__track--none': bar.length === null }" aria-hidden="true"><span v-if="bar.length" class="bar__fill" :class="{ 'bar__fill--below': bar.isBelow }" :style="{ inlineSize: `${bar.length}%` }" /></span>
      </li>
    </ol>
    <p v-if="block.rest" class="bars__rest">{{ isolateFigures(said(block.rest)) }}</p>
    <WhyMissing :figures="figures" />
  </div>
</template>

<style scoped>
.bars { container-type: inline-size; display: grid; gap: var(--space-3); }
.bars__all { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-3) var(--space-4); margin: 0; padding: 0; list-style: none; }
.bars__head { display: flex; justify-content: flex-end; gap: var(--space-4); margin: 0; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-3); }
.bars__second { min-width: 5.5rem; text-align: end; }
.bars__all--two { grid-template-columns: minmax(0, 1fr) auto minmax(5.5rem, auto); }
.bar { display: grid; grid-column: 1 / -1; grid-template-columns: subgrid; align-items: baseline; gap: var(--space-1) var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); }
.bar__name { min-width: 0; font-weight: var(--weight-name); color: var(--text); overflow-wrap: anywhere; }
.bar__value { font-weight: var(--weight-name); color: var(--text); text-align: var(--side-of-figures); }
.bar__beside { color: var(--text-3); text-align: var(--side-of-figures); }
.bar__track { grid-column: 1 / -1; height: 6px; overflow: hidden; background: var(--up); border-radius: var(--corner-mark); }
/* Nothing is known of it: a broken line, and not a bar of no length. */
.bar__track--none { height: 0; margin-block: var(--space-1); background: none; border-block-start: 1px dashed var(--edge); border-radius: 0; }
.bar__fill { display: block; height: 100%; background: var(--teal-hue); border-start-end-radius: var(--corner-mark); border-end-end-radius: var(--corner-mark); }
.bar__fill--below { background: repeating-linear-gradient(135deg, var(--coral-hue) 0 3px, transparent 3px 6px); }
.bars__rest { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
@container (max-width: 14rem) {
    .bar { grid-template-columns: minmax(0, 1fr); }
    .bar__value { text-align: start; }
}
@container (max-width: 26rem) {
    .bar:has(.bar__beside) { grid-template-columns: minmax(0, 1fr) auto; }
    .bar:has(.bar__beside) .bar__name { grid-column: 1 / -1; }
    .bar:has(.bar__beside) .bar__value { text-align: start; }
}
</style>
