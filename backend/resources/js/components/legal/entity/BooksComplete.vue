<script setup>
/*
 * How far the books a company keeps here are known to be complete: a year of months, each with how it
 * stands and why it stands no higher, and what somebody said to expect in them.
 *
 * A month is complete because of what its papers show and because a person says so. How many entries it
 * holds decides nothing, so no count is drawn.
 */
import { computed, reactive, ref } from 'vue';
import MonthEvidence from './MonthEvidence.vue';
import Paper from '../Paper.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import UiSelect from '../../UiSelect.vue';
import YearOfMonths from './YearOfMonths.vue';
import { entityRecord as api } from '../../../api/endpoints.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { monthName, TONES } from '../../../lib/ownBooks.js';
import { nameIn } from '../../../lib/legalRisk.js';
import { nameOf } from '../../../lib/entityWords.js';
import { useAbout, useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
const { entityId, dialog } = useEntityRecord();
const year = ref(null);
const months = useAbout((entity, signal) => api.booksComplete(entity, year.value ? { year: year.value } : {}, signal), () => year.value);
const meta = computed(() => months.data.value?.meta ?? null);
const opened = reactive(new Set());
const named = (one) => [one.name, one.code].filter(Boolean).join(' ');

/** What falls short is full, what nobody checked is hatched, and what is not there is an open edge. */
const MARKS = { partial: { look: 'full', hue: 'amber' }, unverified: { look: 'open', hue: 'amber' } };
const rows = computed(() => (months.data.value?.data ?? []).map((one) => ({
    key: one.month, month: one, name: monthName(one.month, locale.value),
    about: one.state === 'no_data' ? null : one.reasons.length > 0 && !one.approved_by ? nameOf(one.reasons[0], locale.value) : one.approved_by ? t('legal.books.hand.approvedBy', { who: nameIn(one.approved_by), on: formatDate(one.approved_at, locale.value) }) : null,
    state: nameOf(one.state_name, locale.value), tone: TONES[one.state], mark: MARKS[one.state],
})));

const often = (n) => (n === 1 ? t('legal.books.complete.everyMonth') : tn('legal.books.complete.every', n, { n: formatNumber(n, { locale: locale.value }) }));
const kindOf = (one) => t(`legal.books.complete.kinds.${one.kind}`);
const expected = computed(() => (meta.value?.expected ?? []).map((one) => ({
    key: one.id, one, name: named(one),
    about: [t('legal.books.complete.expects', { what: kindOf(one), often: often(one.every_months) }), t('legal.books.complete.since', { month: monthName(one.from, locale.value) }),
        one.until ? t('legal.books.complete.until', { month: monthName(one.until, locale.value) }) : null, one.said_by ? t('legal.record.byOn', { who: nameIn(one.said_by), on: formatDate(one.said_at, locale.value) }) : null],
})));
const proposed = computed(() => (meta.value?.proposed ?? []).map((one) => ({
    key: `${one.kind} ${one.code} ${one.name}`, one, name: named(one),
    about: [t('legal.books.complete.expects', { what: kindOf(one), often: often(one.every_months) }), tn('legal.books.complete.seenIn', one.in_months, { n: formatNumber(one.in_months, { locale: locale.value }) })],
})));

const chosen = () => (months.data.value?.data ?? []).map(({ month }) => ({ value: month, label: monthName(month, locale.value) }));
/** Said by a person each time: what the earlier months held is only where the form starts. */
const expect = (from = null) => dialog.ask({
    title: t('legal.books.complete.expect'), body: t('legal.books.complete.expectBody'), action: t('legal.books.complete.expect'), said: t('legal.books.complete.expectSaid'),
    fields: [
        { key: 'kind', type: 'choice', label: t('legal.books.complete.kind'), start: from?.kind ?? '', required: true, wide: true, options: ['entry', 'balance'].map((value) => ({ value, label: t(`legal.books.complete.kinds.${value}`) })) },
        { key: 'name', type: 'text', label: t('legal.books.account'), start: from?.name ?? '', wide: true },
        { key: 'code', type: 'text', label: t('legal.books.entry.code'), start: from?.code ?? '' },
        { key: 'every_months', type: 'choice', label: t('legal.books.complete.often'), start: String(from?.every_months ?? 1), required: true, options: [1, 2, 3, 6, 12].map((n) => ({ value: String(n), label: often(n) })) },
        { key: 'from', type: 'choice', label: t('legal.books.complete.first'), hint: t('legal.books.complete.firstHint'), start: from?.from ?? '', required: true, options: from?.from && !chosen().some(({ value }) => value === from.from) ? [{ value: from.from, label: monthName(from.from, locale.value) }, ...chosen()] : chosen() },
    ],
    send: (sent) => api.expectInBooks(entityId.value, { ...sent, every_months: Number(sent.every_months) }),
});
const noLonger = (one) => dialog.ask({
    title: t('legal.books.complete.noLonger'), about: named(one), note: t('legal.books.complete.expects', { what: kindOf(one), often: often(one.every_months) }), body: t('legal.books.complete.noLongerBody'), action: t('legal.books.complete.noLonger'),
    fields: [
        { key: 'last_month', type: 'choice', label: t('legal.books.complete.last'), hint: t('legal.books.complete.lastHint'), options: chosen() },
        { key: 'reason', type: 'text', label: t('legal.shared.why'), required: true, wide: true },
    ],
    send: (sent) => api.expectNoLonger(entityId.value, one.id, sent),
});
</script>

<template>
  <Paper v-if="months.state.value !== 'forbidden'" :title="t('legal.books.complete.title')" :subtitle="t('legal.books.complete.body')">
    <ResourceState :resource="months" :rows="4">
      <label v-if="meta.years.length > 1" class="complete__year">
        <span>{{ t('legal.books.months.year') }}</span>
        <UiSelect :model-value="meta.year" :options="meta.years.map((one) => ({ value: one, label: String(one) }))" @update:model-value="year = Number($event)" />
      </label>
      <YearOfMonths v-if="rows.length > 0" v-slot="{ row }" :rows="rows" wrong-first @opened="opened.add($event.key)">
        <MonthEvidence v-if="opened.has(row.key)" :month="row.key" :rights="meta.rights" :expected="meta.expected" :accounts="meta.accounts" :currency="meta.currency" />
      </YearOfMonths>
      <p v-else class="complete__none">{{ t('legal.books.months.none') }}</p>

      <div class="complete__expected">
        <header class="complete__head">
          <h3 class="complete__name">{{ t('legal.books.complete.expected') }}</h3>
          <UiButton v-if="meta.rights.review" size="sm" @click="expect()">{{ t('legal.books.complete.expect') }}</UiButton>
        </header>
        <RowList v-if="expected.length > 0" :rows="expected">
          <template v-if="meta.rights.review" #acts="{ row }"><UiButton size="sm" variant="ghost" @click="noLonger(row.one)">{{ t('legal.books.complete.noLonger') }}</UiButton></template>
        </RowList>
        <p v-else class="complete__none">{{ t('legal.books.complete.noneExpected') }}</p>
        <template v-if="proposed.length > 0">
          <h3 class="complete__name complete__name--after">{{ t('legal.books.complete.proposed') }}</h3>
          <RowList :rows="proposed">
            <template v-if="meta.rights.review" #acts="{ row }"><UiButton size="sm" @click="expect(row.one)">{{ t('legal.books.complete.expectThis') }}</UiButton></template>
          </RowList>
        </template>
      </div>
    </ResourceState>
  </Paper>
</template>

<style scoped>
.complete__year { display: grid; grid-template-columns: auto minmax(0, 9rem); align-items: center; gap: var(--space-2); margin-block-end: var(--space-3); font-size: var(--type-1); color: var(--text-muted); justify-content: start; }
.complete__none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.complete__expected { margin-block-start: var(--space-4); }
.complete__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2); margin-block-end: var(--space-2); }
.complete__name { margin: 0; font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text); }
.complete__name--after { margin-block: var(--space-4) var(--space-2); }
</style>
