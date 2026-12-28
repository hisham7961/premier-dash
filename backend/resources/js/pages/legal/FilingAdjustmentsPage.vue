<script setup>
/*
 * What stands between the profit in the books and the profit that is taxed, for one period of one
 * set of books: what is put back, what is left out, and what nobody has settled yet.
 *
 * An adjustment counts for its own period only, so the page says where there are others. Where more
 * than one place taxes the profit, each has its own part of it, and that is settled here too.
 */
import { computed } from 'vue';
import BookPicker from '../../components/legal/filings/BookPicker.vue';
import FactList from '../../components/legal/FactList.vue';
import FilingsTabs from '../../components/legal/filings/FilingsTabs.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import MoneyText from '../../components/MoneyText.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import PlacesOfProfit from '../../components/legal/filings/PlacesOfProfit.vue';
import RegisterAtRest from '../../components/legal/tax/RegisterAtRest.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowList from '../../components/legal/RowList.vue';
import StandingLead from '../../components/legal/StandingLead.vue';
import UiButton from '../../components/UiButton.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import { taxAdjustments as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useEntityBooks } from '../../composables/useEntityBooks.js';
import { useEntityResource, useFilingPeriod } from '../../composables/useLegalScope.js';
import { useResting } from '../../composables/useResting.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { formatDate } from '../../lib/format.js';
import { decimalsOf, formatPercent } from '../../lib/money.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const DIRECTIONS = ['added_back', 'left_out'];

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const { entityId, books, book, closed, choose, readInReports } = useEntityBooks();
const { periods, period, choose: choosePeriod } = useFilingPeriod();

const list = useEntityResource(
    async (entity, signal) => (book.value === null
        ? { data: null }
        : api.list(entity, { company_id: book.value.id, from: period.value.from, to: period.value.to }, signal)),
    () => `${book.value?.id} ${period.value.key}`,
);
const found = computed(() => list.data.value?.data ?? null);
const dialog = useDialog(() => list.load());
// Turned off, what is on record is read and nothing is put on it or taken off.
const rests = useResting('filings');
const mayRecord = computed(() => !rests.value && auth.can('tax.prepare_calculations'));

/* ── One line each ─────────────────────────────────────────────────────────────────────── */

const under = (rule, row) => rule.key === row.rule_key && rule.jurisdiction_id === row.jurisdiction_id;
const late = (text) => ({ text, tone: 'danger' });

function recorded(row, rule) {
    const name = rule && inLocale(rule, 'title', locale.value);

    return {
        key: row.id,
        row,
        name: row.name,
        quote: row.basis,
        settled: rule !== null && !rule.why && row.amount !== null,
        about: [
            rule === null && late(t(row.rule_key ? 'legal.filing.adjustments.notInForce' : 'legal.filing.adjustments.noRule')),
            rule?.why && t('legal.filing.adjustments.under', { rule: name }),
            rule?.why && late(inLocale(rule, 'why', locale.value)),
            rule && !rule.why && t('legal.filing.adjustments.counts', { rule: name, share: formatPercent(rule.rate, { locale: locale.value, decimals: decimalsOf(rule.rate, 0) }) }),
            row.amount === null && late(t('legal.filing.adjustments.noAmount')),
            t('legal.filing.adjustments.by', { name: asWritten(row.recorded_by), date: formatDate(row.recorded_at, locale.value) }),
        ],
    };
}

/** An approved rule nobody has answered for the period. That there was nothing has to be said too. */
const unanswered = (rule) => ({
    key: `rule ${rule.jurisdiction_id} ${rule.key}`,
    rule,
    name: inLocale(rule, 'title', locale.value),
    settled: false,
    about: [rule.why ? late(inLocale(rule, 'why', locale.value)) : t('legal.filing.adjustments.unanswered')],
    state: t('legal.filing.adjustments.open'),
    tone: 'warning',
});

const parts = computed(() => DIRECTIONS.map((direction) => {
    const rows = found.value.adjustments.filter((row) => row.direction === direction);
    const rules = found.value.rules[direction];

    return {
        direction,
        rows: [
            ...rows.map((row) => recorded(row, rules.find((rule) => under(rule, row)) ?? null)),
            ...rules.filter((rule) => !rows.some((row) => under(rule, row))).map(unanswered),
        ],
    };
}));

/** Where the profit is taxed in more than one place. A business in one place has none of it. */
const places = computed(() => found.value.places ?? []);
const madeFor = computed(() => ({ company_id: book.value.id, period_from: period.value.from, period_to: period.value.to }));

/* ── What it comes to ──────────────────────────────────────────────────────────────────── */

const standing = computed(() => {
    const all = parts.value.flatMap(({ rows }) => rows);
    const open = all.filter(({ settled }) => !settled).length;

    if (open === 0 && places.value.some((place) => place.is_open)) {
        return { word: t('legal.filing.adjustments.places.unsettled'), why: t('legal.filing.adjustments.places.unsettledWhy'), tone: 'warning' };
    }
    if (all.length === 0) return { word: t('legal.filing.adjustments.none'), why: t('legal.filing.adjustments.noneWhy'), tone: 'neutral' };
    if (open === 0) return { word: t('legal.filing.adjustments.settled'), why: t('legal.filing.adjustments.settledWhy'), tone: 'positive' };

    return { word: tn('legal.filing.adjustments.unsettled', open), why: t('legal.filing.adjustments.unsettledWhy'), tone: 'warning' };
});
const facts = computed(() => [
    { key: 'period', label: t('legal.filing.period'), value: inLocale(found.value.period, 'name', locale.value) },
    { key: 'books', label: t('legal.filing.books'), value: book.value.name },
]);
/** The other periods with adjustments of their own, and the way to those this page can show. */
const elsewhere = computed(() => found.value.elsewhere.map((other) => ({
    name: inLocale(other, 'name', locale.value),
    key: periods.find(({ from, to }) => from === other.from && to === other.to)?.key ?? null,
})));

/* ── Recording one, and taking one out ─────────────────────────────────────────────────── */

function record(direction, rule = null) {
    const rules = found.value.rules[direction];
    const places = new Set(rules.map(({ jurisdiction_id: place }) => place)).size > 1;
    const called = (one) => [inLocale(one, 'title', locale.value), places && inLocale(one, 'place', locale.value)].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ');

    dialog.ask({
        title: t(`legal.filing.adjustments.${direction}.record`),
        action: t('legal.filing.adjustments.record'),
        body: rules.length === 0 ? t('legal.filing.adjustments.noRulesYet') : null,
        fields: [
            { key: 'name', type: 'text', label: t('legal.filing.adjustments.what'), required: true, wide: true, start: rule === null ? undefined : inLocale(rule, 'title', locale.value) },
            ...(rules.length === 0 ? [] : [{
                key: 'rule', type: 'choice', label: t('legal.filing.adjustments.rule'), placeholder: t('legal.filing.adjustments.ruleUnknown'),
                options: rules.map((one, index) => ({ value: String(index), label: called(one) })), start: rule === null ? undefined : String(rules.indexOf(rule)),
            }]),
            { key: 'amount', type: 'number', label: book.value.currency ? t('app.inCurrency', { label: t('legal.filing.adjustments.amount'), currency: book.value.currency }) : t('legal.filing.adjustments.amount'), hint: t('legal.filing.adjustments.amountHint') },
            { key: 'basis', type: 'long', label: t('legal.filing.adjustments.basis'), hint: t('legal.filing.adjustments.basisHint'), required: true },
        ],
        said: t('legal.filing.adjustments.recorded'),
        send: ({ rule: at, ...body }) => api.record(entityId.value, {
            ...body,
            direction,
            ...madeFor.value,
            ...(at === undefined ? {} : { rule_key: rules[at].key, ...(rules[at].jurisdiction_id ? { jurisdiction_id: rules[at].jurisdiction_id } : {}) }),
        }),
    });
}

const takeOut = (row) => dialog.ask({
    title: t('legal.filing.adjustments.takeOut'),
    action: t('legal.filing.adjustments.takeOut'),
    body: t('legal.filing.adjustments.takeOutBody'),
    danger: true,
    fields: [{ key: 'reason', type: 'long', label: t('legal.filing.adjustments.why'), hint: t('legal.filing.adjustments.whyHint'), required: true }],
    said: t('legal.filing.adjustments.takenOut'),
    send: ({ reason }) => api.remove(row.id, reason),
});
</script>

<template>
  <LegalPage :title="t('legal.filing.tabs.adjustments')" :subtitle="t('legal.filing.adjustments.subtitle')" entity period>
    <template #choices><BookPicker :books="books" :book="book" @choose="choose" /></template>
    <FilingsTabs />
    <RegisterAtRest register="filings" />

    <ResourceState :resource="list" :rows="6">
      <NothingYet v-if="found === null" :text="t(closed ? 'legal.frame.closedBooks' : 'legal.filing.adjustments.noBooks')" />
      <template v-else>
        <StandingLead :label="t('legal.filing.adjustments.lead')" :standing="standing.word" :why="standing.why" :tone="standing.tone">
          <template v-if="elsewhere.length > 0" #answer>
            <p class="others">
              {{ t('legal.filing.adjustments.elsewhere') }}
              <template v-for="other in elsewhere" :key="other.name">
                <button v-if="other.key" type="button" class="others__one" @click="choosePeriod(other.key)">{{ other.name }}</button>
                <span v-else class="others__one others__one--plain">{{ other.name }}</span>
              </template>
            </p>
          </template>
          <FactList :facts="facts" />
        </StandingLead>

        <PageSection v-for="{ direction, rows } in parts" :key="direction" :title="t(`legal.filing.adjustments.${direction}.title`)" :subtitle="t(`legal.filing.adjustments.${direction}.body`)">
          <template v-if="mayRecord && rows.length > 0" #actions><UiButton size="sm" @click="record(direction)">{{ t(`legal.filing.adjustments.${direction}.record`) }}</UiButton></template>
          <RowList v-if="rows.length > 0" :rows="rows">
            <template #aside="{ row }"><MoneyText v-if="row.row && row.row.amount !== null" class="amount" :value="row.row.amount" :currency="row.row.currency" /></template>
            <template v-if="mayRecord" #acts="{ row }">
              <UiButton v-if="row.rule" size="sm" @click="record(direction, row.rule)">{{ t('legal.filing.adjustments.record') }}</UiButton>
              <UiButton v-else size="sm" variant="ghost" @click="takeOut(row.row)">{{ t('legal.filing.adjustments.takeOut') }}</UiButton>
            </template>
          </RowList>
          <NothingYet v-else :text="t(`legal.filing.adjustments.${direction}.none`)">
            <UiButton v-if="mayRecord" size="sm" @click="record(direction)">{{ t(`legal.filing.adjustments.${direction}.record`) }}</UiButton>
          </NothingYet>
        </PageSection>

        <PlacesOfProfit
          v-if="places.length > 0"
          :entity-id="entityId"
          :places="places"
          :measures="found.measures ?? []"
          :of="madeFor"
          :currency="book.currency"
          :may-record="mayRecord"
          @changed="list.load()"
        />

        <p v-if="auth.can('reports.view')" class="note">
          {{ t('legal.filing.adjustments.workedOut') }}
          <OpenableLink :to="{ name: 'reports', query: { report: 'corporate_tax' } }" @click="readInReports(period)">{{ t('legal.filing.adjustments.openReport') }}</OpenableLink>
        </p>
      </template>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.others { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); margin: var(--space-3) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.others__one { min-height: 32px; padding: 0; border: 0; background: none; color: var(--brand-ink); font: inherit; font-weight: 500; text-decoration: underline; cursor: pointer; }
.others__one--plain { display: inline-flex; align-items: center; color: var(--text); text-decoration: none; cursor: auto; }
.amount { font-size: var(--type-1); font-weight: 500; color: var(--text); }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.note a { color: var(--brand-ink); text-decoration-line: underline; font-weight: 500; }
</style>
