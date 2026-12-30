<script setup>
/* From one amount to another, each step with its sign. Where one is not known the picture has a gap and the end is told as not known. */
import { computed, ref } from 'vue';
import AxisUnit from '../AxisUnit.vue';
import OpenableName from '../../OpenableName.vue';
import ViewFigure from '../ViewFigure.vue';
import WaterfallChart from '../../WaterfallChart.vue';
import WhyMissing from '../WhyMissing.vue';
import { isolate } from '../../figureText.js';
import { useWidth } from '../../charts/width.js';
import { decimalSign, formatPercent } from '../../../lib/money.js';
import { placeOf, placesOf, withoutSign } from '../../../lib/enterprise/figures.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ block: { type: Object, required: true } });
const { t, locale } = useI18n();

const lines = computed(() => [
    { key: ' from', ...props.block.from, isTotal: true }, ...props.block.steps, { key: ' to', ...props.block.to, isTotal: true },
].map((line) => ({
    ...line, name: sentenceOf(line.title, locale.value), share: line.share ? isolate(formatPercent(line.share, { locale: locale.value, decimals: 1, signed: true })) : null,
})));
/** A bridge with a hole in it stands on nothing after the hole. */
const isDrawn = computed(() => lines.value.every(({ value }) => placeOf(value) !== null));

const host = ref(null);
const width = useWidth(host, 900);
/** Where the picture stands row by row it has every name and exact amount itself, and the rows under it would say them again. */
const isRows = computed(() => isDrawn.value && width.value < Math.max(520, lines.value.length * 64));
/** The share of a step stands with its name there. */
const named = ({ name, share }) => (isRows.value && share ? `${name} ${share}` : name);
const drawn = computed(() => lines.value.map(({ key, name, share, value, isTotal }) => (isTotal
    ? { id: key, label: name, value: value.value, sign: 0 }
    : { id: key, label: named({ name, share }), value: withoutSign(value.value), sign: decimalSign(value.value) < 0 ? -1 : 1 })));
</script>

<template>
  <div ref="host" class="bridge">
    <AxisUnit v-if="isDrawn" :of="block.from.value" />
    <!-- The rows under it are its table. -->
    <WaterfallChart v-if="isDrawn" bare :steps="drawn" :currency="block.from.value.currency ?? null" :decimals="placesOf(block.from.value)" :label="t('enterprise.ground.pictureOf', { title: sentenceOf(block.title, locale) })" />
    <ol v-if="!isRows || lines.some(({ link }) => link)" class="bridge__all">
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
.bridge { container-type: inline-size; display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.bridge__all { display: grid; grid-template-columns: minmax(0, 1fr) auto minmax(3.75rem, auto); column-gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.line { display: grid; grid-column: 1 / -1; grid-template-columns: subgrid; align-items: baseline; gap: var(--space-1) var(--space-3); padding-block: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
.line__name { min-width: 0; color: var(--text); overflow-wrap: anywhere; }
.line__value { color: var(--text); text-align: var(--side-of-figures); }
.line__share { color: var(--text-3); text-align: var(--side-of-figures); }
.line--total { font-weight: var(--weight-name); }
/* A name has the width before its amount does: the two stand one below the other where the letters leave no room for both. */
@container (max-width: 26rem) {
    .line { grid-template-columns: minmax(0, 1fr) auto; }
    .line__name { grid-column: 1 / -1; }
    .line__value { text-align: start; }
}
</style>
