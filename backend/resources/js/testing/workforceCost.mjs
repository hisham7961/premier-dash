/*
 * What the server says of the costs of an invented office, as `WorkforceCostView` writes it: a month under way with
 * bills, estimates and calls still out, a budget near its end, and work that waits for money.
 */
import { workforceOffices } from './workforce.mjs';

const person = 'Mariam Alharbi';
const layla = { id: 12, name: 'Layla, Financial Analyst', name_ar: 'ليلى، محللة مالية' };
const omar = { id: 13, name: 'Omar, Market Researcher', name_ar: 'عمر، باحث أسواق' };
const model = { id: 3, name: 'Clear Large', name_ar: 'كلير الكبير' };
const provider = { id: 'clear', name: 'Clear Models', name_ar: 'نماذج كلير' };
const search = { key: 'search_service', name: 'Paid search service', name_ar: 'خدمة بحث مدفوعة' };
const paid = [{ key: provider.id, name: provider.name, name_ar: provider.name_ar }, search];
const why = {
    no_budget: { text: 'Nobody has approved a budget for paid work in this office.', text_ar: 'لم يعتمد أحد ميزانية للعمل المدفوع في هذا المكتب.' },
    employee_limit: { text: 'The budget of the employee has no room left for it.', text_ar: 'لم يبق في ميزانية الموظف متسع لذلك.' },
    not_enough_use: { text: 'There is too little real use so far to say what the month will come to.', text_ar: 'الاستخدام الفعلي حتى الآن أقل من أن يُعرف منه ما سيبلغه الشهر.' },
};

export const PERIOD = { month: '2027-03', from: '2027-03-01', to: '2027-03-31', zone: 'Asia/Kuwait', now: '2027-03', first: '2027-01' };
const money = (charged, estimated, held, total, more = {}) => ({ charged, estimated, held, total, not_billed: 0, billed_late: 0, ...more });

const LIMITS = [
    { budget: 7, scope: 'office', target: null, provider: null, name: 'The whole office', name_ar: 'المكتب كله', when_near: 'urgent_only', window: 'month', unit: 'money', limit: '25.000000', taken: '21.183342', left: '3.816658', share: '84.7', estimated: '0.250000', state: 'near', begins_again: '2027-04-01T00:00:00+03:00' },
    { budget: 7, scope: 'office', target: null, provider: null, name: 'The whole office', name_ar: 'المكتب كله', when_near: 'urgent_only', window: 'day', unit: 'money', limit: '4.000000', taken: '0.750001', left: '3.249999', share: '18.7', estimated: '0.000000', state: 'room', begins_again: '2027-03-21T00:00:00+03:00' },
    { budget: 8, scope: 'deployment', target: 13, provider: null, name: `Employee: ${omar.name}`, name_ar: `الموظف: ${omar.name_ar}`, when_near: 'go_on', window: 'month', unit: 'money', limit: '3.000000', taken: '3.000000', left: '0.000000', share: '100.0', estimated: '0.000000', state: 'used_up', begins_again: '2027-04-01T00:00:00+03:00' },
    { budget: 8, scope: 'deployment', target: 13, provider: null, name: `Employee: ${omar.name}`, name_ar: `الموظف: ${omar.name_ar}`, when_near: 'go_on', window: 'run', unit: 'money', limit: '0.500000', taken: null, left: null, share: null, estimated: null, state: 'for_each_run', begins_again: null },
];

const order = (id, title, who, over = {}) => ({ order: id, title, deployment: who?.id ?? null, employee: who?.name ?? null, employee_ar: who?.name_ar ?? null, priority: 'normal', stage: 'queued', why: null, said: null, due_at: null, since: '2027-03-19T08:10:00Z', ...over });
const WAITS = [
    order(41, 'مراجعة هامش الربع الأول', omar, { priority: 'urgent', why: 'employee_limit', said: why.employee_limit, due_at: '2027-03-21T14:00:00Z' }),
    order(42, 'Compare the prices of three suppliers', null, { why: 'employee_limit', said: why.employee_limit }),
];

export const overview = (over = {}) => ({ data: {
    period: PERIOD, currency: 'USD',
    spent: { ...money('20.433341', '0.250000', '0.500001', '21.183342', { not_billed: 1, billed_late: 2 }), beside: { amount: '6.503', currency: 'KWD', rate_on: '2027-03-18' } },
    used: { calls: 318, tokens: 1_842_300, pages: 64, searches: 0, seconds: 5400, runs: 47 },
    limits: LIMITS, pays_for_something: true, waits_for_a_budget: WAITS, waits_for_a_budget_in_all: 2, may_be_more: false,
    outlook: { state: 'estimated', amount: '38.50', low: '33.00', high: '44.00', so_far: '21.183342', days_left: 11, month: '2027-03', basis: { days: 14, calls: 301, from: '2027-03-06', to: '2027-03-19', estimated: '0.250000' }, assumes: ['work_goes_on_as_before', 'prices_stay', 'part_of_it_is_estimated'], said: null },
    savings: { orders_done: 62, orders_without_a_model: 38, results_used_again: 11, not_paid_again: { currency: 'USD', charged: '1.240000', estimated: '0.060000', of_uses: 10, not_known: 1 }, cheaper_models: [{ work: { name: 'Summaries', name_ar: 'التلخيص' }, now: { ...model, quality: { share: '96.4' }, cost_micros: 4200, measured_on: '2027-02-11' }, proposed: { name: 'Clear Small', name_ar: 'كلير الصغير', quality: { share: '96.9' }, cost_micros: 900, measured_on: '2027-02-11' }, answers: 56 }] },
    division: null, not_measured: ['storage', 'computing'],
    watching: { en: 'An employee who watches something around the clock starts when there is something to do. While nothing happens no model is asked and nothing is paid.', ar: 'الموظف الذي يتابع أمرًا على مدار الساعة يبدأ حين يوجد ما يستدعي العمل. وما دام لا شيء يحدث فلا يُسأل أي نموذج ولا يُدفع شيء.' },
    may: ['ask', 'ask_and_approve', 'bill'], ...over,
} });

/** An office that has been open for an hour. */
export const nothingYet = () => overview({
    period: { ...PERIOD, first: PERIOD.now }, spent: { ...money('0.000000', '0.000000', '0.000000', '0.000000'), beside: { amount: '0.000', currency: 'KWD', rate_on: '2027-03-18' } },
    used: { calls: 0, tokens: 0, pages: 0, searches: 0, seconds: 0, runs: 0 }, limits: [], pays_for_something: false, waits_for_a_budget: [], waits_for_a_budget_in_all: 0, may_be_more: false,
    outlook: { state: 'unavailable', why: 'not_enough_use', needs: { days: 7, calls: 10 }, basis: null, said: why.not_enough_use }, savings: { orders_done: 0, orders_without_a_model: 0, results_used_again: 0, not_paid_again: { currency: 'USD', charged: '0.000000', estimated: '0.000000', of_uses: 0, not_known: 0 }, cheaper_models: [] },
});

export const DIVISION = {
    rule: { how: 'by_parts', parts: { 7: 1, 8: 2 }, from_on: '2027-03-15', because: 'By the number of shops', version: 2, by: person }, ahead: [], currency: 'USD', undivided: '1.000000', total: '2.333333',
    shares: [{ company: 7, name: 'Rosalie Trading', name_ar: 'روزالي للتجارة', amount: '0.500000' }, { company: 8, name: 'Gulf Harbour', name_ar: 'ميناء الخليج', amount: '0.833333' }],
};

const part = (of, name, name_ar, spent, calls, tokens) => ({ of, name, name_ar, spent, calls, tokens, entries: calls });
const ROWS = {
    department: [part(4, 'Finance', 'المالية', money('17.433341', '0.250000', '0.500001', '18.183342'), 252, 1_500_300), part(5, 'Research', 'البحث', money('3.000000', '0.000000', '0.000000', '3.000000'), 60, 342_000)],
    order: [part(39, 'Look at the margin', 'Look at the margin', money('12.000000', '0.250000', '0.000000', '12.250000'), 140, 900_000), part(null, null, null, money('8.433341', '0.000000', '0.500001', '8.933342'), 178, 942_300)],
    purpose: [part('an_inner_name', null, null, money('20.433341', '0.250000', '0.500001', '21.183342'), 318, 1_842_300)],
};
export const by = ({ path }) => { const what = path.split('/').at(-1); return { data: { period: PERIOD, by: what, currency: 'USD', rows: ROWS[what] ?? [] } }; };

const line = (id, over = {}) => ({
    id, at: '2027-03-19T07:25:00Z', run: 88, deployment: layla, order: { id: 39, name: 'Look at the margin', name_ar: 'Look at the margin' }, model, provider, skill: { id: 'finance.margin', name: 'Margins', name_ar: 'الهوامش' }, source: null,
    state: 'charged', amount: '0.333333', currency: 'USD', expected: '0.300000', calls: 1, tokens: 18_400, takes_a_bill: false, billed_at: null, receipt: 'req_7f2c91', ...over,
});
export const entries = (over = {}) => ({
    data: [
        line(903, { state: 'held', amount: '0.500001', expected: '0.500001', tokens: null, receipt: null }),
        line(902, { state: 'estimated', takes_a_bill: true, amount: '0.250000', expected: '0.250000', receipt: null }),
        line(901, { takes_a_bill: true, billed_at: '2027-03-20T06:00:00Z', receipt: 'Bill 7', deployment: omar, order: null, model: null, skill: null, provider: { id: search.key, name: search.name, name_ar: search.name_ar }, source: { id: 'markets', name: 'Markets and expansion', name_ar: 'الأسواق والتوسع' }, tokens: null }),
        line(900, { amount: '0.000001', expected: '0.000001', tokens: 12 }),
    ],
    meta: { page: 1, last_page: 1, per_page: 25, total: 4, period: PERIOD, narrowed: [], may: ['bill'], ...over },
});

const budget = (id, over = {}) => ({
    id, version: 2, scope: 'office', target: null, provider: null, name: 'The whole office', name_ar: 'المكتب كله', state: 'in_force', currency: 'KWD',
    money: { month: '7.675000', day: '1.228000', run: null }, in_dollars: { month: '25.000000', day: '4.000000', run: null, rate_on: '2027-03-01' }, limits: { tokens: { month: 5_000_000 }, seconds: { run: 900 }, at_once: 3 }, paid_sources: paid,
    when_near: 'urgent_only', until: null, because: 'العمل المالي اليومي', asked_by: person, asked_at: '2027-03-01T06:00:00Z', decided_by: 'Yousef Alali', decided_at: '2027-03-01T07:00:00Z', ended_at: null, cannot_begin: null,
    standing: LIMITS.slice(0, 2), approval: null, may: ['end'], ...over,
});
export const budgets = (over = {}) => ({ data: {
    in_force: [budget(7), budget(8, { scope: 'deployment', target: 13, name: `Employee: ${omar.name}`, name_ar: `الموظف: ${omar.name_ar}`, currency: 'USD', money: { month: '3.000000', day: null, run: '0.500000' }, in_dollars: { month: '3.000000', day: null, run: '0.500000', rate_on: null }, limits: {}, when_near: 'go_on', because: 'Market reports', standing: LIMITS.slice(2) })],
    waiting: [budget(9, { state: 'waiting', scope: 'department', target: 5, name: 'Department: Research', name_ar: 'القسم: البحث', currency: 'USD', money: { month: '40.000000', day: null, run: null }, in_dollars: { month: '40.000000', day: null, run: null, rate_on: null }, limits: {}, until: '2027-06-30', because: 'Two new markets', decided_by: null, decided_at: null, standing: [], approval: { id: 501, digest: 'a'.repeat(64) }, may: ['approve', 'refuse', 'withdraw'] })],
    before: [budget(5, { version: 1, state: 'replaced', ended_at: '2027-03-01T07:00:00Z', standing: [], may: [] })],
    pays_for_something: true, may: ['ask', 'ask_and_approve', 'bill'], ...over,
} });

export const choices = () => ({ data: {
    departments: [{ id: 4, name: 'Finance', name_ar: 'المالية' }, { id: 5, name: 'Research', name_ar: 'البحث' }], roles: [{ id: 'financial_analyst', name: 'Financial Analyst', name_ar: 'محلل مالي' }], deployments: [layla, omar], projects: [{ id: 2, name: null, name_ar: null }],
    providers: [{ ...paid[0], is_on: true, has_a_price: true }, { key: 'quiet', name: 'Quiet Models', name_ar: 'نماذج هادئة', is_on: false, has_a_price: false }, { ...search, is_on: null, has_a_price: null }],
    currencies: ['USD', 'KWD'], units: { tokens: ['day', 'month', 'run'], calls: ['day', 'month', 'run'], pages: ['day', 'month', 'run'], seconds: ['run'] }, when_near: ['go_on', 'urgent_only'], today: '2027-03-20',
} });

export const load = (over = {}) => ({ data: {
    open: 9, by_stage: { queued: 3, running: 4, waiting: 2 }, waiting: 5, waiting_since: '2027-03-18T05:00:00Z', overdue: 1,
    employees: [
        { deployment: 12, ...layla, id: undefined, state: 'active', at_once: 3, running: 3, waiting: 2, free: 0, skills: [{ key: 'finance.margin', name: 'Margins', name_ar: 'الهوامش' }, { key: 'finance.cash', name: 'Cash flow', name_ar: 'التدفق النقدي' }] },
        { deployment: 13, ...omar, id: undefined, state: 'limited', at_once: 2, running: 1, waiting: 3, free: 1, skills: [] },
    ],
    next: [order(43, 'Close the month', layla, { priority: 'urgent', due_at: '2027-03-20T14:00:00Z' }), ...WAITS, order(44, 'ملخص الأسبوع', layla, { priority: 'low' })], waits_for_a_budget: WAITS, waits_for_a_budget_in_all: 2, may_be_more: false, ...over,
} });

export const costOf = (over = {}) => ({ data: { of: { kind: 'order', id: 39 }, currency: 'USD', spent: money('12.000000', '0.250000', '0.000000', '12.250000', { not_billed: 1 }), used: { calls: 140, tokens: 900_000, pages: 0, searches: 0, seconds: 620, runs: 9 }, limits: [], with_what_is_under_it: true, ...over } });

/** Every answer of the pages of cost for the office 21, or for another. */
export const costAnswers = (office = 21, over = {}) => ({
    '/workforce/center/offices': workforceOffices(),
    ...Object.fromEntries(Object.entries({
        '/costs': overview(), ...Object.fromEntries(['department', 'deployment', 'role', 'project', 'order', 'run', 'model', 'provider', 'skill', 'source', 'purpose'].map((what) => [`/costs/by/${what}`, by])),
        '/costs/entries': entries(), '/costs/load': load(), '/costs/budgets': budgets(), '/costs/budgets/choices': choices(), '/costs/of/order/39': costOf(), ...over,
    }).map(([path, answer]) => [path.replace(/^(\w+ )?/, `$1/workforce/offices/${office}`), answer])),
});
