<script setup>
/*
 * What each check made of the period's books: what it found and who has answered for it, then what
 * it could not look at.
 */
import { computed } from 'vue';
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

const { t, tn, locale } = useI18n();

const ledger = computed(() => props.one.readiness.reconciliation);
const words = (row, key) => inLocale(row, key, locale.value);

const gaps = computed(() => ledger.value.gaps.map((gap) => ({ key: gap.key, about: [words(gap, 'reason')] })));
const withheld = computed(() => formatList(ledger.value.withheld.map((row) => words(row, 'label')).filter(Boolean), locale.value));
/** What was found first, then what could not be looked at, then the rest. */
const cells = computed(() => [
    ...ledger.value.findings.filter(({ status }) => status !== 'clean').map((row) => ({ key: row.key, is: row.explanation ? 'said' : 'found', name: words(row, 'label'), said: row.explanation ? t('legal.closing.checks.explained') : tn('legal.closing.checks.found', row.affected) })),
    ...ledger.value.not_checked.map((row) => ({ key: row.key, is: 'not', name: words(row, 'label'), said: t(row.nothing_to_check ? 'legal.closing.checks.nothing' : 'legal.closing.checks.notChecked') })),
    ...ledger.value.findings.filter(({ status }) => status === 'clean').map((row) => ({ key: row.key, is: 'clean', name: words(row, 'label'), said: t('legal.closing.checks.clean') })),
]);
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
    <!-- Every check as a cell: nothing found, something found, and one that could not be made. -->
    <ul v-if="cells.length > 0" class="cells">
      <li v-for="cell in cells" :key="cell.key" :class="`cell--${cell.is}`"><i aria-hidden="true" /><span>{{ cell.name }}</span><b>{{ cell.said }}</b></li>
    </ul>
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
.cells { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: var(--space-2); margin: 0 0 var(--space-5); padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.cells li { display: grid; grid-template-rows: 92px 1fr auto; gap: var(--space-1); }
.cells i { border-radius: var(--corner-small); background: linear-gradient(to top, var(--sky-hue), color-mix(in srgb, var(--sky-hue) 72%, white)); }
.cells span { color: var(--text-2); }
.cells b { font-weight: var(--weight-name); }
.cell--found i { background: var(--coral-hue); }
.cell--said i { background: var(--graphite-hue); }
.cell--not i { background: repeating-linear-gradient(115deg, var(--rest-lit) 0 2px, transparent 2px 9px); box-shadow: inset 0 0 0 1.5px var(--rest-lit); }
@media (max-width: 640px) { .cells li { grid-template: auto auto / 44px minmax(0, 1fr); gap: 0 var(--space-3); } .cells i { grid-row: 1 / 3; min-block-size: 44px; } }

.checks { display: grid; gap: var(--space-3); }
.quiet { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block: var(--space-3); }
.more { display: inline-block; margin-block-start: var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
