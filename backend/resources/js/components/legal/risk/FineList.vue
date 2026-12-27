<script setup>
/*
 * What was decided about a fine, the latest first: how much and on which day, the paper that says so, what
 * the risk said until then, and what became of each decision.
 *
 * One amount stands at a time. A lower one that waits for a second person is read and decided from here.
 */
import { computed, ref } from 'vue';
import ApprovalDialog from '../ApprovalDialog.vue';
import FigureValue from '../../FigureValue.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { figure } from '../../figureText.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatDateRange } from '../../../lib/format.js';
import { isAvailable, rangeOf } from '../../../lib/metric.js';
import { formatDecimal } from '../../../lib/money.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Decisions as the server sends them, on one risk or, each with its `risk`, on one case. */
    fines: { type: Array, required: true },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const opens = useOpenable();
const word = (key, params) => t(`legal.risk.fine.${key}`, params);
const day = (on) => formatDate(on, locale.value);
const TONES = { stands: 'positive', waiting: 'warning', refused: 'danger', replaced: 'neutral', taken_back: 'neutral' };

/** An amount inside a sentence: one, or the two it lies between. */
function amount(metric) {
    const written = (value, { decimals, currency }) => figure(formatDecimal(value, { decimals, locale: locale.value }), currency);
    const range = rangeOf(metric);

    if (range) return t('metric.rangeSpan', { low: written(range.low, range), high: written(range.high, range) });

    return isAvailable(metric) ? written(metric.value, metric) : t('metric.unavailable');
}

/** The tax it is owed on, where it is owed there and not on the risk. */
function owedOn({ on_a_tax: isOnATax, tax }) {
    if (!isOnATax) return null;
    if (tax === null) return word('onHiddenTax');

    return word('onTax', {
        tax: inLocale(tax, 'label', locale.value), place: asWritten(inLocale(tax, 'place', locale.value)), period: formatDateRange(tax.period.from, tax.period.to, locale.value),
    });
}

/** Who has to agree to it, or who did or did not. */
function answered({ state, request }) {
    if (request === null) return null;
    if (state === 'waiting') return word(request.you_asked ? 'youAsked' : 'waitsFor', { name: asWritten(request.asked_by) });
    if (request.decided_by === null) return null;

    return word(state === 'refused' ? 'refusedBy' : 'agreedBy', { name: asWritten(request.decided_by), on: day(request.decided_at) });
}

const PAPERS = { document: 'documentIs', letter: 'letterIs', named: 'documentIs', case: 'caseIs', risk: 'riskIs' };

/** The paper it rests on and the other record it is on, each with where it is opened. One out of sight is said to be there. */
const named = (fine) => [fine.paper, fine.risk ? { kind: 'risk', ...fine.risk } : fine.case].filter(Boolean).map((one) => ({
    kind: one.kind, label: word(PAPERS[one.kind]), name: inLocale(one, 'title', locale.value) ?? word('outOfSight'), to: opens(one.to),
}));

const rows = computed(() => props.fines.map((fine) => ({
    key: fine.id,
    fine,
    name: word('decided', { on: day(fine.decided_on) }),
    about: [
        fine.due_on && word('payBy', { on: day(fine.due_on) }),
        fine.reference && word('number', { reference: asWritten(fine.reference) }),
        owedOn(fine),
        fine.was && word('before', { amount: amount(fine.was.figure), basis: word(`beforeBasis.${fine.was.basis}`) }),
        t('legal.taxLedger.pay.by', { name: asWritten(fine.recorded_by), on: day(fine.recorded_at) }),
        answered(fine),
        fine.words_withheld && t('legal.frame.whyWithheld'),
    ],
    quote: fine.reason,
    state: word(`state.${fine.state}`),
    tone: TONES[fine.state],
    named: named(fine),
})));

const opened = ref(null);
</script>

<template>
  <RowList :rows="rows">
    <template #within="{ row }">
      <p v-for="one in row.named" :key="one.kind" class="named">
        {{ one.label }}:
        <router-link v-if="one.to" :to="one.to"><bdi>{{ one.name }}</bdi></router-link>
        <bdi v-else>{{ one.name }}</bdi>
      </p>
    </template>
    <template #aside="{ row }">
      <span v-if="row.fine.amount_withheld" class="held">{{ t('legal.risk.withheld') }}</span>
      <FigureValue v-else class="amount" :metric="row.fine.amount" />
    </template>
    <template #acts="{ row }">
      <UiButton v-if="row.fine.state === 'waiting' && row.fine.request" size="sm" :variant="row.fine.request.may_decide ? 'primary' : 'secondary'" @click="opened = row.fine.request.id">
        {{ t(row.fine.request.may_decide ? 'legal.approval.decide' : 'legal.approval.look') }}
      </UiButton>
    </template>
  </RowList>
  <ApprovalDialog :approval="opened" @close="opened = null" @decided="emit('changed')" />
</template>

<style scoped>
.named { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.named a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.amount { font-size: var(--type-1); font-weight: 500; color: var(--text); }
.held { font-size: var(--type-1); color: var(--text-muted); }
</style>
