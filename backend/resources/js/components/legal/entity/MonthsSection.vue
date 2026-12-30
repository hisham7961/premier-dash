<script setup>
/*
 * The books of a company that is not on Odoo, a month at a time: what came in, what went out, and
 * the months nobody has said anything about.
 *
 * An entry is typed here one at a time, and counts once somebody else reviewed it and a third person
 * approved it. A month in which nothing happened has none, so that can be
 * said too: until somebody does, no figure takes it for nought.
 */
import { computed, reactive, ref } from 'vue';
import FactList from '../FactList.vue';
import MonthEntries from './MonthEntries.vue';
import OpeningRows from '../OpeningRows.vue';
import Paper from '../Paper.vue';
import ResourceState from '../../ResourceState.vue';
import UiButton from '../../UiButton.vue';
import UiSelect from '../../UiSelect.vue';
import YearOfMonths from './YearOfMonths.vue';
import { currencyOptions } from '../../../lib/entityForms.js';
import { entityRecord as api } from '../../../api/endpoints.js';
import { formatBucket, formatDate, formatDateRange, formatNumber } from '../../../lib/format.js';
import { formatDecimal } from '../../../lib/money.js';
import { isolateFigures } from '../../figureText.js';
import { inLanguage, nameIn, today } from '../../../lib/legalRisk.js';
import { isAvailable, unavailableText } from '../../../lib/metric.js';
import { paperName } from '../../../lib/ownBooks.js';
import { nameOf } from '../../../lib/entityWords.js';
import { useAbout, useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const { entityId, company, dialog, paper, changed } = useEntityRecord();
const year = ref(null);
const months = useAbout((entity, signal) => api.bookMonths(entity, year.value ? { year: year.value } : {}, signal), () => year.value);
const meta = computed(() => months.data.value?.meta ?? null);
/** A company read from Odoo has no entries to keep here, unless some of its own were booked before. */
const keeps = computed(() => meta.value === null || meta.value.books.read_from !== 'odoo' || meta.value.has_entries === true || meta.value.accounts.length > 0);

/* That something is booked in a month says nothing of whether all of it is, so it is no good news by itself. */
const TONES = { booked: 'neutral', quiet: 'neutral', running: 'info', unknown: 'warning' };
const named = (month) => formatBucket(`${month}-01`, 'month', locale.value, { long: true });
const inWords = (metric) => `${formatDecimal(metric.value, { decimals: metric.decimals, locale: locale.value })} ${metric.currency}`;
/** What came in and what went out, or why neither can be added up. What is closed to the reader is said once, above the months. */
function came({ income, expenses }) {
    if (!income) return null;
    if (meta.value.why_no_expenses && isAvailable(income)) return t('legal.books.months.incomeOnly', { income: inWords(income) });
    const lacks = [income, expenses].find((metric) => !isAvailable(metric));

    return lacks ? unavailableText(lacks, t, locale.value) : t('legal.books.months.came', { income: inWords(income), expenses: inWords(expenses) });
}
const closed = computed(() => (meta.value.why_no_months ? [] : [['noExpenses', meta.value.why_no_expenses], ['noEntries', meta.value.why_no_entries]])
    .filter(([, why]) => why).map(([key, why]) => ({ key, text: t(`legal.books.months.${key}`, { why: unavailableText(why, t, locale.value) }) })));
/** Whoever prepares or records entries here types them. Whether they may read the others is another right. */
const mayType = computed(() => meta.value !== null && (meta.value.rights.prepare || meta.value.rights.record));
const mayApprove = computed(() => meta.value?.rights.approve === true);
const quietIn = (month) => meta.value.quiet.find(({ from, to }) => from.slice(0, 7) <= month && month <= to.slice(0, 7));
const rows = computed(() => (months.data.value?.data ?? []).map((one) => ({
    key: one.month, month: one,
    name: named(one.month), about: came(one),
    state: nameOf(one.state_name, locale.value), tone: TONES[one.state], mark: one.state === 'quiet' ? { look: 'rest', hue: 'graphite' } : undefined,
    quiet: one.state === 'quiet' ? quietIn(one.month) : null,
})));

/** A month is asked for when it is first opened. */
const opened = reactive(new Set());

const factsOf = (word) => [
    { key: 'by', label: t('legal.books.months.saidBy'), value: t('legal.record.byOn', { who: nameIn(word.said_by), on: formatDate(word.said_at, locale.value) }), sentence: true },
    { key: 'source', label: t('legal.record.source'), value: word.source_note },
    { key: 'paper', label: t('legal.record.paper'), value: word.document ? (word.document.title_masked ? t('legal.record.paperWithheld') : inLanguage(locale.value, word.document.title, word.document.title_ar)) : null },
];

/* ── One entry ───────────────────────────────────────────────────────────────────────── */

const SIDES = ['debit', 'credit'];
const ANOTHER = 'another';
const keyOf = ({ code, name, type }) => JSON.stringify([code, name, type]);
/** Where the list ends before the accounts do: how many it holds, and what to do about the others. */
const listed = () => (meta.value.accounts_in_all > meta.value.accounts.length
    ? t('legal.books.entry.listed', { n: formatNumber(meta.value.accounts.length, { locale: locale.value }), all: formatNumber(meta.value.accounts_in_all, { locale: locale.value }) })
    : null);

/** The accounts anything was booked to, and a new one. The first entry of all names both. */
function accountBoxes(side) {
    const used = meta.value.accounts;
    const isNew = (values) => used.length === 0 || values[`${side}_account`] === ANOTHER;

    return [
        ...(used.length === 0 ? [] : [{
            key: `${side}_account`, type: 'choice', label: t(`legal.books.entry.${side}`), hint: [t(`legal.books.entry.${side}Hint`), listed()].filter(Boolean).join(' '), required: true, wide: true,
            options: [
                ...used.map((one) => ({ value: keyOf(one), label: t('legal.books.entry.account', { name: [one.code, one.name].filter(Boolean).join(' '), kind: nameOf(one.type_name, locale.value) }) })),
                { value: ANOTHER, label: t('legal.books.entry.another') },
            ],
        }]),
        { key: `${side}_name`, type: 'text', label: t(`legal.books.entry.${side}Name`), hint: used.length === 0 ? t(`legal.books.entry.${side}Hint`) : null, required: true, wide: true, when: isNew },
        { key: `${side}_type`, type: 'choice', label: t('legal.books.entry.kind'), required: true, options: meta.value.account_types.map((one) => ({ value: one.key, label: nameOf(one, locale.value) })), when: isNew },
        { key: `${side}_code`, type: 'text', label: t('legal.books.entry.code'), when: isNew },
    ];
}

/** What was picked, as the server takes it: the account's own name, kind and number. */
function withAccounts(sent) {
    const body = { ...sent };

    for (const side of SIDES) {
        const picked = body[`${side}_account`];
        delete body[`${side}_account`];
        if (!picked || picked === ANOTHER) continue;
        const [code, name, type] = JSON.parse(picked);
        // An account a file knew by its number alone is named by it.
        Object.assign(body, { [`${side}_name`]: name ?? code, [`${side}_type`]: type, ...(code ? { [`${side}_code`]: code } : {}) });
    }

    return body;
}

/** What a draft says already, in the words of the form. An account that is not in the list any more is typed again. */
function heldBy(entry) {
    if (entry === null) return {};
    const sides = SIDES.map((side) => {
        const { code, name, type } = entry[side];
        const key = keyOf({ code, name, type: type.key });

        return meta.value.accounts.some((one) => keyOf(one) === key)
            ? { [`${side}_account`]: key }
            : { [`${side}_account`]: ANOTHER, [`${side}_name`]: name, [`${side}_type`]: type.key, [`${side}_code`]: code ?? '' };
    });

    return Object.assign({
        entry_date: entry.date, amount: entry.amount, currency: entry.currency,
        description: entry.description ?? '', reference: entry.reference ?? '', source_note: entry.source_note ?? '', evidence_document_id: entry.document?.id ?? '',
    }, ...sides);
}

/** A new entry, or a draft of one that is put right. */
function add(month = null, draft = null) {
    const isThere = ref(false);
    const start = month === null || today().startsWith(month) ? today() : `${month}-01`;

    dialog.ask({
        held: heldBy(draft),
        title: t(draft === null ? 'legal.books.entry.add' : 'legal.books.entry.change'), body: t('legal.books.entry.addBody'), action: t('legal.books.entry.book'), size: 'lg', said: t('legal.books.entry.booked'),
        fields: [
            { key: 'entry_date', type: 'date', label: t('legal.shared.date'), start, required: true },
            { key: 'amount', type: 'money', label: t('legal.books.entry.amount'), currency: 'currency', startCurrency: meta.value.currency ?? company.value?.functional_currency ?? '', required: true },
            ...SIDES.flatMap(accountBoxes),
            { key: 'description', type: 'text', label: t('legal.books.entry.what'), wide: true },
            { key: 'reference', type: 'text', label: t('legal.books.entry.number') },
            paper(draft?.document ? { known: [{ value: draft.document.id, label: paperName(draft.document, { t, locale: locale.value }) }] } : {}),
            { key: 'source_note', type: 'text', label: t('legal.record.source'), hint: t('legal.books.entry.sourceHint'), wide: true },
            ...(draft === null ? [{ key: 'hand_in', type: 'choice', label: t('legal.books.entry.handIn'), start: 'now', required: true, wide: true, options: ['now', 'later'].map((value) => ({ value, label: t(`legal.books.entry.hand_in.${value}`) })) }] : []),
            // Asked only once the server has said that the same entry is already there.
            { key: 'again', type: 'yes_no', label: t('legal.books.entry.again'), wide: true, when: () => isThere.value },
        ],
        send: async (sent) => {
            try {
                const { hand_in: when, ...body } = withAccounts(sent);

                return await (draft === null ? api.bookEntry(entityId.value, { ...body, hand_in: when === 'now' }) : api.changeEntry(entityId.value, draft.id, body));
            } catch (error) {
                isThere.value = isThere.value || (error?.payload?.problems ?? []).includes('already_here:again');
                throw error;
            }
        },
        after: ({ data }) => {
            year.value = Number(data.date.slice(0, 4));
            opened.add(data.date.slice(0, 7));
            changed();
        },
    });
}

const reverse = (entry, row) => dialog.ask({
    title: t('legal.books.entry.reverse'), about: row.name, note: [formatDate(entry.date, locale.value), row.amount].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', '), body: t('legal.books.entry.reverseBody'), action: t('legal.books.entry.reverse'), danger: true, said: t('legal.books.entry.reversed'),
    fields: [
        { key: 'reason', type: 'text', label: t('legal.shared.why'), required: true, wide: true },
        { key: 'entry_date', type: 'date', label: t('legal.shared.date'), hint: t('legal.books.entry.reverseDay'), start: entry.date, required: true },
        paper(),
    ],
    send: (sent) => api.reverseEntry(entityId.value, entry.id, sent),
});

/* ── A month in which nothing was booked ─────────────────────────────────────────────── */

const silent = computed(() => (months.data.value?.data ?? []).filter(({ state }) => state === 'unknown').map(({ month }) => ({ value: month, label: named(month) })).reverse());
/** Of books on Odoo, what somebody can still say is what came before them. */
const before = computed(() => (keeps.value || !((meta.value.before_books?.length ?? 0) + meta.value.quiet.length) ? null : (meta.value.before_books ?? []).map((month) => ({ value: month, label: named(month) }))));
const spanOf = ({ from, to }) => formatDateRange(from, to, locale.value);
const sayQuiet = (month = '', months = silent.value) => dialog.ask({
    title: t('legal.books.months.quiet'), body: t('legal.books.months.quietBody'), action: t('legal.books.months.quiet'), said: t('legal.books.months.quietSaid'),
    fields: [
        { key: 'from', type: 'choice', label: t('legal.books.months.first'), start: month, required: true, options: months },
        { key: 'until', type: 'choice', label: t('legal.books.months.last'), hint: t('legal.books.months.lastHint'), options: ({ from }) => months.filter(({ value }) => value >= from) },
        paper(),
        { key: 'source_note', type: 'text', label: t('legal.record.source'), hint: t('legal.books.entry.sourceHint'), wide: true },
    ],
    send: (sent) => api.nothingBooked(entityId.value, sent),
});
const takeBack = (word) => dialog.ask({
    title: t('legal.books.months.takeBack'), about: spanOf(word), body: t('legal.books.months.takeBackBody'), action: t('legal.books.months.takeBack'), danger: true,
    fields: [{ key: 'reason', type: 'text', label: t('legal.shared.why'), required: true, wide: true }],
    send: (sent) => api.withdrawBooks(entityId.value, word.id, sent),
});

// A draft is opened from the list of what is on its way, and this form writes it.
defineExpose({ change: (draft) => add(null, draft) });
</script>

<template>
  <Paper v-if="keeps" :title="t('legal.books.months.title')" :subtitle="meta ? inLanguage(locale, meta.books.said, meta.books.said_ar) : null">
    <template v-if="mayType && meta" #actions>
      <UiButton size="sm" @click="add()">{{ t('legal.books.entry.add') }}</UiButton>
    </template>
    <ResourceState :resource="months" :rows="4">
      <label v-if="meta.years.length > 1" class="months__year">
        <span>{{ t('legal.books.months.year') }}</span>
        <UiSelect :model-value="meta.year" :options="meta.years.map((one) => ({ value: one, label: String(one) }))" @update:model-value="year = Number($event)" />
      </label>
      <p v-if="meta.why_no_months" class="months__closed">{{ isolateFigures(t('legal.books.months.noMonths', { why: unavailableText(meta.why_no_months, t, locale) })) }}</p>
      <p v-for="one in closed" :key="one.key" class="months__closed">{{ isolateFigures(one.text) }}</p>
      <YearOfMonths v-if="rows.length > 0" v-slot="{ row }" :rows="rows" @opened="opened.add($event.key)">
        <MonthEntries v-if="row.month.state === 'booked' && opened.has(row.key)" :month="row.key" @reverse="reverse" />
        <template v-else-if="row.quiet">
          <FactList :facts="factsOf(row.quiet)" />
          <div v-if="mayApprove" class="months__acts"><UiButton size="sm" variant="ghost" @click="takeBack(row.quiet)">{{ t('legal.books.months.takeBack') }}</UiButton></div>
        </template>
        <template v-else-if="row.month.state !== 'booked'">
          <p class="months__why">{{ t(`legal.books.months.why.${row.month.state}`) }}</p>
          <div v-if="mayType" class="months__acts">
            <UiButton size="sm" @click="add(row.key)">{{ t('legal.books.entry.add') }}</UiButton>
            <UiButton v-if="row.month.state === 'unknown'" size="sm" variant="ghost" @click="sayQuiet(row.key)">{{ t('legal.books.months.quiet') }}</UiButton>
          </div>
        </template>
      </YearOfMonths>
      <p v-else-if="!meta.why_no_months" class="months__none">{{ t('legal.books.months.none') }}</p>
    </ResourceState>
  </Paper>
  <Paper v-else-if="before" :title="t('legal.books.before.title')" :subtitle="t('legal.books.before.intro')">
    <template v-if="mayType && before.length > 0" #actions>
      <UiButton size="sm" @click="sayQuiet('', before)">{{ t('legal.books.months.quiet') }}</UiButton>
    </template>
    <OpeningRows v-if="meta.quiet.length > 0" v-slot="{ row }" :rows="meta.quiet.map((word) => ({ key: word.id, word, name: spanOf(word), about: null, state: t('legal.books.months.quiet'), tone: 'neutral' }))">
      <FactList :facts="factsOf(row.word)" />
      <div v-if="mayApprove" class="months__acts"><UiButton size="sm" variant="ghost" @click="takeBack(row.word)">{{ t('legal.books.months.takeBack') }}</UiButton></div>
    </OpeningRows>
    <p v-else class="months__none">{{ t('legal.books.before.none') }}</p>
  </Paper>
</template>

<style scoped>
.months__closed { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.months__year { display: grid; grid-template-columns: auto minmax(0, 9rem); align-items: center; gap: var(--space-2); margin-block-end: var(--space-3); font-size: var(--type-1); color: var(--text-muted); justify-content: start; }
.months__why { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.months__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-3); }
.months__none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
