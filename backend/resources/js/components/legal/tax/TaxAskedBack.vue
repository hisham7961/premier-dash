<script setup>
/* What was asked back of a tax, and each step on the way from the request to the money. */
import { computed } from 'vue';
import MoneyText from '../../MoneyText.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { figure, isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { decimalsOf, formatDecimal } from '../../../lib/money.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    claims: { type: Array, required: true },
    /** Which tax each is of, where they do not stand under it. */
    named: { type: Function, default: null },
    act: { type: Object, required: true },
    may: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const TONES = { received: 'positive', agreed: 'info', refused: 'danger' };
const stepLine = (step, claim) => [
    inLocale(step, 'label', locale.value),
    formatDate(step.happened_on, locale.value),
    step.amount !== null && figure(formatDecimal(step.amount, { decimals: decimalsOf(step.amount), locale: locale.value }), claim.currency),
    step.reference && t('legal.taxLedger.refund.reference', { reference: asWritten(step.reference) }),
].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ');
const rows = computed(() => props.claims.map((row) => ({
    key: row.id,
    row,
    name: props.named?.(row),
    quote: row.basis,
    steps: row.steps.map((step, at) => ({ key: at, line: stepLine(step, row), note: step.note })),
    state: inLocale(row, 'state_label', locale.value),
    tone: TONES[row.state] ?? 'neutral',
})));
</script>

<template>
  <RowList :rows="rows">
    <template #within="{ row }">
      <ol class="steps">
        <li v-for="step in row.steps" :key="step.key">{{ isolateFigures(step.line) }}<bdi v-if="step.note" class="steps__note">{{ step.note }}</bdi></li>
      </ol>
    </template>
    <template #aside="{ row }"><MoneyText class="amount" :value="row.row.amount" :currency="row.row.currency" /></template>
    <template v-if="may" #acts="{ row }"><UiButton v-if="row.row.may_become.length > 0" size="sm" @click="act.step(row.row)">{{ t('legal.taxLedger.refund.step') }}</UiButton></template>
  </RowList>
</template>

<style scoped>
.amount { font-size: var(--type-3); font-weight: var(--weight-figure); color: var(--text); }
/* A step after the other on one line downwards, the last of them where it stands now. */
.steps { display: grid; gap: var(--space-3); margin: var(--space-3) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.steps li { position: relative; padding-inline-start: var(--space-5); }
.steps li::before { position: absolute; inset-block-start: 0.35em; inset-inline-start: 0; inline-size: 10px; block-size: 10px; border: 2px solid var(--sky); border-radius: 50%; content: ''; }
.steps li:last-child::before { background: var(--sky); }
.steps li:not(:last-child)::after { position: absolute; inset-block: calc(0.35em + 14px) calc(-1 * var(--space-3)); inset-inline-start: 4px; border-inline-start: 2px solid var(--line); content: ''; }
.steps__note { display: block; color: var(--text); }
</style>
