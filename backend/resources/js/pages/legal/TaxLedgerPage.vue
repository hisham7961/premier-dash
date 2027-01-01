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
import BooksAndRules from '../../components/legal/tax/BooksAndRules.vue';
import BookPicker from '../../components/legal/filings/BookPicker.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import DaysAway from '../../components/legal/DaysAway.vue';
import FigureText from '../../components/ui/FigureText.vue';
import LatenessList from '../../components/legal/tax/LatenessList.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListAndReading from '../../components/layout/ListAndReading.vue';
import NoteLine from '../../components/ui/NoteLine.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import RegisterAtRest from '../../components/legal/tax/RegisterAtRest.vue';
import RowLine from '../../components/layout/RowLine.vue';
import TaxAskedBack from '../../components/legal/tax/TaxAskedBack.vue';
import TaxEvents from '../../components/legal/tax/TaxEvents.vue';
import TaxInLedger from '../../components/legal/tax/TaxInLedger.vue';
import TaxLedgerTabs from '../../components/legal/tax/TaxLedgerTabs.vue';
import TaxPaid from '../../components/legal/tax/TaxPaid.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import { taxLedger as api } from '../../api/endpoints.js';
import { balanceRemarks } from '../../components/legal/tax/balanceRemarks.js';
import { useInAddress } from '../../composables/useInAddress.js';
import { useDialog } from '../../composables/useDialog.js';
import { useEntityBooks } from '../../composables/useEntityBooks.js';
import { useEntityResource, useFilingPeriod, useLegalView } from '../../composables/useLegalScope.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { useSettlementActs } from '../../components/legal/tax/useSettlementActs.js';
import { inLocale } from '../../lib/bilingual.js';
import { EVERY } from '../../lib/everyCompany.js';
import { filingPeriodLabel } from '../../lib/filingPeriods.js';
import { formatDate, formatNumber } from '../../lib/format.js';
import { today } from '../../lib/legalRisk.js';
import { isAvailable, isRange } from '../../lib/metric.js';
import { decimalSign } from '../../lib/money.js';
import { onSignal } from '../../lib/signal.js';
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

/* ── Tax by tax ────────────────────────────────────────────────────────────────────────── */

const owes = (row) => isAvailable(row.outstanding) && decimalSign(row.outstanding.value) > 0;

const place = (row) => `${row.place.id} ${row.tax}`;
const days = (row) => `${place(row)} ${row.period.from} ${row.period.to}`;
/** Whatever is on record of a tax stands with it: with the very days it was written down for, or with the first of that tax. */
const holds = computed(() => {
    const rows = found.value.balances;
    const kept = new Map(rows.map((row) => [days(row), { payments: [], events: [], claims: [], late: [] }]));
    const rest = { payments: [], events: [], claims: [], late: [] };
    const put = (kind, all) => all.forEach((one) => {
        const of = kept.get(days(one)) ?? kept.get(days(rows.find((row) => place(row) === place(one)) ?? one)) ?? rest;
        of[kind].push(one);
    });
    put('payments', found.value.payments);
    put('events', found.value.events ?? []);
    put('claims', found.value.claims);
    if (asOf.value === null) put('late', late.value?.data.late ?? []);

    return { kept, rest };
});
/** The answer about lateness, of these taxes alone. */
const lateOf = (rows) => (rows.length > 0 ? { ...late.value, data: { ...late.value.data, late: rows } } : null);

const dayOf = (row) => row.owed_on ?? row.due_on;
/** Late before what is still to come, a day before none, and what has no figure last. */
const byUrgency = (a, b) => Number(b.owes) - Number(a.owes) || Number(isAvailable(b.outstanding)) - Number(isAvailable(a.outstanding))
    || (a.due_on ?? '9999').localeCompare(b.due_on ?? '9999');
const balances = computed(() => found.value.balances.map((row) => {
    const kept = holds.value.kept.get(days(row));

    return {
        ...row,
        ...kept,
        late: lateOf(kept.late),
        id: `${row.place.id}.${row.tax}.${row.period.from}.${row.period.to}`,
        name: named(row),
        owes: owes(row),
        // The day it was assessed for, or the day of a penalty, where that is what is left.
        due_on: dayOf(row),
        isLate: owes(row) && !row.duty?.untold && dayOf(row) !== null && dayOf(row) < (asOf.value ?? today()),
        remarks: balanceRemarks(row, { t, tn, locale: locale.value, period: period.value }),
    };
}).toSorted(byUrgency));
const open = useInAddress('open');
const owed = computed(() => balances.value.filter((row) => row.owes));
/** Nobody recorded a payment, or no document shows it. That is not a payment of nought. */
const nonePaid = (row) => (row.paid.reason === 'nobody_recorded_it' ? t(row.said_paid ? 'legal.taxLedger.balances.noneShown' : 'legal.taxLedger.balances.nonePaid') : null);
/** What kind of liability it is stands on the rows only where they differ in it. */
const kindsDiffer = computed(() => new Set(balances.value.map(({ kind }) => kind?.key)).size > 1);
/** What leads: the tax that wants its money first. */
const first = computed(() => owed.value[0] ?? null);
const second = computed(() => owed.value[1] ?? null);
/** Where the first has no day, the day that comes first of the others is said, by its own name. */
const nextDay = computed(() => (first.value?.due_on ? null : balances.value.filter((row) => row.due_on).toSorted((a, b) => a.due_on.localeCompare(b.due_on))[0] ?? null));

/** The most one rule could charge so far, or an authority has charged. Two rules on one delay are often one or the other, so there is no sum. */
const costs = computed(() => (asOf.value === null ? late.value?.data.late ?? [] : [])
    .flatMap((row) => [
        ...row.charged_by_an_authority.map((charge) => ({ metric: charge.figure, name: inLocale(charge, 'label', locale.value), isCharged: true })),
        ...row.delays.flatMap(({ charges }) => charges.map((rule) => ({ metric: rule.figure, name: inLocale(rule, 'title', locale.value) }))),
    ])
    .filter(({ metric }) => isAvailable(metric) || isRange(metric)));
const cost = computed(() => costs.value.toSorted((a, b) => Number(b.isCharged ?? false) - Number(a.isCharged ?? false) || Number(b.metric.value ?? b.metric.high ?? 0) - Number(a.metric.value ?? a.metric.high ?? 0))[0] ?? null);

const kindNotes = computed(() => (found.value.kinds ?? []).map((kind) => `${inLocale(kind, 'label', locale.value)}: ${inLocale(kind, 'note', locale.value)}`));

const standing = computed(() => {
    const word = (key, tone, ...more) => ({ word: t(`legal.taxLedger.standing.${key}`), why: [t(`legal.taxLedger.standing.${key}Why`), ...more].join(' '), tone });
    const someEnded = balances.value.some((row) => isAvailable(row.removed));
    const open = balances.value.filter((row) => !isAvailable(row.outstanding)).length;
    const overdue = owed.value.filter((row) => row.isLate).length;
    const count = (n) => ({ n: formatNumber(n, { locale: locale.value }) });
    const alsoUnknown = open > 0 ? [tn('legal.taxLedger.standing.alsoUnknown', open, count(open))] : [];

    if (balances.value.length === 0) return word('none', 'neutral');
    if (owed.value.length > 0) {
        return {
            word: tn('legal.taxLedger.standing.owed', owed.value.length, count(owed.value.length)),
            why: [t('legal.taxLedger.standing.owedWhy'), ...(overdue > 0 ? [tn('legal.taxLedger.standing.alsoLate', overdue, count(overdue))] : []), ...alsoUnknown].join(' '),
            tone: overdue > 0 ? 'danger' : 'warning',
        };
    }
    if (open === balances.value.length) return word('unknown', 'warning');

    const settled = word('settled', open > 0 ? 'neutral' : 'positive', ...alsoUnknown);

    return someEnded ? { ...settled, why: [t('legal.taxLedger.standing.endedWhy'), ...alsoUnknown].join(' ') } : settled;
});
/* ── What is on record of a tax that has no row ────────────────────────────────────────── */

const rest = computed(() => holds.value.rest);
const hasRest = computed(() => Object.values(rest.value).some((rows) => rows.length > 0));
/** What nobody wrote down for this period at all, said once and together. */
const none = computed(() => [['payments', 'pay'], ['events', 'event'], ['claims', 'refund']].filter(([key]) => found.value[key]?.length === 0).map(([, kind]) => t(`legal.taxLedger.${kind}.none`)));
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

        <LeadArea v-if="first" form="step" :label="first.name" :period="filingPeriodLabel(period, t)" :metric="first.outstanding" :finding="t('legal.taxLedger.balances.outstanding')">
          <BooksAndRules
            :led="first.outstanding"
            :rows="[{ key: 'due', name: t('legal.taxLedger.balances.due'), metric: first.due, open: first.basis === 'worked_out' }, { key: 'paid', name: t('legal.taxLedger.balances.paid'), metric: first.paid, said: nonePaid(first) }]"
            :gap="isAvailable(first.paid) ? { label: t('legal.taxLedger.balances.outstanding'), metric: first.outstanding } : null"
          />
          <template #beside="{ grips }">
            <Tile v-bind="onSignal(mayRecord)" :title="t('legal.taxLedger.balances.dueOn')" :grips="grips">
              <template v-if="first.due_on"><p class="large">{{ day(first.due_on) }}</p><p class="says"><DaysAway :on="first.due_on" /></p></template>
              <p v-else class="says">{{ t('legal.taxLedger.balances.noDay') }}</p>
              <UiButton v-if="mayRecord" class="act" variant="primary" @click="act.pay(first)">{{ t('legal.taxLedger.pay.record') }}</UiButton>
            </Tile>
          </template>
          <template #others>
            <Tile v-if="second" :title="second.name" hue="graphite">
              <p class="large"><FigureText :metric="second.outstanding" /></p>
              <p class="says">{{ second.due_on ? day(second.due_on) : t('legal.taxLedger.balances.noDay') }}</p>
            </Tile>
            <Tile v-if="cost" :title="t('legal.taxLedger.late.title')" hue="coral">
              <p class="large"><FigureText :metric="cost.metric" /></p>
              <p class="says">{{ cost.name }}. {{ cost.isCharged ? t('legal.taxLedger.late.imposed') : inLocale(late.data, 'label', locale) }}</p>
            </Tile>
            <Tile v-if="nextDay && !second && !cost" :title="nextDay.name" hue="graphite">
              <p class="large">{{ day(nextDay.due_on) }}</p>
              <p class="says"><DaysAway :on="nextDay.due_on" /></p>
            </Tile>
            <Tile v-else-if="!second && !cost" :title="standing.word" hue="graphite"><p class="says">{{ standing.why }}</p></Tile>
          </template>
        </LeadArea>
        <LeadArea v-else :label="t('legal.taxLedger.lead')" :period="filingPeriodLabel(period, t)" :statement="standing.word" :finding="standing.why" nothing>
          <template #begin><UiButton v-if="mayRecord" :loading="dialog.opening.value === 'pay'" @click="act.pay()">{{ t('legal.taxLedger.pay.record') }}</UiButton></template>
        </LeadArea>
        <NoteLine v-if="first && (second || cost || nextDay)" marked :notes="[`${standing.word}. ${standing.why}`]" />

        <ListAndReading v-if="balances.length > 0" v-model:chosen="open" :items="balances" :told="[first?.id, second?.id]" :label="t('legal.taxLedger.balances.title')" :name-of="(row) => row.name">
          <template #item="{ item: row }">
            <RowLine
              :name="row.name" :day="row.due_on" :when="row.due_on ? day(row.due_on) : null" :figure-label="t('legal.taxLedger.balances.outstanding')"
              :standing="[row.isLate && t('legal.taxLedger.each.late'), kindsDiffer && row.kind && { word: inLocale(row.kind, 'label', locale), rests: true }]"
            ><FigureText :metric="row.outstanding" /></RowLine>
          </template>
          <template #reading="{ item: row }"><TaxInLedger :row="row" :act="act" :may="mayRecord" :has-entries="book.id !== null" /></template>
        </ListAndReading>

        <PageSection v-if="hasRest" :title="t('legal.taxLedger.balances.others')">
          <TaxPaid v-if="rest.payments.length > 0" :payments="rest.payments" :named="named" :act="act" :may="mayRecord" />
          <TaxEvents v-if="rest.events.length > 0" :events="rest.events" :may="mayRecord" @take-back="act.takeBackChange" />
          <TaxAskedBack v-if="rest.claims.length > 0" :claims="rest.claims" :named="named" :act="act" :may="mayRecord" />
          <LatenessList v-if="rest.late.length > 0" :answer="lateOf(rest.late)" />
        </PageSection>

        <PageSection v-if="asOf === null && late === null && lateness.error.value" :title="t('legal.taxLedger.late.title')"><ResourceState :resource="lateness" :rows="1" /></PageSection>

        <NoteLine v-if="none.length > 0" :notes="none" />
        <div v-if="mayRecord" class="also">
          <span>{{ t('legal.taxLedger.balances.another') }}</span>
          <UiButton size="sm" :loading="dialog.opening.value === 'pay'" @click="act.pay()">{{ t('legal.taxLedger.pay.record') }}</UiButton>
          <UiButton size="sm" :loading="dialog.opening.value === 'change'" @click="act.change()">{{ t('legal.taxLedger.event.record') }}</UiButton>
          <UiButton size="sm" :loading="dialog.opening.value === 'refund'" @click="act.askBack()">{{ t('legal.taxLedger.refund.record') }}</UiButton>
        </div>

        <ExplainNotes :title="t('legal.taxLedger.balances.kinds')" :notes="found.events ? [...kindNotes, t('legal.taxLedger.event.note')] : kindNotes" />
      </template>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.asof { max-width: 62ch; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.asof strong { color: var(--text); }
.asof p { margin: 0; }
.large { margin: 0; font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.says { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.says:has(+ .act) { margin-block-end: var(--space-4); }
.act { align-self: flex-start; margin-block-start: auto; }
.also { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); font-size: var(--type-1); color: var(--text-2); }
</style>
