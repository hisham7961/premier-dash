<script setup>
/* What a yes moves: how many keys, which money, which figures and cases. */
import { computed } from 'vue';
import ViewFigure from '../ViewFigure.vue';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ touches: { type: Object, required: true } });
const { tn, t, locale } = useI18n();
const rests = computed(() => props.touches.rests.map((one) => sentenceOf(one, locale.value)));
</script>

<template>
  <ul class="moves">
    <li v-for="one in touches.money" :key="`${one.dataset.key}${one.amount.currency}`"><span>{{ sentenceOf(one.dataset, locale) }}</span>{{ ' ' }}<strong><ViewFigure :metric="one.amount" /></strong>{{ ' ' }}<span>{{ isolateFigures(tn('enterprise.links.moves.rows', one.rows)) }}</span></li>
    <li>{{ isolateFigures(tn('enterprise.links.moves.keys', touches.keys)) }}</li>
    <li v-for="one in rests" :key="one">{{ isolateFigures(one) }}</li>
    <li v-if="touches.money.length === 0 && rests.length === 0">{{ t('enterprise.links.moves.nothing') }}</li>
  </ul>
</template>

<style scoped>
.moves { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.moves li:has(strong) { display: grid; margin-block-end: var(--space-3); }
.moves strong { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
</style>
