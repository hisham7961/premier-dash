/*
 * What the pages of a group of companies share: the words the server sends with each code, how a
 * state is marked, and which page settles what a report waits for.
 */
import { asWritten } from './bilingual.js';
import { formatBucket, formatDate } from './format.js';
import { decimalSign } from './money.js';
import { today } from './legalRisk.js';

/** One of the server's words, `{ code, en, ar }`, in the reader's language. */
export const said = (word, locale) => (word ? word[locale] ?? word.en : null);

/** The same at the head of a cell: some of them were written to stand inside a sentence. */
export function asCell(word, locale) {
    const words = said(word, locale);

    return words ? words.charAt(0).toUpperCase() + words.slice(1) : null;
}

/** The same inside a sentence, where the server wrote it to stand alone. */
export function inSentence(word, locale) {
    const words = said(word, locale);

    return words ? words.charAt(0).toLowerCase() + words.slice(1) : null;
}

export const choicesOf = (words, locale) => (words ?? []).map((word) => ({ value: word.code, label: asCell(word, locale) }));

/** Two Odoo accounts may each hold a company of the same name, so where there are two each says which it is in. */
export function companyOptions(companies, t) {
    const accounts = new Set(companies.map(({ connection }) => connection?.id));

    return companies.map(({ id, name, connection }) => ({
        value: id,
        label: accounts.size > 1 && connection ? t('consolidation.inAccount', { company: asWritten(name), account: asWritten(connection.name) }) : name,
    }));
}

/** The Odoo accounts these companies are kept in, each once. */
export function accountsBehind(companies) {
    const accounts = new Map(companies.filter(({ connection }) => connection).map(({ connection }) => [connection.id, connection.name]));

    return [...accounts].map(([value, label]) => ({ value, label }));
}

export const STATUS_TONES = { draft: 'neutral', waiting: 'warning', approved: 'positive', refused: 'danger', discarded: 'neutral' };
export const RUN_TONES = { queued: 'neutral', running: 'info', completed: 'positive', withheld: 'warning', failed: 'danger' };
export const MATCH_TONES = { candidate: 'warning', verified: 'positive', refused: 'neutral' };
export const CHECK_TONES = { agrees: 'positive', differs: 'danger', not_possible: 'neutral' };

/** How a report stands: whether it is there, and what is wrong with it if it is. */
export function standingOf(run, { t, locale }) {
    return [
        { tone: RUN_TONES[run.state.code], label: said(run.state, locale) },
        ...(run.state.code === 'completed' && !run.is_complete ? [{ tone: 'warning', label: t('consolidation.report.incomplete') }] : []),
        ...(run.state.code === 'completed' && !run.is_reconciled ? [{ tone: 'danger', label: t('consolidation.report.unreconciled') }] : []),
    ];
}

/** The record page of each kind of paper, by the word its address has. */
export const PAPER_PAGES = { structures: 'consolidation.structure', policies: 'consolidation.policy', charts: 'consolidation.chart', entries: 'consolidation.entry' };

/** What the server calls the paper of each kind that is in force. An entry is not in force alone. */
export const GOVERNS = { structures: 'structure', policies: 'policy', charts: 'chart' };

/** The page of the group where each thing a report waits for is settled. */
const SETTLED_ON = {
    no_structure: 'structures',
    no_structure_before: 'structures',
    not_in_the_structure: 'structures',
    kept_twice: 'structures',
    investment_not_said: 'structures',
    no_policy: 'policies',
    no_way_to_measure_other_owners: 'policies',
    year_ends_apart: 'policies',
    no_accounts: 'charts',
    accounts_not_placed: 'charts',
    entry_in_another_currency: 'entries',
    investment_not_taken_out: 'entries',
    stock_may_hold_a_profit: 'entries',
    still_inside: 'entries',
    paid_out_of_its_equity: 'entries',
    may_be_paid_out: 'entries',
    entry_names_one_that_is_not_there: 'entries',
    entry_left_out: 'entries',
    entry_on_no_account: 'entries',
    entry_says_not_whose: 'entries',
    entry_takes_too_much: 'entries',
    entries_do_not_name_both: 'entries',
    entries_set_against_nothing: 'entries',
    dealings_changed: 'matches',
    dealings_left_in: 'matches',
    dealings_may_be_inside: 'matches',
    may_be_inside: 'matches',
};

/** The list on that page it is found in, where that is not the first one. */
const LISTED_UNDER = { dealings_changed: 'verified', dealings_may_be_inside: 'contacts', may_be_inside: 'contacts' };

/** @returns {{ page: string, list: string|null }|null} */
export const settledOn = ({ code }) => (SETTLED_ON[code] ? { page: SETTLED_ON[code], list: LISTED_UNDER[code] ?? null } : null);

/* ── Two documents, and whom each is with ──────────────────────────────────────────────── */

/** What is said of a pair that somebody has to look into before it is verified. */
const LOOKED_INTO = ['changed_since', 'contact_not_settled', 'contact_not_recognised', 'with_somebody_else', 'in_books_that_do_not_count'];

export const isOpen = (remark, match) => LOOKED_INTO.includes(remark.code) && !match.counts;

const isOrMayBeWith = (one, company) => company != null && [one.with, ...one.may_be].some((other) => other?.id === company.id);

/** Whether each of two documents names the company of the other, or may do so. Any other two are never one dealing. */
export const areWithEachOther = (one, other) => isOrMayBeWith(one, other.company) && isOrMayBeWith(other, one.company);

/** Which accounts stand with which: a balance on a balance, equity on equity, income and expenses on each other. */
const FAMILIES = [['asset', 'liability'], ['equity'], ['income', 'cost_of_sales', 'expense']];

export const standsWith = (one, other) => FAMILIES.some((family) => family.includes(one) && family.includes(other));

/** The day or the month a rate is of, as it is written: `2026-03-31` or `2026-03`. */
export const stretchOf = (period, locale) => (/^\d{4}-\d{2}$/.test(period ?? '') ? formatBucket(`${period}-01`, 'month', locale, { long: true }) : formatDate(period, locale));

/** The day a rate was given on, where it is older than the day or the month it stands for. */
export const olderRate = ({ given_on: given, period }) => (given && given < (period.length === 7 ? `${period}-01` : period) ? given : null);

/**
 * The days a part of a report is of, or null where they are the ones anybody expects: those of the
 * report, everything up to its end, or everything before it begins.
 */
export function ownDays({ days }, { from, to }) {
    if (!days) return null;
    const dayBefore = new Date(Date.parse(`${from}T00:00:00Z`) - 86400000).toISOString().slice(0, 10);

    return (days.from === null ? [to, dayBefore].includes(days.to) : days.from === from && days.to === to) ? null : days;
}

/** From the first day of the year to the end of the last month that is over. */
export function monthsThatAreOver(day = today()) {
    const [year, month] = day.split('-').map(Number);
    const [inYear, last] = month === 1 ? [year - 1, 12] : [year, month - 1];

    return { from: `${inYear}-01-01`, to: new Date(Date.UTC(inYear, last, 0)).toISOString().slice(0, 10) };
}

/* ── A report, as the lines of a statement ─────────────────────────────────────────────── */

/** The sections in the order they are read, and what is added up under each. */
const LAYOUT = [
    ['assets', ['assets']],
    ['liabilities', ['liabilities']],
    ['equity', ['equity', 'result', 'net_worth']],
    ['income', ['income']],
    ['cost_of_sales', ['gross_profit']],
    ['expenses', ['expenses']],
    ['differences', ['result']],
];

const SIDES = ['companies', 'eliminations', 'adjustments'];
const withheld = (metric) => metric?.state === 'unavailable';

/** Each amount, and why there is none where there is none. A side a line does not have is left out. */
function amounts(of, whole) {
    const figures = Object.entries({ ...of, amount: whole }).filter(([side, metric]) => metric && [...SIDES, 'amount'].includes(side));
    const why = figures.map(([, metric]) => metric).find(withheld);

    return {
        ...Object.fromEntries(figures.map(([side, metric]) => [side, metric.value ?? null])),
        note: why?.detail ?? null,
        note_ar: why?.detail_ar ?? null,
    };
}

/**
 * The rows `StatementTable` draws. A line keeps its `id`, which is the way down to what it was added
 * up from.
 *
 * @param {object} report as the server sends one
 * @param {{ company: string, t: Function }} head whose it is, over the figures
 */
export function statementRows(report, { company, t }) {
    const about = { company, currency: report.currency };
    const row = (level, words, more = {}) => ({ ...about, level, line: words.en, line_ar: words.ar, ...more });
    const linesOf = (section) => report.lines.filter((line) => line.section.code === section);
    const lines = (section) => {
        const found = linesOf(section);

        return found.length === 0 ? [] : [
            row('heading', found[0].section),
            ...found.map((line) => row('line', { en: line.label, ar: line.label_ar }, { id: line.id, account: line.code, parts: line.part_count, ...amounts(line, line.amount) })),
        ];
    };
    const total = (what) => (report.totals ?? []).filter((one) => one.what.code === what).map((one) => row('total', one.what, amounts(one, one.all)));
    const groups = Object.entries(report.owners ?? {}).map(([what, { group }]) => row('total', { en: t(`consolidation.statement.ours.${what}`), ar: t(`consolidation.statement.ours.${what}`) }, amounts({}, group)));

    return [
        ...LAYOUT.flatMap(([section, sums]) => [
            ...lines(section),
            ...sums.filter((what) => what !== 'gross_profit' || linesOf(section).length > 0).flatMap(total),
        ]),
        ...lines('unplaced'),
        ...lines('owners'),
        ...groups,
    ];
}

/** The columns a report needs. Where nothing was taken out and no entry was made, there is no column for it. */
export function statementColumns(report, t) {
    const isUsed = (side) => (report.totals ?? []).some((one) => withheld(one[side]) || decimalSign(one[side]?.value) !== 0)
        || report.lines.some((line) => withheld(line[side]) || decimalSign(line[side]?.value) !== 0);
    const used = SIDES.slice(1).filter(isUsed);
    const column = (id, type, more = {}) => ({ id, type, label: t(`consolidation.statement.${id}`), ...more });

    return [
        column('account', 'text'),
        column('line', 'text'),
        ...(used.length > 0 ? ['companies', ...used] : []).map((side) => column(side, 'money', { quiet: true })),
        column('amount', 'money'),
    ];
}

/* ── What is prepared for approval, as it is sent back ─────────────────────────────────── */

const spoken = (row) => Object.fromEntries(Object.entries(row).filter(([, value]) => value !== null && value !== undefined && value !== ''));

/** A company as a structure states it, in the words the server takes. */
export const memberSent = ({ company, ownership, control, method, joined_on: joined, left_on: left, investment, basis }) => spoken({
    company_id: company.id, ownership, control: control?.code, method: method?.code, joined_on: joined, left_on: left, investment: investment?.code, basis,
});

export const rulingSent = ({ company, other, verdict, counts, basis }) => spoken({
    company_id: company.id, other_company_id: other.id, verdict: verdict?.code, counts_company_id: counts?.id, basis,
});

/** A new version begins as the one in force, and the first of all with the company at the head. */
export const structureToBeginWith = (governing, head) => (governing
    ? { members: governing.members.map(memberSent), rulings: governing.rulings.map(rulingSent) }
    : { members: head ? [{ company_id: head.id, ownership: '100', control: 'head', method: 'full' }] : [] });

/** Whether a ruling is about these two companies, whichever of them is named first. */
export const isAbout = ({ company, other }, one, two) => [company.id, other.id].sort().join() === [one.id, two.id].sort().join();
