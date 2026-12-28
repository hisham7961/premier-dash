<script setup>
/*
 * What a declared dividend comes to for each owner, and what somebody wrote down as paid.
 *
 * The parts are worked out from the owners on record. Where those do not say whose the money is,
 * nobody is given a part and the page says what to put right.
 */
import { computed } from 'vue';
import FigureStrip from '../../FigureStrip.vue';
import FigureTable from '../scenario/FigureTable.vue';
import OpenableLink from '../OpenableLink.vue';
import PageSection from '../../PageSection.vue';
import RecordRows from '../entity/RecordRows.vue';
import UiButton from '../../UiButton.vue';
import { dividendTable, paymentRow } from '../../../lib/dividendWords.js';
import { formatDate } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { textOf } from '../../../lib/entityWords.js';
import { useDividendActs } from '../../../composables/useDividendActs.js';
import { useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ act: { type: Object, required: true } });

const { t, locale } = useI18n();
const { may, words } = useEntityRecord();
const { writePayment, takeBackPayment } = useDividendActs();

const dividend = computed(() => props.act.dividend);
const isDivided = computed(() => dividend.value.because === null);
const table = computed(() => dividendTable(dividend.value, words.value));
const figures = computed(() => [
    { key: 'declared', label: t('legal.dividend.declared'), metric: dividend.value.total },
    { key: 'paid', label: t('legal.dividend.paid'), metric: dividend.value.totals.paid },
    { key: 'left', label: t('legal.dividend.left'), metric: dividend.value.totals.left },
]);
/** Each rule once, whoever it was asked of. */
const rules = computed(() => [...new Map(dividend.value.owners.filter(({ rule }) => rule).map(({ rule }) => [rule.rule_version_id, rule])).values()]);
const says = computed(() => [
    isDivided.value && dividend.value.record_day_is === 'record_day' ? t('legal.dividend.onRecordDay', { on: formatDate(dividend.value.record_day, locale.value) }) : null,
    textOf(dividend.value.because, locale.value),
    ...dividend.value.notes.map((note) => textOf(note, locale.value)),
].filter(Boolean));

const payments = computed(() => [
    ...dividend.value.owners.flatMap(({ payments: made }) => made.map((one) => paymentRow(one, words.value))),
    ...dividend.value.others.map((one) => paymentRow(one, words.value, false)),
].sort((one, other) => other.payment.paid_on.localeCompare(one.payment.paid_on) || other.payment.id - one.payment.id));
const takenBack = computed(() => dividend.value.taken_back.map((one) => ({ ...paymentRow(one, words.value), isOver: true, state: t('legal.dividend.payment.taken'), tone: 'neutral' })));
/** Whose payment it was has to be read before one can be written down. */
const canWrite = computed(() => may.write && may.parties);
const canAdd = computed(() => canWrite.value && dividend.value.state === 'due' && dividend.value.owners.length > 0);
</script>

<template>
  <PageSection :title="t('legal.dividend.title')" :subtitle="t('legal.dividend.body')">
    <p v-for="line in says" :key="line" class="says">{{ isolateFigures(line) }}</p>
    <FigureTable v-if="isDivided" :table="table" />
    <FigureStrip v-else :figures="figures" />
    <p v-if="rules.length > 0" class="rules">
      <OpenableLink v-for="rule in rules" :key="rule.rule_version_id" :to="{ name: 'legal.rule', params: { version: rule.rule_version_id } }">{{ isolateFigures(t('legal.dividend.openRule', { name: inLocale(rule, 'title', locale) })) }}</OpenableLink>
    </p>
  </PageSection>

  <RecordRows
    v-if="dividend.state !== 'proposed' || payments.length > 0 || takenBack.length > 0"
    :title="t('legal.dividend.payment.title')" :rows="payments" :earlier="takenBack" :empty="t('legal.dividend.payment.none')"
  >
    <template v-if="canAdd" #actions><UiButton size="sm" @click="writePayment(act)">{{ t('legal.dividend.payment.add') }}</UiButton></template>
    <template v-if="canWrite" #acts="{ row }"><UiButton size="sm" variant="ghost" @click="takeBackPayment(row.payment)">{{ t('legal.dividend.payment.back') }}</UiButton></template>
  </RecordRows>
</template>

<style scoped>
.says { max-width: 46rem; margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.rules { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: var(--space-2) 0 0; font-size: var(--type-1); font-weight: 500; }
.rules a { color: var(--brand-ink); text-decoration-line: underline; }
</style>
