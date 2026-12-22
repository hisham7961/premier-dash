/*
 * Answers about what the center looks at by itself, and how it is run, as the server sends them.
 * Every name and count is invented.
 */
import { worded } from './legalDuty.mjs';

const SUBJECTS = {
    regulatory_changes: ['Changes in the law', 'تغييرات القانون'], sales: ['Sales', 'المبيعات'], missing_invoices: ['Missing invoices', 'الفواتير الناقصة'],
    financial_readiness: ['Financial readiness', 'الجاهزية المالية'], annual_audit: ['Annual audit', 'التدقيق السنوي'],
    re_evaluation: ['What it owes, worked out again', 'إعادة حساب ما عليه'],
};
const CADENCES = { daily: ['Every day', 'كل يوم'], weekly: ['Every week', 'كل أسبوع'], monthly: ['Every month', 'كل شهر'], quarterly: ['Every quarter', 'كل ربع سنة'], annual: ['Every year', 'كل سنة'] };
const STATES = { running: ['Running', 'جارٍ'], finished: ['Finished', 'اكتمل'], failed: ['Did not finish', 'لم يكتمل'], refused: ['Was not allowed to run', 'لم يُسمح بتشغيله'] };
const FOUND = { orders_wait_to_be_invoiced: ['Confirmed orders with no invoice', 'طلبات مؤكدة بلا فاتورة'], purchases_wait_for_their_bill: ['Goods received with no bill', 'بضائع مستلمة بلا فاتورة مورّد'] };
const words = (table, code) => worded(code, ...table[code]);

const ENTITY = { id: 1, name: 'First Trading', name_ar: 'الأولى للتجارة' };

/** Orders nobody invoiced, some of them already there at the look before. */
export const found = ({ what = 'orders_wait_to_be_invoiced', ...over } = {}) => ({
    id: 7, what: words(FOUND, what), how_many: 12, how_many_new: 3, company: { id: 1, name: 'First company' },
    about: [{ id: 16, kind: 'sales_order' }], link: '/orders', ...over,
});

/** A look that finished, saw everything and found what it is given. */
export const lookAt = ({ subject = 'missing_invoices', state = 'finished', findings = [], ...over } = {}) => ({
    id: 12, entity: ENTITY, subject: words(SUBJECTS, subject), slot: 'week-2026-12-19', cause: worded('schedule', 'On schedule', 'في موعده'),
    state: words(STATES, state), why: null, found: findings.length, touched: [],
    research: worded('off', 'Paid research is turned off, so no model was asked and nothing was spent.', 'البحث المدفوع متوقف، فلم يُسأل أي نموذج ولم يُنفق شيء.'),
    started_at: '2026-12-22T15:43:56+00:00', finished_at: '2026-12-22T15:43:58+00:00',
    findings, findings_withheld: 0, companies_read: [{ id: 1, name: 'First company' }], companies_read_count: 1, left_out: [], not_looked: [],
    told: { notices: 0, people: 0, attempts: 0, receipts: 0, by_channel: {} }, ...over,
});

/** What a look had to leave out. */
export const gap = (over = {}) => ({
    why: worded('orders_were_never_read', 'Orders have never been read from Odoo for this company.', 'لم تُقرأ طلبات هذه الشركة من Odoo قط.'),
    company: { id: 1, name: 'First company' }, is_company_withheld: false, ...over,
});

export const subjectRow = (subject, { cadence = 'daily', next = '2026-12-23', last = lookAt({ subject }) } = {}) => ({
    subject: words(SUBJECTS, subject), cadence: words(CADENCES, cadence), next_on: next, last,
});

export const subjects = (rows, over = {}) => ({ data: rows, meta: { entity: ENTITY, is_watched: true, paid_research: false, may_change: false, ...over } });
export const looks = (rows, total = rows.length) => ({ data: rows, meta: { total, current_page: 1, last_page: 1 } });

/* ── How the center is run ─────────────────────────────────────────────────────────────── */

const DECISIONS = {
    'legal.obligation.close': ['Close an obligation', 'إغلاق التزام'],
    'legal.source_change.accept': ['Accept a difference in an official text', 'اعتماد اختلاف في نص رسمي'],
    'legal.payment.authorise': ['Authorise a payment', 'الإذن بدفعة'],
    'legal.rule.merge': ['Treat two rules as one question', 'اعتبار قاعدتين مسألة واحدة'],
};

export const decision = (code, over = {}) => ({ ...words(DECISIONS, code), needs_two: false, always_needs_two: false, who_may_decide: 3, ...over });
export const rhythm = (subject, cadence = 'daily', usual = cadence) => ({ subject: words(SUBJECTS, subject), cadence: words(CADENCES, cadence), default: words(CADENCES, usual) });

export const centre = ({ decisions, rhythms, research } = {}) => ({
    data: {
        decisions: decisions ?? [decision('legal.obligation.close'), decision('legal.source_change.accept', { needs_two: true }), decision('legal.rule.merge', { needs_two: true, always_needs_two: true })],
        subjects: rhythms ?? [rhythm('sales'), rhythm('missing_invoices', 'monthly', 'weekly')],
        cadences: Object.keys(CADENCES).map((code) => words(CADENCES, code)),
        paid_research: { on: false, answered_for_by: null, could_be_turned_on: true, ...research },
    },
});
