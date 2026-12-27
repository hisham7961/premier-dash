<script setup>
/*
 * The fine of a risk: what an authority decided about it, and what was paid of it. A fine on a tax is owed
 * and paid on the register of that tax, so there are no payments of it here.
 */
import { computed } from 'vue';
import FigureValue from '../../FigureValue.vue';
import FineList from './FineList.vue';
import OpenableLink from '../OpenableLink.vue';
import PageSection from '../../PageSection.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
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
  <PageSection :title="word('title')">
    <template v-if="fine.may.record || fine.may.put_on_its_tax" #actions>
      <UiButton v-if="fine.may.put_on_its_tax" variant="ghost" size="sm" @click="acts.putOnItsTax">{{ word('putOnTax') }}</UiButton>
      <UiButton v-if="fine.may.record" variant="secondary" size="sm" @click="acts.record">{{ word(fine.standing ? 'later' : 'record') }}</UiButton>
    </template>
    <FineList :fines="decisions" @changed="emit('changed')" />
    <p v-if="fine.standing?.on_a_tax" class="note">
      {{ word('paidThere') }}
      <OpenableLink :to="{ name: 'legal.taxLedger' }">{{ t('legal.taxWork.openLedger') }}</OpenableLink>
    </p>
  </PageSection>

  <PageSection v-if="isPaidHere" :title="word('paid')" :subtitle="payments.length === 0 ? word('nothingPaid') : null">
    <template v-if="fine.may.pay" #actions>
      <UiButton variant="secondary" size="sm" @click="acts.pay">{{ word('pay') }}</UiButton>
    </template>
    <RowList v-if="payments.length > 0" :rows="payments">
      <template #aside="{ row }"><FigureValue class="amount" :metric="row.payment.amount" /></template>
      <template v-if="fine.may.loosen" #acts="{ row }">
        <UiButton size="sm" variant="ghost" @click="acts.loosen(row.payment)">{{ word('loosen') }}</UiButton>
      </template>
    </RowList>
    <p v-if="payments.length > 0" class="left">{{ word('left') }}: <FigureValue :metric="fine.left" /></p>
  </PageSection>
</template>

<style scoped>
.note { margin: var(--space-2) 0 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.note a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.amount { font-size: var(--type-1); font-weight: 500; color: var(--text); }
.left { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
</style>
