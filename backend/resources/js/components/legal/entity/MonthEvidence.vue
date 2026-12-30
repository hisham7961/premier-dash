<script setup>
/*
 * What one month of a company's books rests on: what was expected and whether it is there, what papers
 * say its accounts held, and what is noted as missing. Then what the reader may do about it.
 */
import { computed } from 'vue';
import FactList from '../FactList.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { amount, nameOf } from '../../../lib/entityWords.js';
import { entityRecord as api } from '../../../api/endpoints.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { nameIn, today } from '../../../lib/legalRisk.js';
import { monthName, paperName } from '../../../lib/ownBooks.js';
import { useAbout, useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';
import { inOneLine } from '../../../lib/bilingual.js';

const props = defineProps({
    month: { type: String, required: true },
    /** What the reader may do in these books, by the server's word. */
    rights: { type: Object, required: true },
    expected: { type: Array, required: true },
    accounts: { type: Array, required: true },
    currency: { type: String, default: null },
});

const { t, locale } = useI18n();
const { entityId, dialog, paper } = useEntityRecord();
const found = useAbout((entity, signal) => api.monthComplete(entity, props.month, signal), () => props.month);
const it = computed(() => found.data.value.data);
const words = computed(() => ({ t, locale: locale.value }));
const date = (value) => formatDate(value, locale.value);
const named = (one) => [one.name, one.code].filter(Boolean).join(' ');
const money = (value, currency) => amount(value, currency, locale.value);

const others = computed(() => (it.value.reasons ?? []).slice(it.value.approved_by ? 0 : 1));
const facts = computed(() => [
    { key: 'put', label: t('legal.books.complete.putBy'), value: nameIn(it.value.put_by) },
    { key: 'yes', label: t('legal.books.complete.approvedBy'), value: it.value.approved_by ? t('legal.record.byOn', { who: nameIn(it.value.approved_by), on: date(it.value.approved_at) }) : null, sentence: true },
].filter(({ value }) => value));
const expectations = computed(() => (it.value.items ?? []).map((one) => ({
    key: `${one.what} ${one.id}`, name: named(one), done: one.met,
    about: [t(`legal.books.complete.kinds.${one.what}`), one.accepted ? t('legal.books.complete.takenOn') : null],
})));
const balances = computed(() => it.value.balances.map((one) => ({
    key: one.id, one, name: named(one), amount: money(one.amount, one.currency),
    about: [
        t(`legal.books.complete.on.${one.side}`, { on: date(one.on) }),
        one.off_by ? { text: t('legal.books.complete.offBy', { amount: money(one.off_by, one.currency) }), tone: 'danger' } : null,
        one.document ? t('legal.books.entry.restsOn', { what: paperName(one.document, words.value) }) : null,
        t('legal.books.complete.enteredBy', { who: nameIn(one.entered_by) }),
    ],
    state: one.agrees === null ? null : t(one.agrees ? 'legal.books.complete.agrees' : 'legal.books.complete.differs'), tone: one.agrees ? 'positive' : 'warning',
})));
const GAPS = { open: 'warning', settled: 'positive', accepted: 'neutral' };
const gaps = computed(() => it.value.gaps.map((one) => ({
    key: one.id, one, name: one.what,
    about: [
        t('legal.books.complete.notedBy', { who: nameIn(one.opened_by) }),
        one.settled_how ? t('legal.books.complete.settledBy', { who: nameIn(one.settled_by), how: one.settled_how }) : null,
        one.accepted_because ? t('legal.books.complete.acceptedBy', { who: nameIn(one.accepted_by), why: one.accepted_because }) : null,
        one.accepted_until && !one.settled_how ? t('legal.books.complete.acceptedUntil', { on: date(one.accepted_until) }) : null,
    ],
    state: nameOf(one.state_name, locale.value), tone: GAPS[one.state],
})));

/** What is done to the month is told with its name, for the dialog lies over it. */
const ask = (name, fields, send, more = {}) => dialog.ask({ title: t(`legal.books.complete.${name}`), about: monthName(props.month, locale.value), body: t(`legal.books.complete.${name}Body`), action: t(`legal.books.complete.${name}`), fields, send, ...more });
/** One of several in the month: it is named, and the month stands under it. */
const of = (what) => ({ about: what, note: monthName(props.month, locale.value) });
const why = (key = 'reason') => ({ key, type: 'text', label: t('legal.shared.why'), required: true, wide: true });
const keyOf = ({ code, name }) => JSON.stringify([code, name]);
/** Accounts already in the books are chosen, so that their name is spelled as it is there. */
const show = () => ask('showBalance', [
    { key: 'account', type: 'choice', label: t('legal.books.account'), required: true, wide: true, options: props.accounts.map((one) => ({ value: keyOf(one), label: named(one) })) },
    { key: 'amount', type: 'money', label: t('legal.books.complete.held', { on: date(lastDay.value) }), currency: 'currency', startCurrency: props.currency ?? '', required: true },
    { key: 'side', type: 'choice', label: t('legal.books.complete.side'), hint: t('legal.books.complete.sideHint'), start: 'debit', required: true, options: ['debit', 'credit'].map((value) => ({ value, label: t(`legal.books.${value}`) })) },
    paper({ required: true, hint: t('legal.record.paperNeeded') }),
], ({ account, ...sent }) => {
    const [code, name] = JSON.parse(account);

    return api.showBalance(entityId.value, { ...sent, code, name, month: props.month });
});
const lastDay = computed(() => { const [y, m] = props.month.split('-').map(Number); return new Date(Date.UTC(y, m, 0)).toISOString().slice(0, 10); });
const gap = () => ask('noteGap', [
    { key: 'what', type: 'text', label: t('legal.books.complete.what'), required: true, wide: true },
    { key: 'about', type: 'choice', label: t('legal.books.complete.about'), wide: true, options: [
        ...props.expected.map((one) => ({ value: `expectation_id ${one.id}`, label: inOneLine([named(one), t(`legal.books.complete.kinds.${one.kind}`)], locale.value) })),
        ...it.value.balances.filter(({ agrees }) => agrees === false).map((one) => ({ value: `balance_id ${one.id}`, label: t('legal.books.complete.differsAt', { name: named(one) }) })),
    ] },
], ({ about, ...sent }) => {
    const [key, id] = about ? about.split(' ') : [];

    return api.noteGap(entityId.value, { ...sent, month: props.month, ...(key ? { [key]: Number(id) } : {}) });
});
const settle = (one) => ask('settle', [{ ...why('how'), label: t('legal.books.complete.how') }], (sent) => api.settleGap(entityId.value, one.id, sent), of(one.what));
const accept = (one) => ask('accept', [why(), { key: 'until', type: 'date', label: t('legal.books.complete.acceptUntil'), hint: t('legal.books.complete.acceptUntilHint'), min: today() }], (sent) => api.acceptGap(entityId.value, one.id, sent), of(one.what));
const takeBackBalance = (one) => ask('takeBackBalance', [why()], (sent) => api.takeBackBalance(entityId.value, one.id, sent), { danger: true, ...of(named(one)) });
const put = () => ask('put', [], () => api.putMonth(entityId.value, props.month));
const approve = () => ask('approve', [], () => api.approveMonth(entityId.value, props.month, { seen_digest: it.value.digest }));
const takeBack = () => ask('takeBack', [why()], (sent) => api.takeBackMonth(entityId.value, props.month, sent), { danger: true });
const writes = computed(() => props.rights.prepare || props.rights.review);
</script>

<template>
  <ResourceState :resource="found" :rows="3">
    <!-- The first of them stands beside the month, unless somebody has approved it all the same. -->
    <ul v-if="others.length > 0" class="month__why">
      <li v-for="one in others" :key="one.code">{{ isolateFigures(nameOf(one, locale)) }}</li>
    </ul>
    <p v-if="it.word_is_over" class="month__over">{{ t('legal.books.complete.wordIsOver') }}</p>
    <FactList v-if="facts.length > 0" :facts="facts" />

    <template v-if="expectations.length > 0">
      <h3 class="month__name">{{ t('legal.books.complete.expectedHere') }}</h3>
      <RowList :rows="expectations" />
    </template>
    <template v-if="balances.length > 0">
      <h3 class="month__name">{{ t('legal.books.complete.balances') }}</h3>
      <RowList :rows="balances">
        <template #aside="{ row }"><bdi class="month__amount">{{ row.amount }}</bdi></template>
        <template v-if="rights.prepare" #acts="{ row }"><UiButton size="sm" variant="ghost" @click="takeBackBalance(row.one)">{{ t('legal.books.complete.takeBackBalance') }}</UiButton></template>
      </RowList>
    </template>
    <template v-if="gaps.length > 0">
      <h3 class="month__name">{{ t('legal.books.complete.gaps') }}</h3>
      <RowList :rows="gaps">
        <template #acts="{ row }">
          <UiButton v-if="rights.review && row.one.state !== 'settled'" size="sm" variant="ghost" @click="settle(row.one)">{{ t('legal.books.complete.settle') }}</UiButton>
          <UiButton v-if="rights.approve && row.one.state === 'open'" size="sm" variant="ghost" @click="accept(row.one)">{{ t('legal.books.complete.accept') }}</UiButton>
        </template>
      </RowList>
    </template>

    <div class="month__acts">
      <UiButton v-if="it.may?.approve" size="sm" variant="primary" @click="approve">{{ t('legal.books.complete.approve') }}</UiButton>
      <UiButton v-if="it.may?.put" size="sm" variant="primary" @click="put">{{ t('legal.books.complete.put') }}</UiButton>
      <UiButton v-if="rights.prepare && accounts.length > 0" size="sm" @click="show">{{ t('legal.books.complete.showBalance') }}</UiButton>
      <UiButton v-if="writes" size="sm" variant="ghost" @click="gap">{{ t('legal.books.complete.noteGap') }}</UiButton>
      <UiButton v-if="it.may?.take_back" size="sm" variant="ghost" @click="takeBack">{{ t('legal.books.complete.takeBack') }}</UiButton>
    </div>
  </ResourceState>
</template>

<style scoped>
.month__why { display: grid; gap: var(--space-1); margin: 0 0 var(--space-3); padding-inline-start: var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.month__over { margin: 0 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.month__name { margin: var(--space-3) 0 var(--space-2); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-muted); }
.month__amount { font-size: var(--type-1); font-weight: var(--weight-word); font-variant-numeric: tabular-nums; color: var(--text); white-space: nowrap; }
.month__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-3); }
</style>
