/*
 * The rhythm of an invented office, as its addresses tell of it: the tower with the list behind each number, a day,
 * the schedules, what was heard of, and the health of the running. It is the 22nd of December 2026, noon in Kuwait.
 */
import { LINES } from './workforceGov.mjs';

const say = (en, ar) => ({ en, ar });
const NOW = '2026-12-22T09:00:00+00:00';
/** A moment as the clock of Kuwait shows it, as the server writes it beside the moment. */
const there = (at) => (at ? new Date(Date.parse(at) + 3 * 3600000).toISOString().slice(0, 16) : null);
const KUWAIT_TIME = { name: 'Kuwait Time', name_ar: 'توقيت الكويت' };
const being = (id, name, name_ar, title, title_ar, department, department_ar, cast) => ({ id: `d${id}`, being: 'ai', name, name_ar, title, title_ar, department, department_ar, look: { cast }, state: 'active', to: `/workforce/employees/${id}?office=21` });
export const LAYLA = being(12, 'Layla', 'ليلى', 'Financial Analyst', 'محللة مالية', 'Finance', 'المالية', 'w01');
export const OMAR = being(14, 'Omar', 'عمر', 'Market Researcher', 'باحث أسواق', 'Marketing', 'التسويق', 'm02');
const HUDA = { id: 'u6', being: 'human', name: 'Huda Nasser', name_ar: null, title: null, title_ar: null, department: null, department_ar: null, look: { cast: null }, state: null, to: '/workforce/people/6' };
const why = (key, en, ar) => ({ key, en, ar });
const NOBODY_LOOKED = why('nobody_looked_at_that_time', 'Nobody looked at that time. The server or its clock was not running.', 'لم ينظر أحد في ذلك الوقت. لم يكن الخادم أو ساعته يعمل.');
const orderIn = (id, title, stage) => ({ id, title, stage, to: `/workforce/work/${id}?office=21` });

/* ── Schedules ────────────────────────────────────────────────────────────────────────── */

/** With what the clock of the office shows. */
const clocked = (one) => ({ ...one, clock: KUWAIT_TIME, next_there: there(one.next_at), paused: one.paused && { ...one.paused, there: there(one.paused.since) } });
const WEEK = say('The week of sales', 'مبيعات الأسبوع');
export const scheduleOf = (id, over = {}) => clocked({
    id, does: 'work', names: WEEK, purpose: null, who: LAYLA, for: HUDA, every: 'week', at: '08:00', on_day: 7, from_on: null, zone: 'Asia/Kuwait', skill: null, method: { key: 'sales_review', names: say('Review of sales', 'مراجعة المبيعات') }, question: null, priority: 'normal',
    of_the_terms: false, proposed_by_the_employee: false, state: 'on', state_why: null, paused: null, next_at: '2026-12-27T05:00:00+00:00', waits: null,
    last: { slot: '2026-12-20', came_to: 'given', why: null, at: '2026-12-20T05:00:20+00:00', order: orderIn(39, 'The week of sales', 'completed') }, missed_in_a_row: 0, seen: 3, may: ['change', 'pause', 'end'], ...over,
});
export const SCHEDULES = {
    proposed: scheduleOf(7, { names: say('Prices of the rivals', 'أسعار المنافسين'), who: OMAR, every: 'workday', at: '08:15', on_day: null, state: 'proposed', next_at: null, last: null, proposed_by_the_employee: true, may: ['change', 'turn_on', 'end'] }),
    stopped: scheduleOf(5, { names: say('Closing of the month', 'إقفال الشهر'), every: 'month', on_day: 1, state: 'stopped', state_why: why('not_yours_to_give', 'The person it is done for may no longer give work here.', 'لم يعد من يُنجز له مخولاً بإسناد عمل هنا.'), next_at: null, may: ['change', 'turn_on', 'end'] }),
    week: scheduleOf(3),
    missed: scheduleOf(4, { names: say('Whether the figures are complete', 'اكتمال الأرقام'), every: 'day', at: '07:30', on_day: null, next_at: '2026-12-23T04:30:00+00:00', last: { slot: '2026-12-22', came_to: 'missed', why: NOBODY_LOOKED, at: '2026-12-22T08:00:00+00:00', order: null }, missed_in_a_row: 2 }),
    paused: scheduleOf(6, { names: say('The quarter', 'ربع السنة'), every: 'quarter', on_day: 5, paused: { since: '2026-12-10T08:00:00+00:00', why: 'Not before the audit' }, next_at: null, may: ['change', 'go_on', 'end'], of_the_terms: true }),
    dayEnd: scheduleOf(8, { does: 'day_end', names: say('The end of the day', 'نهاية اليوم'), who: null, every: 'day', at: '18:00', on_day: null, method: null, next_at: '2026-12-22T15:00:00+00:00', last: { slot: '2026-12-21', came_to: 'told', why: null, at: '2026-12-21T15:00:10+00:00', order: null } }),
};
const CLOCK = { zone: 'Asia/Kuwait', clock: KUWAIT_TIME, quiet_hours: { from: '22:00', until: '06:00' }, off_days: [5, 6], may: ['add', 'keep_quiet'] };
export const schedules = (rows = Object.values(SCHEDULES), over = {}) => ({ query }) => {
    const found = rows.filter(({ state }) => (query.get('state') ? state === query.get('state') : state !== 'ended'));

    return { data: found, meta: { total: found.length, page: 1, pages: 1, ...CLOCK, ...over } };
};
export const schedule = (one = SCHEDULES.missed) => ({ data: { ...one, before: [
    { slot: '2026-12-22', state: 'refused', came_to: 'missed', why: NOBODY_LOOKED, order: null, at: '2026-12-22T08:00:00+00:00' }, { slot: '2026-12-21', state: 'refused', came_to: 'refused', why: why('level_too_low', 'The level of the employee does not permit it.', 'لا يسمح مستوى الموظف بذلك.'), order: null, at: '2026-12-21T04:30:00+00:00' },
    { slot: '2026-12-20', state: 'finished', came_to: 'given', why: null, order: 31, at: '2026-12-20T04:30:00+00:00' },
] } });
const timeOf = ({ id, does, names, who }, at, day) => ({ schedule: id, does, names, who, at, there: there(at), day });
export const coming = (over = {}) => ({ data: [
    timeOf(SCHEDULES.dayEnd, '2026-12-22T15:00:00+00:00', '2026-12-22'), timeOf(SCHEDULES.missed, '2026-12-23T04:30:00+00:00', '2026-12-23'), timeOf(SCHEDULES.dayEnd, '2026-12-23T15:00:00+00:00', '2026-12-23'), timeOf(SCHEDULES.week, '2026-12-27T05:00:00+00:00', '2026-12-27'),
], meta: { clock: KUWAIT_TIME, until: '2026-12-29T00:00:00+03:00', zone: 'Asia/Kuwait', is_all: true, ...over } });
const fit = (key, names, over = {}) => ({ key, does: 'work', every: 'day', at: '08:00', on_day: null, method: 'cash_outlook', names, work: say('Cash outlook', 'توقع السيولة'), deployment: 12, who: LAYLA, stands: null, why_not: null, ...over });
export const fits = () => ({ data: [
    fit('money', say('Money', 'المال')), fit('week', say('The week', 'الأسبوع'), { every: 'week', on_day: 7, at: '09:00', method: 'sales_review', work: say('Review of sales', 'مراجعة المبيعات'), stands: 3 }),
    fit('brief', say('The brief of the morning', 'موجز الصباح'), { method: null, work: null, deployment: null, who: null, why_not: why('nobody_here_can_do_it', 'Nobody at work here has the skills for it.', 'لا أحد على رأس العمل هنا لديه المهارات لذلك.') }),
], meta: CLOCK });
/** The next times of a rhythm nobody has kept yet: here always those of eight on Sundays. */
export const when = () => ({ data: ['2026-12-27T05:00:00+00:00', '2027-01-03T05:00:00+00:00', '2027-01-10T05:00:00+00:00'].map((at) => ({ at, there: there(at) })), meta: CLOCK });
export const heard = () => ({ query }) => {
    const all = [
        { id: 9, trigger: { key: 'law_changed', names: say('A law changed', 'تغيّر قانون') }, is_critical: true, happened_at: '2026-12-22T06:00:00+00:00', happened_there: '2026-12-22T09:00', heard_at: '2026-12-22T06:01:00+00:00', state: 'given', why: null, of: 2, orders: [orderIn(44, 'What the new rule means', 'running')] },
        { id: 8, trigger: { key: 'sync_done', names: say('The books of the day are read', 'قُرئت دفاتر اليوم') }, is_critical: false, happened_at: '2026-12-22T03:00:00+00:00', happened_there: '2026-12-22T06:00', heard_at: '2026-12-22T03:00:00+00:00', state: 'joined', why: null, of: 1, orders: [orderIn(45, null, 'queued')] },
        { id: 7, trigger: { key: 'public_changed', names: say('A public source changed', 'تغيّر مصدر عام') }, is_critical: false, happened_at: '2026-12-21T03:00:00+00:00', happened_there: '2026-12-21T06:00', heard_at: '2026-12-21T03:00:00+00:00', state: 'nothing', why: why('enough_for_today', 'There were too many of these in a day. No more work was made of them.', 'ورد الكثير منها في يوم واحد. لم يُنشأ منها عمل آخر.'), facts: { pages: 7731 }, of: 1, orders: [] },
    ].filter(({ state }) => !query.get('state') || state === query.get('state'));

    return { data: all, meta: { total: all.length, page: 1, pages: 1, zone: 'Asia/Kuwait', triggers: [] } };
};

/* ── The tower ────────────────────────────────────────────────────────────────────────── */

const COUNTS = {
    employees: { at_work: 6, busy: 2, free: 4, suspended: 1, being_prepared: 0 },
    work: { open: 14, running: 2, queued: 3, waiting: 4, needs_answer: 2, needs_approval: 1, in_review: 2, stuck: 3, late: 1, at_risk: 2, critical: 1, high: 0, done_today: 5, done_with_a_result: 4, failed_today: 0 },
    schedules: { today: 1, missed: 1, due_and_waiting: 0, paused: 1, proposed: 1, stopped: 1 }, approvals: { for_you: 2 }, projects: { open: 3, stuck: 0, to_decide: 1, late: 0, finished_today: 0 }, quality: { waiting: 2, for_you: 1, waiting_long: 0, given_today: 3, sent_back_today: 1 },
};
const noughts = (counts) => Object.fromEntries(Object.entries(counts).map(([group, some]) => [group, Object.fromEntries(Object.keys(some).map((key) => [key, 0]))]));
export const tower = ({ counts = COUNTS, zone = 'Asia/Kuwait', as_of = NOW, ...over } = {}) => ({ data: {
    counts, clock: { late: false, last: null }, not_counted: [], cost_today: { day: '2026-12-22', currency: 'USD', actual: '0.41', estimated: '0.10', held: '0.05', total: '0.56', unmeasured: 1 },
    next: coming().data.slice(0, 3).map(({ schedule: id, names, who, at }) => ({ schedule: id, names, who, at, there: there(at) })), books_read: { oldest: '2026-12-22T03:10:00+00:00', why: null }, models: { state: 'closed', failures: 0, threshold: 5, opens_in: null },
    switches: [{ what: 'research_company', id: 7, name: say('Rosalie Trading', 'روزالي للتجارة'), on: true, stopped: null }, { what: 'provider', id: 2, name: say('Invented provider', 'مزوّد مخترع'), on: false, stopped: null }], ...over,
}, meta: { as_of, zone, clock: KUWAIT_TIME } });
/** An office on its first day: nothing is wrong, nothing waits and nothing was finished. */
export const quietTower = (over = {}) => tower({ counts: noughts(COUNTS), next: [], cost_today: null, books_read: { oldest: null, why: why('no_books_are_read', 'No books are read for this company.', 'لا تُقرأ دفاتر لهذه الشركة.') }, models: { state: 'off', failures: 0, threshold: 5, opens_in: null }, switches: [], ...over });

const officeBeside = (id, name, name_ar, over = {}) => ({ id, kind: 'company', name, name_ar, state: 'on', zone: 'Asia/Kuwait', clock: KUWAIT_TIME, held: null, counts: COUNTS, why: null, cost_today: tower().data.cost_today, cost_why: null, ...over });
const uncounted = { counts: null, cost_today: null, cost_why: null };
/** Every way an office can stand beside the others: with something wrong, quiet, at rest, turned off, and one that could not be counted. */
export const BESIDE = [
    officeBeside(30, 'Northern Group', 'المجموعة الشمالية', { kind: 'group', counts: noughts(COUNTS), cost_today: { ...tower().data.cost_today, actual: '0', estimated: '0', held: '0', total: '0', unmeasured: 0 } }),
    officeBeside(21, 'Rosalie Trading', 'روزالي للتجارة'),
    officeBeside(22, 'Gulf Harbour', 'ميناء الخليج', { zone: 'Asia/Dubai', clock: { name: 'United Arab Emirates Time', name_ar: 'توقيت الإمارات العربية المتحدة' }, state: 'stopped', held: { scope: 'office', kind: 'stop', since: '2026-12-22T06:00:00+00:00' }, cost_today: null, cost_why: why('its_costs_are_not_open_to_you', 'You may not see what this office costs.', 'لا تملك الاطلاع على تكلفة هذا المكتب.') }),
    officeBeside(23, 'Dune Studio', 'استوديو الكثيب', { state: 'off', ...uncounted, why: why('the_office_is_off', 'The office is turned off.', 'المكتب متوقف عن التشغيل.') }),
    officeBeside(24, 'Palm Bakery', 'مخبز النخلة', { ...uncounted, why: why('it_could_not_be_counted', 'It could not be counted now. The other offices are not touched by it.', 'تعذّر عدّ ما فيه الآن، ولا يمسّ ذلك المكاتب الأخرى.') }),
];
export const beside = (offices = BESIDE, { clock = { late: false, last: null }, ...meta } = {}) => ({ data: { clock, offices }, meta: { current_page: 1, last_page: 1, per_page: 12, total: offices.length, as_of: NOW, ...meta } });

const workLine = (id, title, over = {}) => ({
    id, office_id: 21, task_id: id, title, title_ar: null, is_closed_to_you: false, who: LAYLA, department: null, stage: 'blocked', task_state: 'open', why: { key: 'no_budget', text: 'No budget is in force.', text_ar: 'لا توجد ميزانية سارية.' }, note: null, since: NOW,
    steps_done: null, steps_known: null, due: '2026-12-21', is_overdue: true, priority: 'urgent', risk: 'routine', at: NOW, seen: 1, to: `/workforce/work/${id}?office=21`, others: [], ...over,
});
const listMeta = (count, rows) => ({ count, kind: count.split('.')[0], total: rows.length, page: 1, pages: 1, as_of: NOW });
export const LISTS = {
    'work.stuck': [workLine(41, 'Compare the prices of three rivals', { others: [OMAR] }), workLine(42, 'Cash of the next month', { due: null, is_overdue: false, priority: 'normal', stage: 'needs_answer', why: null }), workLine(43, null, { due: null, is_overdue: false, priority: 'normal' })],
    'employees.at_work': [{ id: 12, name: 'Layla', name_ar: 'ليلى', title: 'Financial Analyst', title_ar: 'محللة مالية', look: { cast: 'w01' }, department: { id: 3, name: 'Finance', name_ar: 'المالية' }, state: 'limited' }],
    'approvals.for_you': [LINES.version, LINES.work], 'schedules.missed': [SCHEDULES.missed],
    'quality.for_you': [{ id: 5, title: say('Cash of the next month', 'Cash of the next month'), state: 'waiting', at: '2026-12-21T09:00:00+00:00', to: '/workforce/quality/reviews/5?office=21' }, { id: 6, title: say(null, null), state: 'waiting', at: NOW, to: '/workforce/quality/reviews/6?office=21' }],
    'projects.to_decide': [{ id: 2, title: say('A second shop', 'A second shop'), state: 'to_decide', at: NOW, to: '/workforce/projects/2?office=21' }], 'work.late': [],
};

/* ── The day ──────────────────────────────────────────────────────────────────────────── */

const dayLine = (order, title, over = {}) => ({ order, title, to: `/workforce/work/${order}?office=21`, who: LAYLA, at: '2026-12-22T07:00:00+00:00', ...over });
export const day = ({ query } = { query: new URLSearchParams() }) => {
    const on = query.get('on') ?? '2026-12-22';

    const isOver = on < '2026-12-22';

    return { data: {
        day: on, today: '2026-12-22', zone: 'Asia/Kuwait', clock: KUWAIT_TIME, is_over: isOver, as_of: NOW, counts: { finished: 3, failed: 1, open: 60, late: 1, due_tomorrow: isOver ? null : 1, tomorrow: isOver ? null : 2 },
        finished: [dayLine(39, 'The week of sales', { result: 71 }), dayLine(40, 'Call the landlord', { who: HUDA, result: null }), dayLine(43, null, { result: 72 })],
        failed: [dayLine(46, 'Read the price lists', { who: OMAR, why: why('went_wrong', 'It went wrong three times.', 'تعذر إنجازه ثلاث مرات.'), since: { at: NOW, stage: 'running', ...say('Taken up again by Sara.', 'أعادت سارة العمل عليه.') } })],
        open: [dayLine(41, 'Compare the prices of three rivals', { stage: 'blocked', due_on: '2026-12-21' }), dayLine(42, 'Cash of the next month', { stage: 'needs_answer', due_on: null })],
        why_no_tomorrow: isOver ? why('what_was_set_is_not_kept', 'What was set for the day after is not kept. What comes next is on the page of schedules.', 'ما كان محدداً لليوم التالي لا يُحفظ. وما هو قادم يظهر في صفحة المواعيد الدورية.') : null,
        tomorrow: isOver ? null : { schedules: [SCHEDULES.missed, SCHEDULES.dayEnd].map(({ id, names, who }, at) => ({ schedule: id, names, who, at: ['2026-12-23T04:30:00+00:00', '2026-12-23T15:00:00+00:00'][at], there: ['2026-12-23T07:30', '2026-12-23T18:00'][at] })), due: [dayLine(47, 'Renew the licence', { due_on: '2026-12-23' })] },
        sentence: isOver ? say('Finished: 3. Did not succeed: 1. Open now: 60, of which late: 1.', 'أُنجز: 3. لم ينجح: 1. المفتوح الآن: 60، ومنها متأخر: 1.') : say('Finished: 3. Did not succeed: 1. Still open: 60, of which late: 1. Tomorrow: by schedule 2, due 1.', 'أُنجز: 3. لم ينجح: 1. لا يزال مفتوحاً: 60، منها متأخر: 1. غداً: حسب الجدول 2، ومستحق 1.'),
    } };
};

/* ── The health ───────────────────────────────────────────────────────────────────────── */

const rule = (key, by_itself, asks, what, done) => ({ key, by_itself, asks, what, done });
const RULES = [
    rule('failed', true, 'responsible', say('Work fails', 'يفشل العمل'), say('It is tried again after a pause that grows, a set number of times.', 'يُعاد بعد مهلة تطول، عدداً محدداً من المرات.')),
    rule('worker_or_server_stopped', true, 'nobody', say('The server or a worker stopped', 'توقف الخادم أو أحد منفّذيه'), say('Work goes on from its last finished step.', 'يستمر العمل من آخر خطوة مكتملة.')),
];
const RUNS = { going_on: 1, places: 3, gives_way_to: null, without_a_worker: 0, waiting: 2, waiting_since: '2026-12-22T08:55:00+00:00', ended: 40, failed: 0, tried_again: 2, taken_up_again: 1, seconds_half: 42, seconds_most: 610, tokens: 18250, pages: 12 };
export const health = (over = {}) => ({ data: {
    runs: RUNS, tools: [{ skill: 'sales', names: say('Sales', 'المبيعات'), used: 31, failed: 2, refused: 1, ms: 420, last_at: '2026-12-22T08:50:00+00:00' }, { skill: 'gone_by_now', names: null, used: 1, failed: 0, refused: 0, ms: null, last_at: '2026-12-22T08:00:00+00:00' }],
    schedules: { on: 5, due_and_waiting: 0, missed: 0 }, heard: { waiting: 1, came: 6 }, work: { open: 14, overdue: 1, waits_for_a_budget: 1, oldest: '2026-12-18T08:00:00+00:00' }, alarms: [],
    looks: [{ command: 'premier:workforce-turns', last: '2026-12-22T08:59:00+00:00', late: false }, { command: 'premier:workforce-orders', last: '2026-12-22T08:50:00+00:00', late: false }],
    models: { state: 'closed', failures: 0, threshold: 5, opens_in: null }, left_in_peace: [], as_of: NOW, hours: 24, what_is_done: RULES, ...over,
} });
export const troubled = () => health({
    runs: { ...RUNS, without_a_worker: 1, failed: 6, gives_way_to: 'sync' }, schedules: { on: 5, due_and_waiting: 2, missed: 1 }, models: { state: 'open', failures: 5, threshold: 5, opens_in: 120 },
    alarms: [{ key: 'failures', count: 6, of: null, words: say('Work that did not succeed in the last day: 6. Look at the causes before trying it again.', 'أعمال لم تنجح في اليوم الأخير: 6. انظر في الأسباب قبل إعادتها.') }, { key: 'quality', count: 3, of: 14, words: say('Omar: results of 3 pieces of work were sent back in a week.', 'عمر: أُعيدت نتائج 3 أعمال خلال أسبوع.') }],
    looks: [{ command: 'premier:workforce-turns', last: '2026-12-22T06:00:00+00:00', late: true }, { command: 'premier:workforce-orders', last: null, late: true }], left_in_peace: [{ skill: 'public_search', names: say('Search of public pages', 'البحث في الصفحات العامة'), until: '2026-12-22T09:20:00+00:00' }],
});
export const running = () => {
    const { alarms, ...now } = health().data;

    return { data: { ...now, offices: { on: 6, paused: 1 }, work: { open: 90, overdue: 4, oldest: now.work.oldest }, queue: { jobs: null, why: 'queue_does_not_answer' } } };
};

export const OPS_PAGES = ['workforce.tower', 'workforce.tower.count', 'workforce.day', 'workforce.schedules', 'workforce.schedules.item', 'workforce.health'];
/** Every address of the piece in one office. */
export const opsAnswers = (over = {}) => ({
    '/workforce/center/running': running(), '/workforce/mine/tower': beside(),
    ...Object.fromEntries(Object.entries({
        '/tower': tower(), ...Object.fromEntries(Object.entries(LISTS).map(([count, rows]) => [`/tower/${count}`, { data: rows, meta: listMeta(count, rows) }])), '/day': day, '/now': { data: { figures: [{ id: 'd12', being: 'ai', name: 'Layla', name_ar: 'ليلى', state: 'working', to: '/workforce/employees/12' }] } }, '/heard': heard(), '/health': health(),
        '/schedules': schedules(), '/schedules/coming': coming(), '/schedules/fits': fits(), '/schedules/when': when(), ...Object.fromEntries(Object.values(SCHEDULES).map((one) => [`/schedules/${one.id}`, schedule(one)])),
        '/schedules/whom': { data: [LAYLA], meta: { may: ['give'] } },
        '/methods': { data: [{ key: 'sales_review', name: 'Review of sales', name_ar: 'مراجعة المبيعات', is_ready: true, fields: [] }, { key: 'compare_two', name: 'Compare two offers', name_ar: 'مقارنة عرضين', is_ready: true, fields: [{ name: 'first', type: 'text', is_needed: true, label: say('First', 'الأول') }] }] }, ...over,
    }).map(([path, answer]) => { const [method, at] = path.includes(' ') ? path.split(' ') : [null, path]; return [`${method ? `${method} ` : ''}/workforce/offices/21${at}`, answer]; })),
});
