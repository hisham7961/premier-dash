<script setup>
/*
 * What the approved rules could charge for a return or a tax that is late, a rule at a time.
 *
 * Two rules on one delay are often alternatives, so they are not added up. What an authority has
 * charged is a fact and what a rule could charge is an estimate, and each says which it is.
 */
import { computed } from 'vue';
import ExplainNotes from '../../ExplainNotes.vue';
import FigureValue from '../../FigureValue.vue';
import RowList from '../RowList.vue';
import StatusChip from '../../StatusChip.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { isAvailable, isRange, unavailableText } from '../../../lib/metric.js';
import { termsInWords } from '../../../lib/penaltyTerms.js';
import { sayFiguresAreSupposed } from '../../../composables/useEstimates.js';
import { useI18n } from '../../../i18n/index.js';
import { KIND_TONES } from './balanceRemarks.js';

const props = defineProps({
    /** The whole answer of `/tax-lateness`. */
    answer: { type: Object, required: true },
    /** It stands under the tax it is about, which is not named again. */
    nameless: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();
// Every row says whether it is a charge or what a rule could charge.
sayFiguresAreSupposed();
const day = (on) => formatDate(on, locale.value);
const known = (metric) => isAvailable(metric) || isRange(metric);

/** A rule that would charge for this delay, and what it comes to so far. */
function charged(delay, rule, at) {
    const waiting = rule.waiting_for.map((gap) => inLocale(gap, 'label', locale.value) ?? inLocale(gap, 'text', locale.value) ?? gap.input);
    const days = tn('legal.shared.days', delay.days_late, { n: formatNumber(delay.days_late, { locale: locale.value }) });

    return {
        key: `${delay.for} ${rule.rule_version_id} ${at}`,
        name: inLocale(rule, 'title', locale.value),
        figure: rule.figure,
        about: [
            t('legal.taxLedger.late.since', { what: inLocale(delay, 'label', locale.value), days, since: day(delay.since), until: day(delay.until) }),
            termsInWords(rule.terms, { t, tn, locale: locale.value }),
            rule.reached_the_cap !== 'no' && t('legal.taxLedger.late.reachedCap'),
            waiting.length > 0 && { text: t('legal.taxLedger.late.cannotSay', { what: formatList(waiting, locale.value) }), tone: 'danger' },
            !known(rule.figure) && unavailableText(rule.figure, t, locale.value),
        ],
        state: inLocale(props.answer.data, 'label', locale.value),
        tone: 'warning',
    };
}

const none = (delay) => ({
    key: `${delay.for} none`,
    name: inLocale(delay, 'label', locale.value),
    about: [tn('legal.shared.days', delay.days_late, { n: formatNumber(delay.days_late, { locale: locale.value }) }), unavailableText(delay.why_none, t, locale.value)],
});

const imposed = (charge) => ({
    key: `imposed ${charge.risk_id}`,
    name: inLocale(charge, 'label', locale.value),
    to: { name: 'legal.risk', params: { risk: charge.risk_id } },
    figure: charge.figure,
    about: [!known(charge.figure) && unavailableText(charge.figure, t, locale.value)],
    state: t('legal.taxLedger.late.imposed'),
    tone: 'danger',
});

const taxes = computed(() => props.answer.data.late.map((row) => ({
    key: `${row.place.id} ${row.tax} ${row.period.from}`,
    name: [inLocale(row, 'label', locale.value), inLocale(row.place, 'name', locale.value)].join(locale.value === 'ar' ? '، ' : ', '),
    // Of the tax that is late, and not of what a rule could charge for it.
    kind: row.kind,
    rows: [
        ...row.charged_by_an_authority.map(imposed),
        ...row.delays.flatMap((delay) => (delay.charges.length > 0 ? delay.charges.map((rule, at) => charged(delay, rule, at)) : [none(delay)])),
    ],
})));
const notes = computed(() => [
    inLocale(props.answer.meta, 'note', locale.value),
    ...props.answer.data.late.flatMap((row) => row.delays.flatMap((delay) => delay.rests_on.map((one) => one[locale.value === 'ar' ? 'ar' : 'en']))),
    ...props.answer.data.unplaced.map((rule) => `${inLocale(rule, 'title', locale.value)}: ${inLocale(rule, 'why', locale.value)}`),
]);
</script>

<template>
  <div class="late">
    <section v-for="tax in taxes" :key="tax.key" class="late__tax">
      <h3 v-if="!nameless" class="late__name">{{ tax.name }} <StatusChip v-if="tax.kind" :tone="KIND_TONES[tax.kind.key]" :label="inLocale(tax.kind, 'label', locale)" /></h3>
      <RowList :rows="tax.rows">
        <template #aside="{ row }"><FigureValue v-if="row.figure && known(row.figure)" class="late__figure" :metric="row.figure" /></template>
      </RowList>
    </section>
    <ExplainNotes :notes="notes" />
  </div>
</template>

<style scoped>
.late { display: grid; gap: var(--space-4); }
.late__name { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--text); }
.late__figure { font-size: var(--type-1); font-weight: 500; color: var(--text); }
</style>
