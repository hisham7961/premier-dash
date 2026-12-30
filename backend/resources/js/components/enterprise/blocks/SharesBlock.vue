<script setup>
/*
 * Parts that really add up to the whole beside them, in one bar and as a list. What is not known is a part of its own
 * and is drawn as one. The list is what is read; the bar repeats it.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import ViewFigure from '../ViewFigure.vue';
import WhyMissing from '../WhyMissing.vue';
import { REST, hueOf } from '../../charts/looks.js';
import { isolate } from '../../figureText.js';
import { formatPercent } from '../../../lib/money.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ block: { type: Object, required: true } });
const { t, locale } = useI18n();

const NOT_KNOWN = ['unknown', 'not_known', 'rest', 'other'];
/** More hues than these nobody tells apart. */
const HUES = 8;

/** Its colour goes with the part by its place in the answer. Those past the end of the colours, and what is not known, are grey. */
const parts = computed(() => props.block.parts.map((part, at) => ({
    ...part,
    name: sentenceOf(part.title, locale.value),
    width: part.share === null ? null : Math.max(0, Number(part.share)),
    share: part.share === null ? null : isolate(formatPercent(part.share, { locale: locale.value, decimals: 1 })),
    colour: NOT_KNOWN.includes(part.key) || at >= HUES ? REST : hueOf(at),
})));
</script>

<template>
  <div class="shares">
    <p class="shares__whole"><span>{{ t('enterprise.ground.whole') }}</span>{{ ' ' }}<strong><ViewFigure :metric="block.whole" /></strong></p>
    <div v-if="parts.some(({ width }) => width > 0)" class="shares__bar" aria-hidden="true">
      <span v-for="part in parts.filter(({ width }) => width > 0)" :key="part.key" :class="{ 'shares__part--none': NOT_KNOWN.includes(part.key) }" class="shares__part" :style="{ flexGrow: part.width, '--colour': part.colour }" />
    </div>
    <ul class="shares__all">
      <li v-for="part in parts" :key="part.key" class="share">
        <span class="share__key" :class="{ 'shares__part--none': NOT_KNOWN.includes(part.key) }" :style="{ '--colour': part.colour }" aria-hidden="true" />
        <span class="share__name"><OpenableName :to="part.link"><bdi>{{ part.name }}</bdi></OpenableName></span>
        <span class="share__value figure-column"><ViewFigure :metric="part.value" /></span>
        <span class="share__share num">{{ part.share ?? '' }}</span>
      </li>
    </ul>
    <WhyMissing :figures="[{ label: t('enterprise.ground.whole'), metric: block.whole }, ...parts.map(({ name, value }) => ({ label: name, metric: value }))]" />
  </div>
</template>

<style scoped>
.shares { container-type: inline-size; display: grid; gap: var(--space-3); }
/* What the parts add up to is what the block is about: its figure leads, and the bar divides it. */
.shares__whole { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-2); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.shares__whole strong { font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-figure); color: var(--text); }
.shares__bar { display: flex; gap: var(--space-1); height: 18px; overflow: hidden; border-radius: var(--corner-mark); }
.shares__part { flex: 0 1 0; min-width: 3px; background: var(--colour); }
.shares__part--none { background: repeating-linear-gradient(135deg, var(--colour) 0 3px, transparent 3px 6px); }
.shares__all { display: grid; grid-template-columns: 12px minmax(0, 1fr) auto minmax(3.5rem, auto); gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.share { display: grid; grid-column: 1 / -1; grid-template-columns: subgrid; align-items: baseline; gap: var(--space-1) var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
.share__key { align-self: center; width: 12px; height: 12px; border-radius: var(--corner-mark); background: var(--colour); }
.share__key.shares__part--none { background: repeating-linear-gradient(135deg, var(--colour) 0 3px, transparent 3px 6px); }
.share__name { min-width: 0; color: var(--text); overflow-wrap: anywhere; }
.share__value { font-weight: var(--weight-name); color: var(--text); text-align: var(--side-of-figures); }
.share__share { color: var(--text-3); text-align: var(--side-of-figures); }
@container (max-width: 26rem) {
    .share { grid-template-columns: 12px minmax(0, 1fr) auto; }
    .share__name { grid-column: 2 / -1; }
    .share__value { grid-column: 2; text-align: start; }
}
</style>
