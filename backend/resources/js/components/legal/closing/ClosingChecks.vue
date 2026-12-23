<script setup>
/*
 * What each check made of the period's books: what it found and who has answered for it, then what
 * it could not look at. The checks that found nothing are one row, opened by whoever wants their names.
 */
import { computed } from 'vue';
import CheckEvidence from './CheckEvidence.vue';
import OpenableLink from '../OpenableLink.vue';
import OpeningRows from '../OpeningRows.vue';
import PageSection from '../../PageSection.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { figure as money, isolateFigures } from '../../figureText.js';
import { closing as api } from '../../../api/endpoints.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { formatDecimal } from '../../../lib/money.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    dialog: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();

const ledger = computed(() => props.one.readiness.reconciliation);
const words = (row, key) => inLocale(row, key, locale.value);
const day = (value) => formatDate(value, locale.value);

const gaps = computed(() => ledger.value.gaps.map((gap) => ({ key: gap.key, about: [words(gap, 'reason')] })));
const withheld = computed(() => formatList(ledger.value.withheld.map((row) => words(row, 'label')).filter(Boolean), locale.value));

/* ── The rows ──────────────────────────────────────────────────────────────────────────── */

function answeredFor({ explanation, explained_before: before }) {
    if (explanation) return t('legal.closing.checks.explainedBy', { name: asWritten(explanation.explained_by), date: day(explanation.explained_at) });

    return before ? t('legal.closing.checks.before', { what: asWritten(before.explanation) }) : null;
}

/** What the records found come to, where they are all in one currency. */
const together = ({ amount, currency, decimals }) => (amount && currency
    ? t('legal.closing.checks.worth', { amount: money(formatDecimal(amount, { decimals, locale: locale.value }), currency) })
    : null);

const found = computed(() => ledger.value.findings.filter(({ status }) => status !== 'clean').map((finding) => ({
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
const notMade = computed(() => ledger.value.not_checked.map((row) => ({
    key: row.key,
    name: words(row, 'label'),
    // One that needs what the business may not keep is said, and nobody has to wait for it.
    about: [words(row, 'reason'), row.required === false && !row.nothing_to_check && t('legal.closing.checks.holdsNothing')],
    state: t(row.nothing_to_check ? 'legal.closing.checks.nothing' : 'legal.closing.checks.notChecked'),
    tone: row.nothing_to_check || row.required === false ? 'neutral' : 'warning',
})));

const clean = computed(() => ledger.value.findings.filter(({ status }) => status === 'clean'));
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

/** The same check in the audit of these books, which keeps what was found before and what came of it. */
const inTheAudit = (finding) => ({
    name: 'legal.audit.check',
    params: { check: finding.key },
    query: { company: props.one.company_id, year: props.one.period_end.slice(0, 4) },
});

/* ── Answering for a finding ───────────────────────────────────────────────────────────── */

const explain = (finding) => ({
    title: t('legal.closing.checks.explainTitle'),
    action: t('legal.closing.checks.explain'),
    body: t('legal.closing.checks.explainBody'),
    fields: [{ key: 'explanation', type: 'long', label: t('legal.closing.checks.explanation'), required: true }],
    held: { explanation: (finding.explanation ?? finding.explained_before)?.explanation },
    send: (body) => api.explain(props.one.id, finding.key, { finding_digest: finding.finding_digest, ...body }),
});

const withdraw = (finding) => ({
    title: t('legal.closing.checks.withdrawTitle'),
    action: t('legal.closing.checks.withdraw'),
    body: t('legal.closing.checks.withdrawBody'),
    send: () => api.withdrawExplanation(props.one.id, finding.key),
});
</script>

<template>
  <PageSection :title="t('legal.closing.checks.title')" :subtitle="ledger.read_at ? isolateFigures(t('legal.closing.checks.readAt', { date: day(ledger.read_at) })) : null">
    <div class="checks">
      <RowList v-if="gaps.length > 0" :rows="gaps" />
      <p v-if="withheld" class="quiet">{{ t('legal.closing.checks.withheld', { names: withheld }) }}</p>
      <p v-else-if="rows.length + notMade.length + gaps.length === 0" class="quiet">{{ words(ledger, 'reason') }}</p>
      <RowList v-if="notMade.length > 0" :rows="notMade" />
      <OpeningRows v-if="rows.length > 0" :rows="rows">
        <template #default="{ row: { finding } }">
          <template v-if="finding">
            <p v-if="finding.explanation" class="said"><bdi>{{ finding.explanation.explanation }}</bdi></p>
            <CheckEvidence :finding="finding" />
            <div v-if="one.may.work && finding.finding_digest" class="acts">
              <UiButton variant="secondary" size="sm" @click="dialog.ask(explain(finding))">{{ t(finding.explanation ? 'legal.closing.checks.changeIt' : 'legal.closing.checks.explain') }}</UiButton>
              <UiButton v-if="finding.explanation" variant="ghost" size="sm" @click="dialog.ask(withdraw(finding))">{{ t('legal.closing.checks.withdraw') }}</UiButton>
            </div>
            <p class="quiet">{{ isolateFigures(words(finding, 'method')) }}</p>
            <OpenableLink v-if="one.company_id" :to="inTheAudit(finding)" class="more">{{ t('legal.closing.checks.inTheAudit') }}</OpenableLink>
          </template>
          <dl v-else class="clean">
            <div v-for="check in clean" :key="check.key">
              <dt>{{ words(check, 'label') }} <span>{{ isolateFigures(tn('legal.closing.checks.examined', check.examined)) }}</span></dt>
              <dd>{{ isolateFigures(words(check, 'method')) }}</dd>
            </div>
          </dl>
        </template>
      </OpeningRows>
    </div>
  </PageSection>
</template>

<style scoped>
.checks { display: grid; gap: 12px; }
.quiet { margin: 0; max-width: 46rem; font-size: 13px; line-height: 1.7; color: var(--text-muted); }
.said { margin: 0 0 12px; max-width: 46rem; padding-inline-start: 12px; font-size: 14px; line-height: 1.7; border-inline-start: 2px solid var(--border-strong); overflow-wrap: anywhere; }
.acts { display: flex; flex-wrap: wrap; gap: 8px; margin-block: 12px; }
.more { display: inline-block; margin-block-start: 8px; font-size: 13.5px; font-weight: 600; color: var(--brand-ink); }
.clean { display: grid; gap: 12px; margin: 0; max-width: 46rem; }
.clean dt { font-size: 14px; font-weight: 600; color: var(--text); }
.clean dt span { margin-inline-start: 8px; font-size: 13px; font-weight: 450; color: var(--text-muted); }
.clean dd { margin: 0; font-size: 13px; line-height: 1.7; color: var(--text-muted); }
</style>
