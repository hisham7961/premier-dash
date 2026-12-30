<script setup>
/*
 * What stands between the profit in the books and the profit that is taxed, for one period of one
 * set of books: what is put back, what is left out, and what nobody has settled yet.
 *
 * The books stand in the middle of the drawing, with what is put back on one side of them and what is left out on the other. The first
 * thing nobody has settled is on the signal.
 *
 * An adjustment counts for its own period only, so the page says where there are others. Where more
 * than one place taxes the profit, each has its own part of it, and that is settled here too.
 */
import { computed } from 'vue';
import BookPicker from '../../components/legal/filings/BookPicker.vue';
import EitherWay from '../../components/legal/filings/EitherWay.vue';
import FilingsTabs from '../../components/legal/filings/FilingsTabs.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import MoneyText from '../../components/MoneyText.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PlacesOfProfit from '../../components/legal/filings/PlacesOfProfit.vue';
import RegisterAtRest from '../../components/legal/tax/RegisterAtRest.vue';
import ResourceState from '../../components/ResourceState.vue';
import RowList from '../../components/legal/RowList.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import OpenableLink from '../../components/legal/OpenableLink.vue';
import { isolateFigures } from '../../components/figureText.js';
import { taxAdjustments as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useEntityBooks } from '../../composables/useEntityBooks.js';
import { useEntityResource, useFilingPeriod } from '../../composables/useLegalScope.js';
import { useResting } from '../../composables/useResting.js';
import { asWritten, inLocale, inOneLine } from '../../lib/bilingual.js';
import { formatDate } from '../../lib/format.js';
import { decimalsOf, formatPercent } from '../../lib/money.js';
import { onSignal } from '../../lib/signal.js';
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

const recordedParts = computed(() => parts.value.filter(({ rows }) => rows.length > 0));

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
const sides = computed(() => parts.value.map(({ direction, rows }) => ({
    direction, title: t(`legal.filing.adjustments.${direction}.title`), about: t(`legal.filing.adjustments.${direction}.body`), none: t(`legal.filing.adjustments.${direction}.none`),
    rows: rows.map(({ key, name, row, settled }) => ({ key, name, value: row?.amount ?? null, currency: row?.currency, isOpen: !settled })),
})));
/** The first thing that keeps the taxable profit unknown: a rule nobody answered, an adjustment with a gap, or a place. */
const first = computed(() => {
    for (const { direction, rows } of parts.value) {
        const row = rows.find(({ settled }) => !settled);
        if (row) return { direction, rule: row.rule ?? null, name: row.name, why: row.about.find((line) => line?.tone === 'danger')?.text ?? row.about.find(Boolean) };
    }
    const place = places.value.find((one) => one.is_open);

    return place ? { name: inLocale(place, 'name', locale.value), why: inLocale(place, 'why', locale.value) ?? t('legal.filing.adjustments.places.unsettledWhy') } : null;
});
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
        about: inOneLine([asWritten(book.value.name), inLocale(found.value.period, 'name', locale.value)], locale.value),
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
    about: row.name,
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
        <LeadArea form="step" :label="t('legal.filing.adjustments.lead')" :period="inLocale(found.period, 'name', locale)" :statement="standing.word" :finding="standing.why">
          <EitherWay :sides="sides">
            <template v-if="mayRecord" #act="{ side }"><UiButton size="sm" @click="record(side.direction)">{{ t(`legal.filing.adjustments.${side.direction}.record`) }}</UiButton></template>
          </EitherWay>
          <template v-if="first || elsewhere.length > 0" #beside="{ grips }">
            <Tile v-bind="onSignal(first && mayRecord)" :title="first ? t('legal.filing.adjustments.places.open') : t('legal.filing.books')" :grips="grips">
              <template v-if="first">
                <p class="large"><bdi>{{ first.name }}</bdi></p>
                <p class="says">{{ isolateFigures(first.why) }}</p>
                <UiButton v-if="mayRecord && first.rule" class="act" variant="primary" size="sm" @click="record(first.direction, first.rule)">{{ t('legal.filing.adjustments.record') }}</UiButton>
              </template>
              <p v-else class="large"><bdi>{{ book.name }}</bdi></p>
            </Tile>
          </template>
          <template #others>
            <Tile :title="elsewhere.length > 0 ? t('legal.filing.adjustments.elsewhere') : t('legal.filing.books')" hue="sky">
              <p v-if="elsewhere.length > 0" class="others">
                <template v-for="other in elsewhere" :key="other.name">
                  <button v-if="other.key" type="button" class="others__one" @click="choosePeriod(other.key)">{{ other.name }}</button>
                  <span v-else class="others__one others__one--plain">{{ other.name }}</span>
                </template>
              </p>
              <p v-if="first || elsewhere.length === 0" :class="elsewhere.length > 0 ? 'says' : 'large'"><template v-if="elsewhere.length > 0">{{ t('legal.filing.books') }}{{ ' ' }}</template><bdi>{{ book.name }}</bdi></p>
            </Tile>
          </template>
        </LeadArea>

        <Sheet v-if="recordedParts.length > 0" :title="t('legal.filing.tabs.adjustments')" quiet>
          <div class="both" :class="{ 'both--two': recordedParts.length > 1 }">
            <SheetPart v-for="{ direction, rows } in recordedParts" :key="direction" :title="t(`legal.filing.adjustments.${direction}.title`)">
              <RowList bare :rows="rows">
                <template #aside="{ row }"><MoneyText v-if="row.row && row.row.amount !== null" class="amount" :value="row.row.amount" :currency="row.row.currency" /></template>
                <template v-if="mayRecord" #acts="{ row }">
                  <UiButton v-if="row.rule" size="sm" @click="record(direction, row.rule)">{{ t('legal.filing.adjustments.record') }}</UiButton>
                  <UiButton v-else size="sm" variant="ghost" @click="takeOut(row.row)">{{ t('legal.filing.adjustments.takeOut') }}</UiButton>
                </template>
              </RowList>
            </SheetPart>
          </div>
        </Sheet>

        <PlacesOfProfit
          v-if="places.length > 0"
          :entity-id="entityId"
          :places="places"
          :measures="found.measures ?? []"
          :of="madeFor"
          :currency="book.currency"
          :may-record="mayRecord"
          :led="first?.why"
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
.large { margin: 0; font-size: var(--figure-middle); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.says { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.act { align-self: flex-start; margin-block-start: auto; }
.others { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-4); margin: 0; }
.others__one { min-height: 32px; padding: 0; border: 0; background: none; color: inherit; font: inherit; font-size: var(--figure-small); font-weight: var(--weight-lead); text-decoration: underline; text-underline-offset: 4px; cursor: pointer; }
.others__one--plain { display: inline-flex; align-items: center; text-decoration: none; cursor: auto; }
.both { display: grid; }
@media (min-width: 1100px) { .both--two { grid-template-columns: 1fr 1fr; } }
.amount { font-size: var(--type-3); font-weight: var(--weight-figure); color: var(--text); }
.note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.note a { color: inherit; font-weight: var(--weight-name); }
</style>
