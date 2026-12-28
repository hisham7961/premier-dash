<script setup>
/*
 * What a company owes each tax authority for one filing period, what was paid or given back, and
 * what being late could cost.
 *
 * Over every company at once it is what each of them owes, a line a tax (`BalancesOfEvery.vue`).
 *
 * Two authorities are never owed one sum, so nothing here is added up. A payment nobody recorded is
 * not a payment of nought, and says so. A liability goes when it is paid, or by what is recorded here
 * with its document, and turning the register off is neither.
 */
import { computed } from 'vue';
import BalancesOfEvery from '../../components/legal/tax/BalancesOfEvery.vue';
import BookPicker from '../../components/legal/filings/BookPicker.vue';
import DataTable from '../../components/DataTable.vue';
import DaysAway from '../../components/legal/DaysAway.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FactList from '../../components/legal/FactList.vue';
import FigureValue from '../../components/FigureValue.vue';
import LatenessList from '../../components/legal/tax/LatenessList.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import MoneyText from '../../components/MoneyText.vue';
import OpenableName from '../../components/OpenableName.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import OptionalSection from '../../components/legal/OptionalSection.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import RegisterAtRest from '../../components/legal/tax/RegisterAtRest.vue';
import RowList from '../../components/legal/RowList.vue';
import StandingLead from '../../components/legal/StandingLead.vue';
import StatusChip from '../../components/StatusChip.vue';
import TaxEvents from '../../components/legal/tax/TaxEvents.vue';
import TaxLedgerTabs from '../../components/legal/tax/TaxLedgerTabs.vue';
import UiButton from '../../components/UiButton.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import { figure, isolateFigures } from '../../components/figureText.js';
import { taxLedger as api } from '../../api/endpoints.js';
import { balanceRemarks, KIND_TONES } from '../../components/legal/tax/balanceRemarks.js';
import { useDialog } from '../../composables/useDialog.js';
import { useEntityBooks } from '../../composables/useEntityBooks.js';
import { useEntityResource, useFilingPeriod, useLegalView } from '../../composables/useLegalScope.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { useSettlementActs } from '../../components/legal/tax/useSettlementActs.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { EVERY } from '../../lib/everyCompany.js';
import { filingPeriodLabel } from '../../lib/filingPeriods.js';
import { formatDate, formatNumber } from '../../lib/format.js';
import { today } from '../../lib/legalRisk.js';
import { isAvailable, unavailableText } from '../../lib/metric.js';
import { decimalSign, decimalsOf, formatDecimal } from '../../lib/money.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const { entityId, books, book, closed, choose } = useEntityBooks();
const { period } = useFilingPeriod();

// An earlier day shows what was on record by then. A day still to come is no answer of this ledger.
const { view } = useLegalView(['day']);
const chosenDay = computed(() => view.value.as_of ?? null);
const asOf = computed(() => (chosenDay.value !== null && chosenDay.value < today() ? chosenDay.value : null));

/* What every company owes is asked for where they are all read, and the rest of the page where one is. */
const across = useLegalList(
    async (whose, params, signal) => (whose === EVERY ? api.settlements(whose, { ...params, from: period.value.from, to: period.value.to }, signal) : { data: [], meta: null }),
    [], ['day', 'form'], { several: true, also: () => period.value.key },
);
const { every } = across;

const asked = () => `${book.value?.id} ${period.value.key}`;
const about = () => ({ company_id: book.value.id, from: period.value.from, to: period.value.to });
const ledger = useEntityResource(
    async (entity, signal) => (book.value === null ? { data: null } : api.settlements(entity, { ...about(), ...(asOf.value ? { as_of: asOf.value } : {}) }, signal)),
    () => `${asked()} ${asOf.value}`,
    { alone: true },
);
const lateness = useEntityResource(async (entity, signal) => (book.value === null ? { data: null } : api.lateness(entity, about(), signal)), asked, { alone: true });

const found = computed(() => ledger.data.value?.data ?? null);
const late = computed(() => (lateness.data.value?.data ? lateness.data.value : null));
const dialog = useDialog(() => { ledger.load(); lateness.load(); });
const act = useSettlementActs(dialog, { entityId, book, period, taxes: computed(() => found.value?.taxes ?? []), kinds: computed(() => found.value?.event_kinds ?? []) });
// Nothing is written on a day that is over.
const mayRecord = computed(() => asOf.value === null && auth.can('tax.prepare_calculations'));

const comma = computed(() => (locale.value === 'ar' ? '، ' : ', '));
const named = (row) => [inLocale(row, 'label', locale.value), inLocale(row.place, 'name', locale.value)].join(comma.value);
const day = (on) => formatDate(on, locale.value);
const amountOf = (value, currency) => figure(formatDecimal(value, { decimals: decimalsOf(value), locale: locale.value }), currency);
const said = (metric) => amountOf(metric.value, metric.currency);

/* ── Tax by tax ────────────────────────────────────────────────────────────────────────── */

const owes = (row) => isAvailable(row.outstanding) && decimalSign(row.outstanding.value) > 0;

const balances = computed(() => found.value.balances.map((row) => ({
    ...row,
    id: `${row.place.id} ${row.tax} ${row.period.from} ${row.period.to}`,
    name: named(row),
    // The day it was assessed for, or the day of a penalty, where that is what is left.
    due_on: row.owed_on ?? row.due_on,
    isLate: owes(row) && !row.duty?.untold && (row.owed_on ?? row.due_on) !== null && (row.owed_on ?? row.due_on) < (asOf.value ?? today()),
    remarks: balanceRemarks(row, { t, tn, locale: locale.value, period: period.value }),
})));
const known = computed(() => balances.value.filter((row) => isAvailable(row.due)));
const unknown = computed(() => balances.value.filter((row) => !isAvailable(row.due)).map((row) => ({
    key: row.id,
    row,
    name: row.name,
    state: inLocale(row.kind, 'label', locale.value),
    tone: KIND_TONES[row.kind?.key],
    about: [unavailableText(row.due, t, locale.value), isAvailable(row.paid) && `${t('legal.taxLedger.balances.paid')}: ${said(row.paid)}`, ...row.remarks],
})));

const kindNotes = computed(() => (found.value.kinds ?? []).map((kind) => `${inLocale(kind, 'label', locale.value)}: ${inLocale(kind, 'note', locale.value)}`));

const columns = computed(() => [
    { key: 'name', label: t('legal.taxLedger.balances.tax'), primary: true, prose: true },
    { key: 'due_on', label: t('legal.taxLedger.balances.dueOn'), nowrap: true },
    { key: 'due', label: t('legal.taxLedger.balances.due'), numeric: true },
    { key: 'paid', label: t('legal.taxLedger.balances.paid'), numeric: true },
    { key: 'outstanding', label: t('legal.taxLedger.balances.outstanding'), numeric: true },
]);

const standing = computed(() => {
    const word = (key, tone, ...more) => ({ word: t(`legal.taxLedger.standing.${key}`), why: [t(`legal.taxLedger.standing.${key}Why`), ...more].join(' '), tone });
    const someEnded = balances.value.some((row) => isAvailable(row.removed));
    const owed = known.value.filter(owes);
    const open = balances.value.filter((row) => !isAvailable(row.outstanding)).length;
    const overdue = owed.filter((row) => row.isLate).length;
    const count = (n) => ({ n: formatNumber(n, { locale: locale.value }) });
    const alsoUnknown = open > 0 ? [tn('legal.taxLedger.standing.alsoUnknown', open, count(open))] : [];

    if (balances.value.length === 0) return word('none', 'neutral');
    if (owed.length > 0) {
        return {
            word: tn('legal.taxLedger.standing.owed', owed.length, count(owed.length)),
            why: [t('legal.taxLedger.standing.owedWhy'), ...(overdue > 0 ? [tn('legal.taxLedger.standing.alsoLate', overdue, count(overdue))] : []), ...alsoUnknown].join(' '),
            tone: overdue > 0 ? 'danger' : 'warning',
        };
    }
    if (open === balances.value.length) return word('unknown', 'warning');

    const settled = word('settled', open > 0 ? 'neutral' : 'positive', ...alsoUnknown);

    return someEnded ? { ...settled, why: [t('legal.taxLedger.standing.endedWhy'), ...alsoUnknown].join(' ') } : settled;
});
const facts = computed(() => [
    { key: 'period', label: t('legal.filing.period'), value: filingPeriodLabel(period.value, t) },
    { key: 'books', label: t('legal.filing.books'), value: book.value.name },
]);

/* ── What changed it, what was paid, and what was asked back ────────────────────────────────────────────── */

const events = computed(() => found.value.events ?? []);
const by = (row) => t('legal.taxLedger.pay.by', { name: asWritten(row.recorded_by), on: day(row.recorded_at) });

const payments = computed(() => found.value.payments.map((row) => ({
    key: row.id,
    row,
    name: named(row),
    about: [
        t('legal.taxLedger.pay.line', { on: day(row.paid_on), reference: asWritten(row.reference) }),
        row.paper === null ? t('legal.taxLedger.pay.noProof') : row.paper.withheld && t('legal.taxLedger.pay.proofWithheld'),
        by(row),
    ],
    quote: row.note,
})));

const stepLine = (step, claim) => [
    inLocale(step, 'label', locale.value),
    day(step.happened_on),
    step.amount !== null && amountOf(step.amount, claim.currency),
    step.reference && t('legal.taxLedger.refund.reference', { reference: asWritten(step.reference) }),
].filter(Boolean).join(comma.value);

const REFUND_TONES = { received: 'positive', agreed: 'info', refused: 'danger' };
const claims = computed(() => found.value.claims.map((row) => ({
    key: row.id,
    row,
    name: named(row),
    quote: row.basis,
    steps: row.steps.map((step, at) => ({ key: at, line: stepLine(step, row), note: step.note })),
    state: inLocale(row, 'state_label', locale.value),
    tone: REFUND_TONES[row.state] ?? 'neutral',
})));
</script>

<template>
  <LegalPage :title="t('legal.taxLedger.title')" :subtitle="t('legal.taxLedger.subtitle')" entity several period :follows="['day', 'form']">
    <template v-if="!every" #choices><BookPicker :books="books" :book="book" @choose="choose" /></template>
    <TaxLedgerTabs />
    <RegisterAtRest v-if="!every" register="taxLedger" still="liability" />

    <BalancesOfEvery v-if="every" :list="across" />
    <ResourceState v-else :resource="ledger" :rows="6">
      <NothingYet v-if="found === null" :text="t(closed ? 'legal.frame.closedBooks' : 'legal.taxLedger.noBooks')" />
      <template v-else>
        <p v-if="chosenDay !== null && asOf === null" class="asof">{{ t('legal.taxLedger.asOf.notYet') }}</p>
        <div v-if="found.as_of" class="asof" role="status">
          <strong>{{ t('legal.taxLedger.asOf.title', { on: day(found.as_of.day) }) }}</strong>
          <p>{{ inLocale(found.as_of, 'note', locale) }} {{ found.as_of.known_later ? t('legal.taxLedger.asOf.late') : '' }}</p>
        </div>

        <StandingLead :label="t('legal.taxLedger.lead')" :standing="standing.word" :why="standing.why" :tone="standing.tone"><FactList :facts="facts" /></StandingLead>

        <PageSection v-if="known.length > 0" :title="t('legal.taxLedger.balances.title')" framed>
          <DataTable class="balances" :columns="columns" :rows="known">
            <template #cell-name="{ row }">
              <span class="tax">{{ row.name }} <StatusChip v-if="row.kind" :tone="KIND_TONES[row.kind.key]" :label="inLocale(row.kind, 'label', locale)" /></span>
              <p v-for="remark in row.remarks" :key="remark" class="remark">{{ isolateFigures(remark) }}</p>
              <p v-if="row.filing || mayRecord" class="acts">
                <OpenableLink v-if="row.filing" class="acts__go" :to="{ name: 'legal.filing', params: { filing: row.filing.id } }">{{ t('legal.taxLedger.balances.openFiling') }}</OpenableLink>
                <template v-if="mayRecord">
                  <UiButton size="sm" @click="act.pay(row)">{{ t('legal.taxLedger.pay.record') }}</UiButton>
                  <UiButton v-if="row.in_books?.waits" size="sm" variant="ghost" @click="act.proveEntry(row)">{{ t('legal.taxLedger.entry.addPaper') }}</UiButton>
                  <UiButton v-if="row.in_books" size="sm" variant="ghost" @click="act.forgetEntry(row)">{{ t('legal.taxLedger.entry.forget') }}</UiButton>
                  <!-- Only a company's ledger in Odoo has an entry a tax can be tied to. -->
                  <UiButton v-else-if="book.id !== null" size="sm" variant="ghost" @click="act.nameEntry(row)">{{ t('legal.taxLedger.entry.name') }}</UiButton>
                  <UiButton size="sm" variant="ghost" @click="act.change(row)">{{ t('legal.taxLedger.event.record') }}</UiButton>
                </template>
              </p>
            </template>
            <template #cell-due_on="{ row }">
              <template v-if="row.due_on"><span class="figures">{{ day(row.due_on) }}</span> <DaysAway v-if="owes(row)" class="away" :on="row.due_on" /></template>
              <span v-else class="quiet">{{ t('legal.taxLedger.balances.noDay') }}</span>
            </template>
            <template #cell-due="{ value }"><FigureValue :metric="value" /></template>
            <template #cell-paid="{ row, value }">
              <span v-if="value.reason === 'nobody_recorded_it'" class="quiet">{{ t(row.said_paid ? 'legal.taxLedger.balances.noneShown' : 'legal.taxLedger.balances.nonePaid') }}</span>
              <FigureValue v-else :metric="value" />
            </template>
            <template #cell-outstanding="{ row }"><strong v-if="owes(row)"><FigureValue :metric="row.outstanding" /></strong><FigureValue v-else :metric="row.outstanding" /></template>
          </DataTable>
        </PageSection>

        <PageSection v-if="unknown.length > 0" :title="t('legal.taxLedger.balances.unknown')" :subtitle="t('legal.taxLedger.balances.unknownNote')">
          <RowList :rows="unknown">
            <template v-if="mayRecord" #acts="{ row }">
              <UiButton size="sm" @click="act.pay(row.row)">{{ t('legal.taxLedger.pay.record') }}</UiButton>
              <UiButton size="sm" variant="ghost" @click="act.change(row.row)">{{ t('legal.taxLedger.event.record') }}</UiButton>
            </template>
          </RowList>
        </PageSection>

        <PageSection v-if="found.events" :title="t('legal.taxLedger.event.title')" :subtitle="t('legal.taxLedger.event.note')">
          <template v-if="mayRecord && events.length > 0" #actions><UiButton size="sm" :loading="dialog.opening.value === 'change'" @click="act.change()">{{ t('legal.taxLedger.event.record') }}</UiButton></template>
          <TaxEvents v-if="events.length > 0" :events="events" :may="mayRecord" @take-back="act.takeBackChange" />
          <NothingYet v-else :text="t('legal.taxLedger.event.none')">
            <UiButton v-if="mayRecord" size="sm" :loading="dialog.opening.value === 'change'" @click="act.change()">{{ t('legal.taxLedger.event.record') }}</UiButton>
          </NothingYet>
        </PageSection>

        <OptionalSection v-if="asOf === null" :title="t('legal.taxLedger.late.title')" :resource="lateness" :count="late?.data.late.length ?? 0">
          <LatenessList :answer="late" />
        </OptionalSection>

        <PageSection :title="t('legal.taxLedger.pay.title')" :subtitle="payments.length > 0 ? t('legal.taxLedger.pay.note') : null">
          <template v-if="mayRecord && payments.length > 0" #actions><UiButton size="sm" :loading="dialog.opening.value === 'pay'" @click="act.pay()">{{ t('legal.taxLedger.pay.record') }}</UiButton></template>
          <RowList v-if="payments.length > 0" :rows="payments">
            <template #within="{ row }">
              <p v-if="row.row.paper && !row.row.paper.withheld" class="proof">
                <OpenableName :to="{ name: 'legal.document', params: { document: row.row.paper.id } }"><bdi>{{ inLocale(row.row.paper, 'title', locale) }}</bdi></OpenableName>
              </p>
            </template>
            <template #aside="{ row }"><MoneyText class="amount" :value="row.row.amount" :currency="row.row.currency" /></template>
            <template v-if="mayRecord" #acts="{ row }">
              <UiButton v-if="row.row.paper === null" size="sm" @click="act.addProof(row.row)">{{ t('legal.taxLedger.pay.addProof') }}</UiButton>
              <UiButton size="sm" variant="ghost" @click="act.takeBack(row.row)">{{ t('legal.taxLedger.pay.takeBack') }}</UiButton>
            </template>
          </RowList>
          <NothingYet v-else :text="t('legal.taxLedger.pay.none')">
            <UiButton v-if="mayRecord" size="sm" :loading="dialog.opening.value === 'pay'" @click="act.pay()">{{ t('legal.taxLedger.pay.record') }}</UiButton>
          </NothingYet>
        </PageSection>

        <PageSection :title="t('legal.taxLedger.refund.title')" :subtitle="claims.length > 0 ? t('legal.taxLedger.refund.note') : null">
          <template v-if="mayRecord && claims.length > 0" #actions><UiButton size="sm" :loading="dialog.opening.value === 'refund'" @click="act.askBack()">{{ t('legal.taxLedger.refund.record') }}</UiButton></template>
          <RowList v-if="claims.length > 0" :rows="claims">
            <template #within="{ row }">
              <ol class="steps">
                <li v-for="step in row.steps" :key="step.key">{{ isolateFigures(step.line) }}<bdi v-if="step.note" class="steps__note">{{ step.note }}</bdi></li>
              </ol>
            </template>
            <template #aside="{ row }"><MoneyText class="amount" :value="row.row.amount" :currency="row.row.currency" /></template>
            <template v-if="mayRecord" #acts="{ row }"><UiButton v-if="row.row.may_become.length > 0" size="sm" @click="act.step(row.row)">{{ t('legal.taxLedger.refund.step') }}</UiButton></template>
          </RowList>
          <NothingYet v-else :text="t('legal.taxLedger.refund.none')">
            <UiButton v-if="mayRecord" size="sm" :loading="dialog.opening.value === 'refund'" @click="act.askBack()">{{ t('legal.taxLedger.refund.record') }}</UiButton>
          </NothingYet>
        </PageSection>

        <ExplainNotes :title="t('legal.taxLedger.balances.kinds')" :notes="kindNotes" />
      </template>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.asof { max-width: 62ch; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.asof strong { color: var(--text); }
.asof p { margin: 0; }
.tax { display: inline-flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); }
/* A row says several things of one tax, and its figures belong to the first of them. */
.balances :deep(td) { vertical-align: top; }
.remark { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin: var(--space-2) 0 0; }
.acts__go, .proof a { color: var(--brand-ink); text-decoration-line: underline; font-size: var(--type-1); font-weight: 500; }
.proof { margin: var(--space-1) 0 0; }
.away { display: block; font-size: var(--type-1); }
.quiet { color: var(--text-muted); }
.amount { font-size: var(--type-1); font-weight: 500; color: var(--text); }
.steps { display: grid; gap: var(--space-1); margin: var(--space-2) 0 0; padding-inline-start: var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.steps__note { display: block; color: var(--text); }
</style>
