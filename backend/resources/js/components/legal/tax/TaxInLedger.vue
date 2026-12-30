<script setup>
/*
 * One tax of the ledger, read whole beside the list: what is left of it, and under that everything on record about it. Where its figure
 * comes from, what an authority or a document changed, what was paid, what was asked back, and what being late could cost.
 *
 * What nobody recorded takes no part of its own: the acts that would record it stand in the head.
 */
import { computed } from 'vue';
import DaysAway from '../DaysAway.vue';
import FigureText from '../../ui/FigureText.vue';
import LatenessList from './LatenessList.vue';
import OpenableLink from '../OpenableLink.vue';
import RecordHead from '../../layout/RecordHead.vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import TaxEvents from './TaxEvents.vue';
import TaxPaid from './TaxPaid.vue';
import TaxAskedBack from './TaxAskedBack.vue';
import UiButton from '../../UiButton.vue';
import { isolateFigures } from '../../figureText.js';
import { inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { isAvailable, unavailableText } from '../../../lib/metric.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** A row of the page's list, with its `payments`, `claims`, `events` and `late`. */
    row: { type: Object, required: true },
    /** `useSettlementActs`. */
    act: { type: Object, required: true },
    may: { type: Boolean, default: false },
    /** The books are a company's in Odoo, and have entries a tax can be tied to. */
    hasEntries: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const word = (key) => t(`legal.taxLedger.balances.${key}`);
const paid = computed(() => (props.row.paid.reason === 'nobody_recorded_it'
    ? { key: 'paid', label: word('paid'), value: word(props.row.said_paid ? 'noneShown' : 'nonePaid') }
    : { key: 'paid', label: word('paid'), metric: props.row.paid }));
/** With nothing paid, what is due is what is left, and that is the figure of the head. */
const isAllLeft = computed(() => !isAvailable(props.row.paid) && props.row.due.value === props.row.outstanding.value);
const told = computed(() => [
    isAvailable(props.row.due) && !isAllLeft.value && { key: 'due', label: word('due'), metric: props.row.due },
    paid.value,
    { key: 'on', label: word('dueOn'), value: props.row.due_on ? formatDate(props.row.due_on, locale.value) : word('noDay') },
]);
/** What is due says why it is not known; what is left only says that it rests on it. */
const why = computed(() => {
    const unknown = [props.row.due, props.row.outstanding].find((metric) => !isAvailable(metric));

    return unknown ? unavailableText(unknown, t, locale.value) : null;
});
</script>

<template>
  <RecordHead :level="2" :name="row.name" :under="row.kind ? inLocale(row.kind, 'label', locale) : null" :figure-label="word('outstanding')" :told="told">
    <template #figure><FigureText :metric="row.outstanding" /></template>
    <template v-if="may" #acts><UiButton size="sm" @click="act.pay(row)">{{ t('legal.taxLedger.pay.record') }}</UiButton></template>
  </RecordHead>
  <Sheet class="tax">
    <SheetPart v-if="why || row.remarks.length > 0 || row.filing || may">
      <p v-if="row.due_on && row.owes" class="tax__day"><DaysAway :on="row.due_on" /></p>
      <p v-if="why" class="tax__why">{{ isolateFigures(why) }}</p>
      <p v-if="why" class="tax__says">{{ word('unknownNote') }}</p>
      <p v-for="remark in row.remarks" :key="remark" class="tax__says">{{ isolateFigures(remark) }}</p>
      <p class="tax__acts">
        <OpenableLink v-if="row.filing" class="tax__go" :to="{ name: 'legal.filing', params: { filing: row.filing.id } }">{{ word('openFiling') }}</OpenableLink>
        <template v-if="may">
          <UiButton v-if="row.in_books?.waits" size="sm" @click="act.proveEntry(row)">{{ t('legal.taxLedger.entry.addPaper') }}</UiButton>
          <UiButton v-if="row.in_books" size="sm" variant="ghost" @click="act.forgetEntry(row)">{{ t('legal.taxLedger.entry.forget') }}</UiButton>
          <UiButton v-else-if="hasEntries && isAvailable(row.due)" size="sm" variant="ghost" @click="act.nameEntry(row)">{{ t('legal.taxLedger.entry.name') }}</UiButton>
          <UiButton size="sm" variant="ghost" @click="act.change(row)">{{ t('legal.taxLedger.event.record') }}</UiButton>
        </template>
      </p>
    </SheetPart>
    <SheetPart v-if="row.payments.length > 0" :title="t('legal.taxLedger.pay.title')" :note="t('legal.taxLedger.pay.note')"><TaxPaid :payments="row.payments" :act="act" :may="may" /></SheetPart>
    <SheetPart v-if="row.events.length > 0" :title="t('legal.taxLedger.event.title')" :note="t('legal.taxLedger.event.note')"><TaxEvents :events="row.events" :may="may" @take-back="act.takeBackChange" /></SheetPart>
    <SheetPart v-if="row.claims.length > 0" :title="t('legal.taxLedger.refund.title')" :note="t('legal.taxLedger.refund.note')"><TaxAskedBack :claims="row.claims" :act="act" :may="may" /></SheetPart>
    <SheetPart v-if="row.late" :title="t('legal.taxLedger.late.title')"><LatenessList :answer="row.late" nameless /></SheetPart>
  </Sheet>
</template>

<style scoped>
.tax { margin-block-start: var(--frame-gap); }
.tax :deep(.rows) { padding: 0; background: none; }
.tax :deep(.rows__row) { padding-inline: 0; }
.tax__day, .tax__why, .tax__says { margin: 0 0 var(--space-2); max-width: 62ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.tax__why { font-size: var(--type-2); color: var(--text); }
.tax__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin: var(--space-3) 0 0; }
.tax__acts:empty { display: none; }
.tax__go { padding-inline-end: var(--space-2); font-size: var(--type-1); font-weight: var(--weight-name); color: inherit; }
</style>
