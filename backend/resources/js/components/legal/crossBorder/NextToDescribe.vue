<script setup>
/*
 * The first document nobody has said anything of: what it is, with whom and over how much, why its address settles nothing, and the form that fills it.
 * On lime for whoever may write it. Once it is said the next one stands here.
 */
import OpenableName from '../../OpenableName.vue';
import MoneyText from '../../MoneyText.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { asFigure, routeText } from '../../../lib/crossBorder.js';
import { calledBy, inOneLine } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { onSignal } from '../../../lib/signal.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** A row of the list: `{ document, countries }`. */
    supply: { type: Object, required: true },
    to: { type: [String, Object], required: true },
    mayWrite: { type: Boolean, default: false },
    grips: { type: Object, default: () => ({}) },
});
defineEmits(['describe']);
const { t, locale } = useI18n();
</script>

<template>
  <Tile v-bind="onSignal(mayWrite)" :title="t('legal.crossBorder.supply.next')" :grips="grips" :wide="12">
    <div class="next">
      <p class="next__what"><bdi v-if="supply.document.counterparty">{{ supply.document.counterparty }}</bdi><bdi v-else>{{ supply.document.name }}</bdi></p>
      <p v-if="supply.document.amount" class="next__much"><MoneyText :metric="asFigure(supply.document.amount)" /></p>
      <p><OpenableName :to="to" class="next__name"><bdi>{{ supply.document.counterparty ? supply.document.name : t(`legal.crossBorder.supply.type.${supply.document.type}`) }}</bdi></OpenableName> {{ inOneLine([formatDate(supply.document.date, locale), routeText(supply.countries, { t, locale })], locale) }}</p>
      <div class="next__foot">
        <p>{{ t('legal.crossBorder.supply.listNote') }}</p>
        <UiButton v-if="mayWrite" variant="primary" :aria-label="calledBy(t('legal.crossBorder.supply.describe'), supply.document.name)" @click="$emit('describe')">{{ t('legal.crossBorder.supply.describe') }}</UiButton>
      </div>
    </div>
  </Tile>
</template>

<style scoped>
.next { display: flex; flex: 1; flex-direction: column; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); }
.next p { margin: 0; }
.next .next__what { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.next .next__much { font-size: var(--type-3); font-weight: var(--weight-name); }
.next__name { font-weight: var(--weight-name); color: inherit; text-underline-offset: 3px; }
.next__foot > p { flex: 1 1 12rem; }
.next__foot { display: flex; flex-wrap: wrap; align-items: end; justify-content: space-between; gap: var(--space-2) var(--space-4); margin-block-start: auto; padding-block-start: var(--space-3); }
</style>
