<script setup>
/* What somebody recorded as paid of a tax: the day, the reference, the receipt or that there is none, and who wrote it down. */
import { computed } from 'vue';
import MoneyText from '../../MoneyText.vue';
import OpenableName from '../../OpenableName.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    payments: { type: Array, required: true },
    /** Which tax each is of, where they do not stand under it. */
    named: { type: Function, default: null },
    act: { type: Object, required: true },
    may: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const word = (key, params) => t(`legal.taxLedger.pay.${key}`, params);
const day = (on) => formatDate(on, locale.value);
const rows = computed(() => props.payments.map((row) => ({
    key: row.id,
    row,
    name: props.named?.(row),
    about: [
        word('line', { on: day(row.paid_on), reference: asWritten(row.reference) }),
        row.paper === null ? word('noProof') : row.paper.withheld && word('proofWithheld'),
        word('by', { name: asWritten(row.recorded_by), on: day(row.recorded_at) }),
    ],
    quote: row.note,
})));
</script>

<template>
  <RowList :rows="rows">
    <template #within="{ row }">
      <p v-if="row.row.paper && !row.row.paper.withheld" class="proof">
        <OpenableName :to="{ name: 'legal.document', params: { document: row.row.paper.id } }"><bdi>{{ inLocale(row.row.paper, 'title', locale) }}</bdi></OpenableName>
      </p>
    </template>
    <template #aside="{ row }"><MoneyText class="amount" :value="row.row.amount" :currency="row.row.currency" /></template>
    <template v-if="may" #acts="{ row }">
      <UiButton v-if="row.row.paper === null" size="sm" @click="act.addProof(row.row)">{{ word('addProof') }}</UiButton>
      <UiButton size="sm" variant="ghost" @click="act.takeBack(row.row)">{{ word('takeBack') }}</UiButton>
    </template>
  </RowList>
</template>

<style scoped>
.proof { margin: var(--space-1) 0 0; font-size: var(--type-1); font-weight: var(--weight-word); }
.amount { font-size: var(--type-3); font-weight: var(--weight-figure); color: var(--text); }
</style>
