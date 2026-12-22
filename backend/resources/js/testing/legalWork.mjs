/*
 * Answers about one's own work, as the server sends them. Every name and date is invented.
 */
import { worded } from './legalDuty.mjs';

const KINDS = {
    task: ['Work given to you', 'عمل أُسند إليك'],
    decision: ['Waits for your decision', 'بانتظار قرارك'],
    step_in: ['You were asked to step in', 'طُلب منك التدخل'],
};
const DUE = {
    overdue: ['Overdue', 'متأخر'],
    next_7_days: ['In the next 7 days', 'خلال 7 أيام'],
    next_30_days: ['In the next 30 days', 'خلال 30 يومًا'],
    later: ['Later', 'لاحقًا'],
    no_date: ['No date', 'بلا تاريخ'],
};
const STATES = { open: ['Not started', 'لم يبدأ'], in_progress: ['In progress', 'قيد العمل'], blocked: ['Stopped', 'متوقف'], waiting: ['Waiting', 'بالانتظار'] };
const CADENCES = { daily: ['Every day', 'كل يوم'], weekly: ['Every week', 'كل أسبوع'], monthly: ['Every month', 'كل شهر'], quarterly: ['Every quarter', 'كل ربع سنة'], annual: ['Every year', 'كل سنة'] };
const words = (table, code) => worded(code, ...table[code]);
const all = (table) => Object.keys(table).map((code) => words(table, code));

const FIRST = { id: 1, name: 'First Trading', name_ar: 'الأولى للتجارة' };

/** Work given for a day five days off, and not started. */
export const work = ({ due = 'next_7_days', state = 'open', ...over } = {}) => ({
    key: `task:${over.id ?? 3}`, kind: words(KINDS, 'task'), id: 3, what: worded('obligation_filing', 'Prepare a filing', 'تجهيز إقرار'),
    title: { en: 'Prepare the return', ar: 'Prepare the return' }, is_title_withheld: false,
    about: { en: 'Sales tax return (example)', ar: 'إقرار ضريبة المبيعات (مثال)' }, period_key: '2026-Q4', closes_here: true,
    detail: null, state: words(STATES, state), blocked_reason: null, due: words(DUE, due),
    on: '2026-12-27', days_left: 5, target_on: '2026-12-27', statutory_due_on: '2027-01-30',
    since: '2026-12-20T08:00:00+00:00', from: { id: 9, name: 'Example manager' }, entity: FIRST, company: null, link: '/legal/status/1?entity=1',
    ...over,
});

export const toDecide = (over = {}) => work({
    key: 'decision:34', kind: words(KINDS, 'decision'), id: 34, what: null, title: { en: 'Accept evidence that a duty was met', ar: 'قبول دليل على الوفاء بالتزام' },
    about: null, period_key: null, closes_here: false, state: 'waiting', due: 'no_date', on: null, days_left: null, target_on: null, statutory_due_on: null,
    link: '/legal/approvals?request=34&entity=1', ...over,
});

export const toStepIn = (over = {}) => work({
    key: 'step_in:1', kind: words(KINDS, 'step_in'), id: 1, what: null, title: { en: 'Sales tax return (example)', ar: 'إقرار ضريبة المبيعات (مثال)' },
    about: null, period_key: '2026-Q3', closes_here: false, detail: 'Nobody has started it.', state: 'waiting', due: 'overdue',
    on: '2026-10-30', days_left: -53, target_on: null, statutory_due_on: '2026-10-30', link: '/legal/status/16?entity=1', ...over,
});

export function inbox(items = [], over = {}) {
    const counts = { total: items.length };
    for (const [by, table] of [['kind', KINDS], ['due', DUE]]) for (const code of Object.keys(table)) counts[code] = items.filter((item) => item[by].code === code).length;

    return { data: items, meta: { counts, elsewhere: 0, limit: 500, kinds: all(KINDS), due_states: all(DUE), states: all(STATES), ...over } };
}

/** Work that opens a task on the first of every month. */
export const comesRound = ({ cadence = 'monthly', ...over } = {}) => ({
    id: 1, entity: FIRST, company: null, title: 'Reconcile the ledger', detail: null, cadence: words(CADENCES, cadence),
    hour: 9, weekday: null, day_of_month: 1, month: null, zone: 'Asia/Kuwait', days_to_do_it: 5, enabled: true,
    owner: { id: 9, name: 'Example manager' }, assignee: { id: 4, name: 'Example clerk' }, next_on: '2027-01-01', last: null,
    ...over,
});

export const roundList = (...rows) => ({ data: rows, meta: { cadences: all(CADENCES) } });
