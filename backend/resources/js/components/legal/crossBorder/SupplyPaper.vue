<script setup>
/* The paper a supply was read from, as far as this reader may see it: how much, with whom, on which day, and the way to it in the books. */
import { computed } from 'vue';
import FactList from '../FactList.vue';
import MoneyText from '../../MoneyText.vue';
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import { asFigure } from '../../../lib/crossBorder.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    paper: { type: Object, required: true },
    /** Its page in the books, for whoever may open them. */
    to: { type: String, default: null },
    grips: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
const facts = computed(() => [
    { key: 'party', label: t('legal.crossBorder.supply.party'), value: props.paper.counterparty ?? t('legal.shared.withheld') },
    { key: 'on', label: t('legal.shared.date'), value: formatDate(props.paper.date, locale.value) },
    { key: 'company', label: t('legal.shared.company'), value: props.paper.company.name },
]);
</script>

<template>
  <Tile :title="t(`legal.crossBorder.supply.type.${paper.type}`)" :grips="grips" :wide="12">
    <p v-if="paper.amount" class="amount"><MoneyText :metric="asFigure(paper.amount)" /></p>
    <FactList :facts="facts" />
    <p v-if="to" class="books"><OpenableName :to="to">{{ t('legal.crossBorder.supply.inTheBooks') }}</OpenableName></p>
  </Tile>
</template>

<style scoped>
.amount { margin: 0 0 var(--space-3); font-size: var(--type-5); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.books { margin: auto 0 0; padding-block-start: var(--space-3); font-size: var(--type-1); }
.books a { color: var(--text); font-weight: var(--weight-word); text-underline-offset: 3px; }
</style>
