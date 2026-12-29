<script setup>
/*
 * What each check made of the period's books: what it found and who has answered for it, then what
 * it could not look at.
 */
import { computed } from 'vue';
import CheckCells from './CheckCells.vue';
import CheckList from './CheckList.vue';
import OpenableLink from '../OpenableLink.vue';
import Tile from '../../layout/Tile.vue';
import NoteLine from '../../ui/NoteLine.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { isolateFigures } from '../../figureText.js';
import { closing as api } from '../../../api/endpoints.js';
import { inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    dialog: { type: Object, required: true },
});

const { t, locale } = useI18n();

const ledger = computed(() => props.one.readiness.reconciliation);
const words = (row, key) => inLocale(row, key, locale.value);

const gaps = computed(() => ledger.value.gaps.map((gap) => ({ key: gap.key, about: [words(gap, 'reason')] })));
const withheld = computed(() => formatList(ledger.value.withheld.map((row) => words(row, 'label')).filter(Boolean), locale.value));
const nothingMade = computed(() => ledger.value.findings.length + ledger.value.not_checked.length + gaps.value.length === 0);

/**
 * The same check in the audit of these books, which keeps what was found before and what came of it.
 * The own books of a company that is not on Odoo have all their checks on one page there.
 */
const inTheAudit = (finding) => (props.one.company_id
    ? { name: 'legal.audit.check', params: { check: finding.key }, query: { company: props.one.company_id, year: props.one.period_end.slice(0, 4) } }
    : { name: 'legal.audit', query: { entity: props.one.legal_entity_id } });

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
  <Tile :title="t('legal.closing.checks.title')" :wide="12">
    <CheckCells :findings="ledger.findings" :not-checked="ledger.not_checked" />
    <div class="checks">
      <RowList v-if="gaps.length > 0" bare :rows="gaps" />
      <p v-if="withheld" class="quiet">{{ t('legal.closing.checks.withheld', { names: withheld }) }}</p>
      <p v-else-if="nothingMade" class="quiet">{{ words(ledger, 'reason') }}</p>
      <CheckList :findings="ledger.findings" :not-checked="ledger.not_checked">
        <template #acts="{ finding }">
          <div v-if="one.may.work && finding.finding_digest" class="acts">
            <UiButton variant="secondary" size="sm" @click="dialog.ask(explain(finding))">{{ t(finding.explanation ? 'legal.closing.checks.changeIt' : 'legal.closing.checks.explain') }}</UiButton>
            <UiButton v-if="finding.explanation" variant="ghost" size="sm" @click="dialog.ask(withdraw(finding))">{{ t('legal.closing.checks.withdraw') }}</UiButton>
          </div>
        </template>
        <template #more="{ finding }">
          <OpenableLink :to="inTheAudit(finding)" class="more">{{ t('legal.closing.checks.inTheAudit') }}</OpenableLink>
        </template>
      </CheckList>
    </div>
    <NoteLine v-if="ledger.read_at" class="note-foot" :notes="[t('legal.closing.checks.readAt', { date: formatDate(ledger.read_at, locale) })]" />
  </Tile>
</template>

<style scoped>

.checks { display: grid; gap: var(--space-3); }
.quiet { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block: var(--space-3); }
.more { display: inline-block; margin-block-start: var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
