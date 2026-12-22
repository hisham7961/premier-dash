<script setup>
/*
 * What each check said about one stretch of a company's books.
 *
 * What was found leads, what could not be looked at follows with its reasons, and the checks that
 * found nothing are named only when asked for. The three are never folded together: a check that
 * could not be made has not found nothing.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import ExplainNotes from '../../ExplainNotes.vue';
import PageSection from '../../PageSection.vue';
import ReasonList from './ReasonList.vue';
import StatusChip from '../../StatusChip.vue';
import { isolateFigures } from '../../figureText.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { byReason, inLanguage, outcomesOf, SEVERITY_TONES } from '../../../lib/legalAudit.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    checks: { type: Array, required: true },
    withheld: { type: Array, default: () => [] },
    title: { type: String, required: true },
    /** `standing`: how many findings are open now. `run`: how many records this run named. */
    counts: { type: String, default: 'standing' },
    /** The page of one check: `(check) => location`. */
    to: { type: Function, required: true },
    companyId: { type: Number, required: true },
    /** The reader may say what each account is for, which is what some checks wait for. */
    mayClassify: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();
const outcomes = computed(() => outcomesOf(props.checks));

const number = (value) => formatNumber(value ?? 0, { locale: locale.value });
const titled = (check) => inLanguage(locale.value, check.title, check.title_ar);
const names = (checks) => formatList(checks.map(titled), locale.value);

const WORST = ['urgent', 'notable', 'informational'];

const rows = computed(() => (props.counts === 'standing'
    ? props.checks.filter((check) => check.open + check.explained > 0)
    : outcomes.value.found
).slice().sort((a, b) => WORST.indexOf(a.severity) - WORST.indexOf(b.severity)
    || (b.open ?? b.affected) - (a.open ?? a.affected)));

const columns = computed(() => [
    { key: 'check', label: t('legal.audit.col.check'), primary: true, prose: true },
    { key: 'severity', label: t('legal.audit.col.severity') },
    ...(props.counts === 'standing'
        ? ['open', 'fresh', 'explained'].map((key) => ({ key, label: t(`legal.audit.col.${key}`), numeric: true }))
        : [{ key: 'affected', label: t('legal.audit.col.records'), numeric: true, sentence: true }]),
]);

/** `300 or more`: a check stops naming records at a limit, and the count is then the least there are. */
const affected = (check) => (check.capped ? t('legal.audit.atLeast', { n: number(check.affected) }) : number(check.affected));

const unread = computed(() => byReason(outcomes.value.notMade, locale.value).map((group) => ({
    ...group,
    names: group.rows.map(titled),
    ...(group.code === 'not_classified' && props.mayClassify
        ? { to: { name: 'admin.accounts', query: { side: 'roles', company: props.companyId } }, action: t('legal.audit.classify') }
        : {}),
})));

const quiet = computed(() => [
    { key: 'clean', title: tn('legal.audit.nothingFound', outcomes.value.clean.length), checks: outcomes.value.clean },
    { key: 'none', title: tn('legal.audit.nothingOfTheKind', outcomes.value.nothingOfTheKind.length), checks: outcomes.value.nothingOfTheKind },
    { key: 'later', title: tn('legal.audit.notReached', outcomes.value.notReached.length), checks: outcomes.value.notReached },
].filter(({ checks }) => checks.length > 0));
</script>

<template>
  <PageSection :title="title" framed>
    <DataTable :columns="columns" :rows="rows" row-key="check" :row-to="to" :empty-text="t('legal.audit.foundNone')">
      <template #cell-check="{ row }">
        <router-link :to="to(row)" class="name" @click.stop>{{ titled(row) }}</router-link>
      </template>
      <template #cell-severity="{ row }">
        <StatusChip :tone="SEVERITY_TONES[row.severity]" :label="t(`legal.audit.severity.${row.severity}`)" />
      </template>
      <template #cell-open="{ row }">{{ number(row.open) }}</template>
      <template #cell-fresh="{ row }">{{ number(row.new) }}</template>
      <template #cell-explained="{ row }">{{ number(row.explained) }}</template>
      <template #cell-affected="{ row }">{{ isolateFigures(affected(row)) }}</template>
    </DataTable>
  </PageSection>

  <PageSection v-if="unread.length > 0" :title="t('legal.audit.notMade')" :subtitle="t('legal.audit.notMadeBody')">
    <ReasonList :groups="unread" />
  </PageSection>

  <div v-if="quiet.length > 0" class="quiet">
    <ExplainNotes v-for="one in quiet" :key="one.key" :title="isolateFigures(one.title)">
      <ul class="quiet__names">
        <li v-for="check in one.checks" :key="check.check">
          {{ titled(check) }}
          <span v-if="one.key === 'clean' && check.examined !== null">{{ isolateFigures(tn('legal.audit.examined', check.examined, { n: number(check.examined) })) }}</span>
        </li>
      </ul>
    </ExplainNotes>
  </div>

  <p v-if="withheld.length > 0" class="withheld">{{ t('legal.audit.withheld', { checks: names(withheld) }) }}</p>
</template>

<style scoped>
.name { font-weight: 600; color: var(--text); }
.name:hover { color: var(--brand-ink); }
.quiet > :deep(* + *) { border-block-start: 0; }
.quiet__names { display: grid; gap: 4px; margin: 0; padding: 0; list-style: none; }
.quiet__names span { margin-inline-start: 6px; color: var(--text-subtle); }
.withheld { margin: 0; max-width: 76ch; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
</style>
