/*
 * The people and employees of an invented office, as its addresses answer: a tree with a gap, somebody who no longer
 * reaches the office, employees, one of them an officer, colleagues, and the work of the reader over two offices.
 */
export const PEOPLE_PAGES = ['workforce.overview', 'workforce.organisation', 'workforce.employees', 'workforce.employee', 'workforce.people', 'workforce.person', 'workforce.mine'];
export const PEOPLE_NOT_THERE_YET = /^\/workforce\/(offices\/\d+\/(probe|organisation|colleagues|performance|people|deployments|orders).*|mine\/(orders|who-works-on))$/;

const O = '/workforce/offices/21';
const finance = { id: 1, name: 'Finance', name_ar: 'المالية', key: 'finance', under: null, lead: 'd12', manager: 'u1' };
const buying = { id: 2, name: 'Purchasing', name_ar: 'المشتريات', key: 'purchasing', under: null, lead: null, manager: 'u3' };
const PEOPLE = { 1: ['Lina Haddad', 'لينا حداد'], 3: ['Omar Saleh', 'عمر صالح'], 4: ['Huda Nasser', 'هدى ناصر'] };
const EMPLOYEES = { 12: ['Layla', 'ليلى', 'Head of finance', 'رئيسة المالية', 'layla'], 13: ['Majed', 'ماجد', 'Accountant', 'محاسب', 'majed'], 14: ['Rana', 'رنا', 'Buyer', 'مشترية', 'rana'], 15: ['The legal officer', 'المسؤول القانوني', 'Legal officer', 'مسؤول قانوني', null] };

const person = (id, over = {}) => ({ id: `u${id}`, being: 'human', name: PEOPLE[id][0], name_ar: PEOPLE[id][1], title: null, title_ar: null, department: null, department_ar: null, look: { cast: null }, to: `/workforce/people/${id}`, ...over });
const employee = (id, over = {}) => ({ id: `d${id}`, being: 'ai', name: EMPLOYEES[id][0], name_ar: EMPLOYEES[id][1], title: EMPLOYEES[id][2], title_ar: EMPLOYEES[id][3], department: null, department_ar: null, look: { cast: EMPLOYEES[id][4] }, to: `/workforce/employees/${id}`, ...over });
const node = (who, over = {}) => ({ ...who, under: null, line: 'to_the_top', reviewer: null, department_id: null, is_an_owner: false, part: null, reaches_the_office: true, standing: null, level: null, officer: null, state: null, from_on: '2027-01-04', until_on: null, ...over });

export const NODES = [
    node(person(1), { is_an_owner: true, part: 'manager', standing: 'available' }),
    node(person(3), { under: 'u1', line: 'named', part: 'manager', department_id: 2, standing: 'busy' }),
    node(person(4), { under: 'u3', line: 'by_the_department', part: 'reviewer', department_id: 2, reaches_the_office: false }),
    node(employee(12), { under: 'u1', line: 'named', reviewer: 'u3', department_id: 1, level: 3, state: 'active' }),
    node(employee(13), { under: 'd12', line: 'by_the_department', reviewer: 'u1', department_id: 1, level: 2, state: 'active' }),
    node(employee(14), { under: 'u3', line: 'named', reviewer: 'u1', department_id: 2, level: 1, state: 'suspended' }),
    node(employee(15), { under: 'u1', line: 'named', reviewer: 'u3', level: 2, state: 'active', officer: 'legal' }),
];
export const organisation = (over = {}) => ({ data: {
    nodes: NODES, departments: [finance, buying], may: ['staff'],
    empty: [{ what: 'nobody_leads', department: { id: 2, name: 'Purchasing', name_ar: 'المشتريات' }, who: null }],
    former: { total: 2, people: [], employees: [{ ...employee(14), id: 'd9', name: 'Sami', name_ar: 'سامي', from_on: '2026-11-02', until_on: '2027-03-01' }] }, ...over,
} });

const short = (id) => ({ kind: 'employee', id, name: EMPLOYEES[id][0], name_ar: EMPLOYEES[id][1], title: EMPLOYEES[id][2], title_ar: EMPLOYEES[id][3], look: { cast: EMPLOYEES[id][4] } });
const human = (id) => ({ kind: 'person', id, name: PEOPLE[id][0], name_ar: PEOPLE[id][1] });
const row = (id, over = {}) => ({
    ...short(id), employee_id: id + 100, kind: 'permanent', role: 'accountant', specialist: null, officer: null, assistant_of: null, department: { id: 1, name: 'Finance', name_ar: 'المالية' },
    manager: human(1), reviewer: human(3), responsible: human(1), level: 2, at_once: 2, state: 'active', state_reason: null, state_reason_ar: null, state_at: '2027-02-10T08:00:00+00:00',
    held_back: [], version: 3, from_on: '2027-01-04', until_on: null, lock_version: 5, may: ['rename', 'place', 'limited', 'suspended', 'retired'], ...over,
});
export const EMPLOYEE_ROWS = [row(12, { level: 3 }), row(13, { manager: short(12) }), row(14, { state: 'suspended', department: { id: 2, name: 'Purchasing', name_ar: 'المشتريات' } }), row(15, { officer: 'legal', department: null })];

const terms = {
    duties: [{ en: 'Reads the bank every morning', ar: 'تراجع البنك كل صباح' }], goals: [{ en: 'Open items', ar: 'البنود المعلقة', target: '< 10' }], escalate_to: 'manager', review: {}, model: { policy: 'balanced', allowed: [] },
    limits: { at_once: 2, depth: 2, children: 5, attempts: 3, seconds: 900, pages: 40, tokens: 200000 }, budget: { run: '2.00', day: '10.00', month: null, currency: 'USD' },
};
export const whole = (id = 13, over = {}) => ({ data: {
    ...row(id), about: 'Keeps the books straight.', about_ar: 'يحافظ على انتظام الدفاتر.', in_force: { number: 3, approved_by: human(1), approved_at: '2027-02-10T08:00:00+00:00', terms }, open_version: null,
    skills: [{ key: 'read_the_books', name: 'Read the books', name_ar: 'قراءة الدفاتر', version: 1, ready: true, why: null, missing: [] }, { key: 'web', name: 'Search the web', name_ar: 'البحث في الشبكة', version: 1, ready: false, why: null, missing: [] }],
    leads: [], manages: [], reviews: [short(14)], open_orders: 2, in_hand: 2, to_review: 0, next_turn: '2027-07-09T04:00:00+00:00', ...over,
} });

const order = (id, over = {}) => ({
    id, title: `Work ${id}`, title_ar: `عمل ${id}`, who: employee(13), stage: 'queued', why: null, steps_done: 0, steps_known: null, due: '2027-07-20', is_overdue: false, priority: 'normal', to: `/workforce/work/${id}`, seen: 4, is_closed_to_you: false, ...over,
});
const colleague = (id, over = {}) => ({
    id: id * 10, person: { id, name: PEOPLE[id][0], name_ar: PEOPLE[id][1] }, part: 'member', title: 'Purchasing lead', title_ar: 'مسؤول المشتريات', look: { cast: null }, department: { id: 2, name: 'Purchasing', name_ar: 'المشتريات' }, manager: { id: 1, name: PEOPLE[1][0], name_ar: PEOPLE[1][1] },
    standing: 'busy', standing_until: null, standing_at: '2027-07-01T08:00:00+00:00', from_on: '2027-01-04', until_on: null, here: true, begins_later: false, reaches_the_office: true, lock_version: 2, may: ['change', 'leave'], ...over,
});
export const oneColleague = (over = {}, part = {}) => ({ data: {
    who: person(3, { title: 'Purchasing lead', title_ar: 'مسؤول المشتريات' }), is_you: false, colleague: colleague(3, part), reaches_the_office: true, is_an_owner: false, answers_for: [employee(14)], manages: [employee(14)], reviews: [], manages_people: [], departments: [{ id: 2, name: 'Purchasing', name_ar: 'المشتريات' }],
    assistants: [], in_hand: 1, answered_for: 2, to_review: 0, open_orders: 3, may: ['hand_over'],
    may_approve: [{ key: 'workforce_work_approve', may: true, why: null, permission: null }, { key: 'workforce_budget_raise', may: false, why: 'without_the_permission', permission: { name: 'Set budgets', name_ar: 'تحديد الميزانيات' } }], ...over,
} });

const home = { id: 21, name: 'Rosalie Trading', name_ar: 'روزالي للتجارة' };
const away = { id: 22, name: 'Gulf Harbour', name_ar: 'ميناء الخليج' };
export const mine = () => ({ data: { groups: [
    { what: 'asks_you', label: 'Asks you', label_ar: 'يسألك', total: 1, orders: [order(31, { stage: 'needs_answer', office: away, accepted_at: null, note: 'Which supplier?', note_ar: null, may: ['answer', 'pause'] })] },
    { what: 'to_review', label: 'To review', label_ar: 'للمراجعة', total: 0, orders: [] },
    { what: 'yours', label: 'In your hands', label_ar: 'بين يديك', total: 1, orders: [order(32, { who: person(1), office: home, accepted_at: null, may: ['pause', 'start', 'finish', 'accept', 'decline', 'ask_back', 'attach', 'done_outside'] })] },
    { what: 'declined', label: 'Declined', label_ar: 'اعتُذر عنه', total: 0, orders: [] }, { what: 'stands_still', label: 'Stands still', label_ar: 'متوقف', total: 0, orders: [] },
] } });

const told = (seq, type, facts, over = {}) => ({ seq, type, at: '2027-05-04T09:00:00+00:00', about: null, facts, who: { ...person(1) }, said: null, level: null, department: null, department_from: null, ...over });
export const history = () => ({ data: [told(9, 'deployment.placed', {}, { said: 'Its work was right for a quarter.' }), told(4, 'deployment.stage', { from: 'testing', to: 'active' })], meta: { more: true } });
export const officer = () => ({ data: { officer: 'legal', companies: [{
    company: { id: 7, name: 'Rosalie Trading', name_ar: 'روزالي للتجارة' }, why: null, to: '/legal/officer?entity=7', state: 'rests_until_due', mandate: { given_by: 'Lina Haddad', since: '2027-03-01', until: null, next_at: '2027-07-10T04:00:00+00:00', may: [] },
    pause: null, waiting: 1, runs: [{ id: 5, at: '2027-07-07T04:00:00+00:00', state: 'finished', name: null, name_ar: null, to: '/legal/officer/runs/5' }],
}] } });

const page = (data, more = {}) => ({ data, meta: { total: data.length, current_page: 1, per_page: 25, last_page: 1, ...more } });
export const peopleAnswers = () => ({
    [`${O}/organisation`]: organisation(),
    [`${O}/departments`]: { data: { may: ['open'], could_open: [], departments: [{ ...finance, position: 1, lead: short(12), manager: human(1), employees: 2, people: 1, closed_at: null, lock_version: 1, may: ['change', 'close'] }, { ...buying, position: 2, lead: null, manager: human(3), employees: 1, people: 2, closed_at: null, lock_version: 3, may: ['change', 'close'] }] } },
    [`${O}/employees`]: page(EMPLOYEE_ROWS),
    [`${O}/deployments/13`]: whole(), [`${O}/deployments/15`]: whole(15, { officer: 'legal' }),
    [`${O}/deployments/13/history`]: history(), [`${O}/deployments/15/officer`]: officer(),
    [`${O}/deployments/13/moves`]: { data: { can: true, why: [], details: [], open_orders: 2, needs: { held: true, approval: true, handover: false }, changes: [{ what: 'level', from: 2, to: 3 }, { what: 'department', from: { id: 1, name: 'Finance', name_ar: 'المالية' }, to: { id: 2, name: 'Purchasing', name_ar: 'المشتريات' } }] } },
    [`${O}/performance/13`]: { data: { measures: [
        { key: 'accepted', name: 'Results accepted', name_ar: 'نتائج مقبولة', share: '92.5', numerator: 37, denominator: 40, state: { code: 'counted', en: 'Counted', ar: 'محسوب' }, why: null },
        { key: 'sources', name: 'Sources that held', name_ar: 'مصادر ثبتت', share: null, numerator: 2, denominator: 3, state: { code: 'few', en: 'Too few', ar: 'قليل' }, why: { en: 'Too few were checked.', ar: 'ما فُحص قليل.' } },
    ] } },
    [`${O}/orders`]: page([order(31), order(33, { stage: 'running', steps_done: 2, steps_known: 5 })]),
    [`${O}/results`]: page([{ id: 8, title: 'Week of the bank', is_closed_to_you: false, state: 'accepted', state_text: { text: 'Accepted', text_ar: 'مقبولة' }, first_line: { text: 'Three items are open.', text_ar: 'ثلاثة بنود معلقة.' }, who: employee(13), at: '2027-07-06T08:00:00+00:00', to: '/workforce/results/8' }]),
    [`${O}/knowledge`]: page([]),
    [`${O}/people`]: { data: { may: ['take_in'], people: [colleague(3), colleague(4, { part: 'reviewer', standing: null })] } },
    [`${O}/people/candidates`]: { data: [{ id: 5, name: 'Yousef Karam', name_ar: 'يوسف كرم', is_a_colleague: false, may_review: true }, { id: 3, name: 'Omar Saleh', name_ar: 'عمر صالح', is_a_colleague: true, may_review: true }] },
    [`${O}/colleagues/3`]: oneColleague(),
    '/workforce/mine/orders': mine(),
});
