<script setup>
/*
 * What proves one credit of the register: its paper, and the documents of the books it was made from,
 * to whoever may read those.
 */
import { computed } from 'vue';
import FoldedPart from '../FoldedPart.vue';
import MoneyText from '../../MoneyText.vue';
import OpenableName from '../../OpenableName.vue';
import RowList from '../RowList.vue';
import { amountIn } from '../../../lib/taxCredits.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ credit: { type: Object, required: true } });

const { t, tn, locale } = useI18n();
const paper = computed(() => (props.credit.paper && !props.credit.paper.withheld ? props.credit.paper : null));
const rows = computed(() => (props.credit.withheld_from ?? []).map((one) => ({
    key: one.name,
    name: asWritten(one.name),
    about: [formatDate(one.on, locale.value), t('legal.taxEntry.credits.ofIncome', { amount: amountIn(one.income, props.credit.currency, locale.value) })],
    tax: one.tax,
})));
</script>

<template>
  <p v-if="paper" class="paper">
    <OpenableName :to="{ name: 'legal.document', params: { document: paper.id } }"><bdi>{{ inLocale(paper, 'title', locale) }}</bdi></OpenableName>
  </p>
  <FoldedPart v-if="rows.length > 0" :label="tn('legal.taxEntry.credits.documents', rows.length, { n: formatNumber(rows.length, { locale }) })">
    <RowList bare :rows="rows"><template #aside="{ row }"><MoneyText :value="row.tax" :currency="credit.currency" /></template></RowList>
  </FoldedPart>
</template>

<style scoped>
.paper { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.paper a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
</style>
