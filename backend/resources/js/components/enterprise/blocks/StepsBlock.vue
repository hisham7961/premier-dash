<script setup>
/* From one amount to another, each step with its sign. Where one is not known the picture has a gap and the end is told as not known. */
import { computed } from 'vue';
import AxisUnit from '../AxisUnit.vue';
import OpenableName from '../../OpenableName.vue';
import ViewFigure from '../ViewFigure.vue';
import WaterfallChart from '../../WaterfallChart.vue';
import WhyMissing from '../WhyMissing.vue';
import { isolate } from '../../figureText.js';
import { decimalSign, formatPercent } from '../../../lib/money.js';
import { placeOf, placesOf, withoutSign } from '../../../lib/enterprise/figures.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ block: { type: Object, required: true } });
const { t, locale } = useI18n();

const lines = computed(() => [
    { key: ' from', ...props.block.from, isTotal: true }, ...props.block.steps, { key: ' to', ...props.block.to, isTotal: true },
].map((line) => ({
    ...line, name: sentenceOf(line.title, locale.value), share: line.share ? isolate(formatPercent(line.share, { locale: locale.value, decimals: 1 })) : null,
})));
/** A bridge with a hole in it stands on nothing after the hole. */
const isDrawn = computed(() => lines.value.every(({ value }) => placeOf(value) !== null));
const drawn = computed(() => lines.value.map(({ key, name, value, isTotal }) => (isTotal
    ? { id: key, label: name, value: value.value, sign: 0 }
    : { id: key, label: name, value: withoutSign(value.value), sign: decimalSign(value.value) < 0 ? -1 : 1 })));
</script>

<template>
  <div class="bridge">
    <AxisUnit v-if="isDrawn" :of="block.from.value" />
    <WaterfallChart v-if="isDrawn" :steps="drawn" :currency="block.from.value.currency ?? null" :decimals="placesOf(block.from.value)" :label="t('enterprise.ground.pictureOf', { title: sentenceOf(block.title, locale) })" />
    <ol class="bridge__all">
      <li v-for="line in lines" :key="line.key" class="line" :class="{ 'line--total': line.isTotal }">
        <span class="line__name"><OpenableName :to="line.link ?? null">{{ line.name }}</OpenableName></span>
        <span class="line__value figure-column"><ViewFigure :metric="line.value" :signed="!line.isTotal" /></span>
        <span class="line__share num">{{ line.share }}</span>
      </li>
    </ol>
    <WhyMissing :figures="lines.map(({ name, value }) => ({ label: name, metric: value }))" />
  </div>
</template>

<style scoped>
.bridge { container-type: inline-size; display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); padding: var(--space-4) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.bridge__all { display: grid; grid-template-columns: minmax(0, 1fr) auto minmax(3.75rem, auto); column-gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.line { display: grid; grid-column: 1 / -1; grid-template-columns: subgrid; align-items: baseline; gap: var(--space-1) var(--space-3); padding-block: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); border-block-end: 1px solid var(--border); }
.line:last-child { border: 0; }
.line__name { min-width: 0; color: var(--text); overflow-wrap: anywhere; }
.line__value { color: var(--text); text-align: var(--side-of-figures); }
.line__share { color: var(--text-muted); text-align: var(--side-of-figures); }
.line--total { font-weight: 500; }
/* A name has the width before its amount does: the two stand one below the other where the letters leave no room for both. */
@container (max-width: 26rem) {
    .line { grid-template-columns: minmax(0, 1fr) auto; }
    .line__name { grid-column: 1 / -1; }
    .line__value { text-align: start; }
}
</style>
