<script setup>
/*
 * What each check of a set of books made of them: what it found, with the records behind it, then
 * what could not be looked at. The checks that found nothing are one row, opened by whoever wants
 * their names.
 */
import { computed } from 'vue';
import CheckEvidence from './CheckEvidence.vue';
import OpeningRows from '../OpeningRows.vue';
import RowList from '../RowList.vue';
import { figure as money, isolateFigures } from '../../figureText.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { formatDecimal } from '../../../lib/money.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Every check that was made, `clean` or not. One somebody answered for carries their `explanation`. */
    findings: { type: Array, required: true },
    /** Every check that could not be, each with why. */
    notChecked: { type: Array, required: true },
});

const { t, tn, locale } = useI18n();
const words = (row, key) => inLocale(row, key, locale.value);

function answeredFor({ explanation, explained_before: before }) {
    if (explanation) return t('legal.closing.checks.explainedBy', { name: asWritten(explanation.explained_by), date: formatDate(explanation.explained_at, locale.value) });

    return before ? t('legal.closing.checks.before', { what: asWritten(before.explanation) }) : null;
}

/** What the records found come to, where they are all in one currency. */
const together = ({ amount, currency, decimals }) => (amount && currency
    ? t('legal.closing.checks.worth', { amount: money(formatDecimal(amount, { decimals, locale: locale.value }), currency) })
    : null);

const found = computed(() => props.findings.filter(({ status }) => status !== 'clean').map((finding) => ({
    key: finding.key,
    finding,
    name: words(finding, 'label'),
    about: answeredFor(finding),
    aside: together(finding),
    state: finding.explanation ? t('legal.closing.checks.explained') : tn('legal.closing.checks.found', finding.affected),
    tone: finding.explanation ? 'neutral' : 'warning',
    open: !finding.explanation,
})));

/** A check that could not be made has not found nothing: it says why, and never joins the clean ones. */
const notMade = computed(() => props.notChecked.map((row) => ({
    key: row.key,
    name: words(row, 'label'),
    // One that needs what the business may not keep is said, and nobody has to wait for it.
    about: [words(row, 'reason'), row.required === false && !row.nothing_to_check && t('legal.closing.checks.holdsNothing')],
    state: t(row.nothing_to_check ? 'legal.closing.checks.nothing' : 'legal.closing.checks.notChecked'),
    tone: row.nothing_to_check || row.required === false ? 'neutral' : 'warning',
})));

const clean = computed(() => props.findings.filter(({ status }) => status === 'clean'));
const rows = computed(() => [
    ...found.value,
    ...(clean.value.length === 0 ? [] : [{
        key: 'clean',
        name: t(found.value.length + notMade.value.length > 0 ? 'legal.closing.checks.others' : 'legal.closing.checks.every'),
        aside: tn('legal.closing.checks.counted', clean.value.length),
        state: t('legal.closing.checks.clean'),
        tone: 'positive',
    }]),
]);
</script>

<template>
  <RowList v-if="notMade.length > 0" :rows="notMade" />
  <OpeningRows v-if="rows.length > 0" :rows="rows">
    <template #default="{ row: { finding } }">
      <template v-if="finding">
        <p v-if="finding.explanation" class="said"><bdi>{{ finding.explanation.explanation }}</bdi></p>
        <CheckEvidence :finding="finding" />
        <!-- What this reader may do about it. -->
        <slot name="acts" :finding="finding" />
        <p class="quiet">{{ isolateFigures(words(finding, 'method')) }}</p>
        <slot name="more" :finding="finding" />
      </template>
      <dl v-else class="clean">
        <div v-for="check in clean" :key="check.key">
          <dt>{{ words(check, 'label') }} <span>{{ isolateFigures(tn('legal.closing.checks.examined', check.examined)) }}</span></dt>
          <dd>{{ isolateFigures(words(check, 'method')) }}</dd>
        </div>
      </dl>
    </template>
  </OpeningRows>
</template>

<style scoped>
.quiet { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.said { margin: 0 0 var(--space-3); max-width: 46rem; padding-inline-start: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); border-inline-start: 2px solid var(--border-strong); overflow-wrap: anywhere; }
.clean { display: grid; gap: var(--space-3); margin: 0; max-width: 46rem; }
.clean dt { font-size: var(--type-1); font-weight: 500; color: var(--text); }
.clean dt span { margin-inline-start: var(--space-2); font-size: var(--type-1); font-weight: 400; color: var(--text-muted); }
.clean dd { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
