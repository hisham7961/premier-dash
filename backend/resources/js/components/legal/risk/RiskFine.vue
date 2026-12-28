<script setup>
/*
 * The fine of a risk: what an authority decided about it, and what was paid of it. A fine on a tax is owed
 * and paid on the register of that tax, so there are no payments of it here.
 */
import { computed } from 'vue';
import FigureValue from '../../FigureValue.vue';
import FineList from './FineList.vue';
import OpenableLink from '../OpenableLink.vue';
import SheetPart from '../../layout/SheetPart.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { isolateFigures } from '../../figureText.js';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `fine` of a risk, with at least one decision on it. */
    fine: { type: Object, required: true },
    /** Of `useFineActs`, each bound to this risk: `record`, `putOnItsTax`, `pay`, `loosen`. */
    acts: { type: Object, required: true },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const word = (key, params) => t(`legal.risk.fine.${key}`, params);
const decisions = computed(() => [props.fine.waiting, props.fine.standing, ...props.fine.earlier].filter(Boolean));
const isPaidHere = computed(() => props.fine.standing !== null && !props.fine.standing.on_a_tax && !props.fine.withheld);

/** What is still to be paid, and the day it has to be paid by. */
const payBy = computed(() => (props.fine.standing?.due_on ? isolateFigures(word('by', { on: formatDate(props.fine.standing.due_on, locale.value) })) : null));

const payments = computed(() => props.fine.payments.map((payment) => ({
    key: payment.id,
    payment,
    name: word(payment.is_still_to_pay ? 'agreedFor' : 'paidOnDay', { on: formatDate(payment.on, locale.value) }),
    about: [
        payment.reference && word('number', { reference: asWritten(payment.reference) }),
        payment.recorded_by && word('recordedBy', { name: asWritten(payment.recorded_by) }),
    ],
})));
</script>

<template>
  <SheetPart :title="word('title')">
    <template v-if="fine.may.record || fine.may.put_on_its_tax" #acts>
      <UiButton v-if="fine.may.put_on_its_tax" variant="ghost" size="sm" @click="acts.putOnItsTax">{{ word('putOnTax') }}</UiButton>
      <UiButton v-if="fine.may.record" variant="secondary" size="sm" @click="acts.record">{{ word(fine.standing ? 'later' : 'record') }}</UiButton>
    </template>
    <FineList :fines="decisions" @changed="emit('changed')" />
    <p v-if="fine.standing?.on_a_tax" class="note">
      {{ word('paidThere') }}
      <OpenableLink :to="{ name: 'legal.taxLedger' }">{{ t('legal.taxWork.openLedger') }}</OpenableLink>
    </p>
    <p v-if="fine.left && !isPaidHere" class="left"><span>{{ word('left') }}</span> <FigureValue :metric="fine.left" /> <span v-if="payBy">{{ payBy }}</span></p>
  </SheetPart>

  <SheetPart v-if="isPaidHere" :title="word('paid')" :note="payments.length === 0 ? word('nothingPaid') : null">
    <template v-if="fine.may.pay" #acts><UiButton variant="secondary" size="sm" @click="acts.pay">{{ word('pay') }}</UiButton></template>
    <RowList v-if="payments.length > 0" :rows="payments">
      <template #aside="{ row }"><FigureValue class="amount" :metric="row.payment.amount" /></template>
      <template v-if="fine.may.loosen" #acts="{ row }">
        <UiButton size="sm" variant="ghost" @click="acts.loosen(row.payment)">{{ word('loosen') }}</UiButton>
      </template>
    </RowList>
    <p v-if="fine.left" class="left"><span>{{ word('left') }}</span> <FigureValue :metric="fine.left" /> <span v-if="payBy">{{ payBy }}</span></p>
  </SheetPart>
</template>

<style scoped>
.note { margin: var(--space-2) 0 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.note a { color: var(--text); }
.amount { font-size: var(--type-2); }
.left { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); margin: var(--space-3) 0 0; font-size: var(--type-3); }
.left span { font-size: var(--type-1); color: var(--text-3); }
</style>
