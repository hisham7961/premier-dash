<script setup>
/*
 * How something is done, as a road that is walked from its first step to its last. Where a source tells of cases the road is as full as they
 * followed it, and beside each step that was left out runs, in coral and as broad as its share of the cases, the way that goes around it. In force
 * and told of by nobody it is hatched; a draft, and what held on another day, is an outline. A step that may be left out has an open number.
 */
import { computed } from 'vue';
import Stretch from '../../marks/Stretch.vue';
import { directionOf } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Of `wayOf`. */
    steps: { type: Array, required: true },
    /** `flow`: cases are told of it. `open`: it holds and nobody tells of it. `empty`: it does not hold. */
    look: { type: String, required: true },
    /** Beside a form. */
    small: Boolean,
});
const { t, locale } = useI18n();
const isFlow = computed(() => props.look === 'flow');
const goesAround = computed(() => isFlow.value && props.steps.some(({ around }) => around > 0));
const size = computed(() => (props.small || props.steps.length > 8 ? 'low' : props.steps.length > 4 ? 'mid' : 'large'));
const lookOf = ({ isMeasured }) => (isFlow.value ? (isMeasured ? 'full' : 'open') : props.look);

/** In a lane of 96 the road lies from 48 to 88. What goes around leaves it at the top of the step and comes back at its foot. */
const [FROM, BROAD, OUT] = [48, 40, 6];
const broadOf = (around) => (around > 0 ? Math.max(4, around * BROAD) : 0);
const aroundOf = (around) => { const b = broadOf(around); return `M${FROM},0C${FROM},30 ${OUT},12 ${OUT},42L${OUT},58C${OUT},88 ${FROM},70 ${FROM},100L${FROM + b},100C${FROM + b},70 ${OUT + b},88 ${OUT + b},58L${OUT + b},42C${OUT + b},12 ${FROM + b},30 ${FROM + b},0Z`; };
const roadOf = (around) => (goesAround.value ? { insetInlineStart: `${((FROM + broadOf(around)) / 96) * 100}%`, inlineSize: `${((BROAD - broadOf(around)) / 96) * 100}%` } : null);
const discOf = (around) => (goesAround.value ? { insetInlineStart: `${((FROM + broadOf(around) + (BROAD - broadOf(around)) / 2) / 96) * 100}%` } : null);
</script>

<template>
  <ol class="road" :class="[`is-${size}`, { 'is-joined': isFlow, 'has-around': goesAround }]">
    <li v-for="step in steps" :key="step.at">
      <div class="road__lane" aria-hidden="true">
        <svg v-if="step.around > 0 && isFlow" class="road__around hue-coral" viewBox="0 0 96 100" preserveAspectRatio="none"><path :d="aroundOf(step.around)" /></svg>
        <Stretch v-if="step.around < 1" class="road__way" :look="lookOf(step)" hue="teal" :round="isFlow ? 0 : 8" :style="roadOf(step.around)" />
        <b class="hue-teal" :class="{ 'is-open': !step.isMust || look === 'empty' }" :style="discOf(step.around)">{{ formatNumber(step.at + 1, { locale }) }}</b>
      </div>
      <div class="road__says">
        <p class="road__text"><bdi :dir="directionOf(step.text, locale)">{{ step.text }}</bdi></p>
        <p v-if="!step.isMust">{{ t('enterprise.keep.maySkip') }}</p>
        <p v-for="one in step.told" :key="one.how" class="road__told" :class="one.how === 'skipped' ? 'hue-coral' : 'hue-amber'">{{ `${sentenceOf(one.title, locale)}: ${formatNumber(one.count, { locale })}` }}</p>
        <p v-if="isFlow && !step.isMeasured">{{ t('enterprise.keep.nobodyTells') }}</p>
      </div>
    </li>
  </ol>
</template>

<style scoped>
.road { --lane: 44px; --disc: 32px; display: grid; flex: 1; grid-auto-rows: 1fr; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.road.is-joined { gap: 0; }
.road.has-around { --lane: 96px; }
.road li { display: grid; grid-template-columns: var(--lane) minmax(0, 1fr); gap: var(--space-4); align-items: stretch; }
.road__lane { position: relative; min-block-size: 84px; }
.road__lane svg { position: absolute; inset-block: 0; block-size: calc(100% + 1px); }
.is-joined li:first-child .road__way { border-start-start-radius: var(--corner-mark); border-start-end-radius: var(--corner-mark); }
.is-joined li:last-child .road__way { border-end-start-radius: var(--corner-mark); border-end-end-radius: var(--corner-mark); }
.road__around { inset-inline: 0; inline-size: 100%; }
.road__around path { fill: var(--hue); }
[dir='rtl'] .road__around { transform: scaleX(-1); }
.road b { position: absolute; inset-block-start: 50%; inset-inline-start: 50%; display: grid; place-items: center; inline-size: var(--disc); block-size: var(--disc); margin-block-start: calc(var(--disc) / -2); margin-inline-start: calc(var(--disc) / -2); font-size: var(--type-2); font-weight: var(--weight-lead); line-height: var(--leading-tight); font-variant-numeric: tabular-nums; color: var(--on); background: var(--hue); border-radius: 50%; box-shadow: 0 0 0 3px var(--fill-b); }
.road b.is-open { color: var(--text); background: var(--fill-b); box-shadow: inset 0 0 0 2px var(--hue); }
.road__says { align-self: center; padding-block: var(--space-2); }
.road p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.road .road__text { max-inline-size: 60ch; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); }
.road .road__told { font-weight: var(--weight-name); color: var(--hue-ink); }
.is-mid .road__lane { min-block-size: 68px; }
.road.is-mid .road__text { font-size: var(--type-3); }
.road.is-low { --lane: 32px; --disc: 24px; }
.road.is-low.has-around { --lane: 72px; }
.is-low .road__lane { min-block-size: 48px; }
.road.is-low .road__text { font-size: var(--type-2); }
.is-low b { font-size: var(--type-1); }
@media (max-width: 640px) {
    .road { --lane: 36px; --disc: 28px; }
    .road.has-around { --lane: 72px; }
    .road li { gap: var(--space-3); }
    .road.is-large .road__text { font-size: var(--type-3); }
}
</style>
