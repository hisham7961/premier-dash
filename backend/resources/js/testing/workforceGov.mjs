/*
 * What governs an invented office, as its addresses tell of it: requests of each kind and of the older centers, the levels
 * with a rule and lent permissions, what rests and what is being stopped, and the trail.
 */
import { costOf } from './workforceCost.mjs';

const said = (key, name, name_ar) => ({ key, name, name_ar });
const person = (id, name) => ({ kind: 'person', id, name, name_ar: name, title: null, title_ar: null });
const employee = (id, name, name_ar, title, title_ar, cast) => ({ kind: 'employee', id, name, name_ar, title, title_ar, look: { cast } });
export const NURA = employee(12, 'Nura Salem', 'نورة سالم', 'Financial Analyst', 'محللة مالية', 'w01');
export const OMAR = employee(14, 'Omar Adel', 'عمر عادل', 'Market Researcher', 'باحث أسواق', 'm02');
const [SAMI, HUDA, ME] = [person(5, 'Sami Hadi'), person(6, 'Huda Nasser'), person(1, 'Test reader')];

const PERMISSION = { reports: said('reports.view', 'View reports', 'عرض التقارير'), finance: said('finance.view', 'View finance', 'عرض المالية'), orders: said('orders.view', 'View orders', 'عرض الطلبات') };
const APPOINT = said('workforce.appoint', 'Appoint employees', 'تعيين الموظفين');
const GOVERN = said('workforce.govern', 'Govern the workforce', 'حوكمة القوى العاملة');
const ACTS = [
    ['read_figures', 'Read figures', 'قراءة الأرقام', 1, 2], ['draft_document', 'Draft a document', 'كتابة مسودة مستند', 1, 2], ['make_report', 'Make a report', 'إعداد تقرير', 1, 2], ['ask_approval', 'Ask for an approval', 'طلب اعتماد', 1, 1],
    ['open_task', 'Open a task', 'فتح مهمة', 3, 3], ['ask_colleague', 'Ask a colleague', 'سؤال زميل', 3, 3], ['hand_over', 'Hand work over', 'تسليم عمل', 4, 4], ['open_meeting', 'Open a meeting', 'فتح اجتماع', 3, null],
].map(([key, name, name_ar, from, by_itself_from]) => ({ ...said(key, name, name_ar), from, by_itself_from }));
const act = (key) => { const { name, name_ar } = ACTS.find((one) => one.key === key); return said(key, name, name_ar); };

const OPERATIONS = {
    version: said('workforce.version.approve', 'Approve the terms of an AI employee', 'اعتماد شروط عمل موظف ذكاء اصطناعي'), grant: said('workforce.grant.give', 'Give an AI employee more permissions for a time', 'منح موظف ذكاء اصطناعي صلاحيات أكثر لمدة'),
    work: said('workforce.work.approve', 'Let work of an AI employee go on', 'الإذن باستمرار عمل موظف ذكاء اصطناعي'), budget: said('workforce.budget.raise', 'Set or raise a budget', 'وضع ميزانية أو رفعها'),
    law: said('legal.filing.submit', 'Approve a filing', 'اعتماد إقرار'),
};
const DIGEST = 'a'.repeat(64);
const lineOf = (id, kind, title, title_ar, over = {}) => ({
    id, office_id: 21, operation: OPERATIONS[kind], of: 'workforce', answered_here: true, to: `/workforce/approvals/${id}?office=21`, status: 'pending', title, title_ar, version: '1', digest: DIGEST, asked_by: SAMI, asked_at: '2026-12-21T08:00:00Z', note: null,
    decided_by: null, decided_at: null, answer: null, expires_at: null, may: ['approve', 'refuse'], waits_for_you: true, why_not_yours: null, takes: null, ...over,
});
const PREPARED = { code: 'you_prepared_it', en: 'You prepared this yourself, so somebody else decides it.', ar: 'أعددت هذا بنفسك، فيبتّ فيه شخص آخر.' };
export const LINES = {
    version: lineOf(7, 'version', 'Nura Salem, version 3', 'نورة سالم، الإصدار 3', { version: '3', expires_at: '2027-01-04T08:00:00Z' }),
    work: lineOf(8, 'work', 'Work of Omar Adel: Compare the prices of three rivals', 'عمل عمر عادل: مقارنة أسعار ثلاثة منافسين'),
    grant: lineOf(9, 'grant', 'More permissions for Omar Adel for a time', 'صلاحيات أكثر لعمر عادل لمدة', { may: ['withdraw'], waits_for_you: false, why_not_yours: PREPARED, asked_by: ME }),
    budget: lineOf(10, 'budget', 'The whole office', 'المكتب كله', { may: [], waits_for_you: false, takes: { key: 'workforce.manage_budgets', name: 'Set budgets of the workforce', name_ar: 'وضع ميزانيات القوى العاملة' } }),
    law: lineOf(11, 'law', null, null, { of: 'law', answered_here: false, to: '/legal/approvals?request=11', digest: null, may: [], waits_for_you: false, takes: { key: 'legal.filing.approve', name: 'Approve filings', name_ar: 'اعتماد الإقرارات' } }),
    done: lineOf(4, 'version', 'Nura Salem, version 2', 'نورة سالم، الإصدار 2', { status: 'approved', may: [], waits_for_you: false, decided_by: HUDA, decided_at: '2026-12-01T09:00:00Z' }),
};
const metaOf = (rows, over = {}) => ({ total: rows.length, current_page: 1, per_page: 25, last_page: 1, ...over });
/** The list as the server narrows it. */
export const approvals = (lines = Object.values(LINES)) => ({ query }) => {
    const rows = lines.filter((one) => (query.get('for') !== 'me' || one.waits_for_you) && (!query.get('status') || one.status === query.get('status')) && (!query.get('of') || one.of === query.get('of')));

    return { data: rows, meta: metaOf(rows) };
};

const say = (en, ar) => ({ en, ar });
const text = (label, words) => ({ label, kind: 'text', text: words, href: null });
const STEP = { action: 'requested', from: null, to: 'pending', by: SAMI, at: '2026-12-21T08:00:00Z', note: null, because: [] };
const decides = (permissions, people = [ME, HUDA]) => ({ permissions, second_person: true, people, more: 0 });
const whole = (line, over) => ({ data: { ...line, in_the_way: [], decides: decides([GOVERN]), asked: [text(say('About', 'الموضوع'), say(line.title, line.title_ar))], about: null, steps: [STEP], ...over } });
const [SKILL, BEFORE] = [said('cash_forecast', 'Cash outlook', 'توقع السيولة'), said('stock_review', 'Stock review', 'مراجعة المخزون')];

export const versionRequest = (over = {}, about = {}) => whole(LINES.version, {
    decides: decides([APPOINT, GOVERN]),
    asked: [
        text(say('About', 'الموضوع'), say(LINES.version.title, LINES.version.title_ar)), { label: say('Autonomy', 'الاستقلالية'), kind: 'count', count: 3 },
        { label: say('Permissions', 'الصلاحيات'), kind: 'list', items: [say('View finance', 'عرض المالية'), say('View reports', 'عرض التقارير')], more: 0 },
        { label: say('Budget', 'الميزانية'), kind: 'money', amount: '40.00', currency: 'USD', decimals: 2 },
    ],
    about: {
        kind: 'version', id: 31, employee: NURA, state: 'in_review', number: 3, before: 2,
        changes: [
            { what: 'level', from: 2, to: 3 }, { what: 'permissions', added: [PERMISSION.reports], taken_away: [PERMISSION.orders] }, { what: 'skills', added: [SKILL], taken_away: [] },
            { what: 'budget', from: { run: null, day: null, month: null, currency: null }, to: { run: '1.00', day: null, month: '40.00', currency: 'USD' } },
        ],
        budget: { run: '1.00', day: null, month: '40.00', currency: 'USD' }, missing: [], test: { passed: true, covers: [SKILL, BEFORE], at: '2026-12-20T10:00:00Z', why: null }, ...about,
    },
    ...over,
});
export const workRequest = (over = {}, about = {}) => whole(LINES.work, {
    asked: [text(say('About', 'الموضوع'), say(LINES.work.title, LINES.work.title_ar)), { label: say('Acts', 'الأفعال'), kind: 'list', items: [say('Open a task', 'فتح مهمة')], more: 0 }],
    about: {
        kind: 'work', id: 39, employee: OMAR, state: 'needs_approval', acts: [act('open_task')], questions: [], limits: { money: '2.50', currency: 'USD', pages: 30 }, risk: 'moderate', sources: [said('public', 'Public pages', 'الصفحات العامة')], is_the_same: true, ...about,
    },
    ...over,
});
export const planRequest = (over = {}, about = {}) => whole(LINES.work, {
    asked: [text(say('About', 'الموضوع'), say('Monthly review of finance', 'مراجعة المالية الشهرية'))],
    about: {
        kind: 'plan', id: 12, number: 2, title: 'Monthly review of finance', state: 'proposed', risk: 'moderate', employee: OMAR, steps: 2, cost: null, to: '/workforce/projects/12', is_the_same: true,
        parts: [{ title: 'Results of the month', title_ar: 'نتائج الشهر', employee: OMAR }, { title: 'What is owed', title_ar: 'المستحقات', employee: null }], ...about,
    },
    ...over,
});
export const grantOf = (id, state, over = {}) => ({
    id, employee: OMAR, order_id: 39, permissions: [PERMISSION.reports, PERMISSION.orders], acts: [act('make_report')], fields: [], purpose: 'The comparison of the three rivals', because: 'It cannot see our own prices without it.', state: said(state, state, state), ends_at: '2026-12-28T21:00:00Z',
    asked_by: SAMI, asked_by_itself: false, asked_at: '2026-12-21T08:00:00Z', given_by: state === 'asked' ? null : HUDA, given_at: state === 'asked' ? null : '2026-12-21T09:00:00Z', ended_by: null, ended_at: null, ended_because: null, approval_id: 9, may: [], ...over,
});
export const grantRequest = () => whole(LINES.grant, {
    asked: [text(say('About', 'الموضوع'), say(LINES.grant.title, LINES.grant.title_ar)), text(say('What for', 'الغرض'), say('The comparison of the three rivals', 'مقارنة المنافسين الثلاثة'))],
    about: { kind: 'grant', ...grantOf(3, 'asked') }, decides: decides([GOVERN], []) });
export const lawRequest = () => whole(LINES.law, { asked: [], decides: { permissions: [said('legal.filing.approve', 'Approve filings', 'اعتماد الإقرارات')], second_person: true, people: null, more: 0 } });

const LEVELS = [['Answers', 'يجيب', 'Reads, thinks and drafts when somebody asks.', 'يقرأ ويفكر ويكتب المسودات حين يُطلب منه.'], ['Prepares', 'يُعدّ', 'Prepares reports and findings by itself and tells of them.', 'يُعدّ التقارير والنتائج من نفسه ويخبر بها.'],
    ['Takes part', 'يشارك', 'Opens tasks and asks colleagues, within what its terms name.', 'يفتح المهام ويسأل الزملاء ضمن ما تذكره شروط عمله.'], ['Leads', 'يقود', 'Plans work and hands it on to others, within what its terms name.', 'يخطط العمل ويوزعه على غيره ضمن ما تذكره شروط عمله.']];
export const policyOf = (id, key, rule, over = {}) => ({
    id, act: act(key), rule: rule === 'forbid' ? said('forbid', 'Forbidden', 'ممنوع') : said('approve', 'Only with an approval', 'باعتماد فقط'), data: null, department: null, brand: null, activity: null, because: 'Tasks for colleagues are looked at first.', set_by: HUDA, set_at: '2026-12-10T08:00:00Z',
    ended_by: null, ended_at: null, ended_because: null, may: ['end'], ...over,
});
export const governance = (over = {}) => ({ data: {
    levels: LEVELS.map(([name, name_ar, says, says_ar], at) => ({ level: at + 1, name, name_ar, says, says_ar, employees: at === 1 ? [NURA] : at === 2 ? [OMAR] : [] })), acts: ACTS,
    never: [said('write_odoo', 'Write in Odoo', 'الكتابة في أودو'), said('pay', 'Pay', 'الدفع'), said('sign', 'Sign', 'التوقيع'), said('contact_outside', 'Contact anybody outside', 'التواصل مع أي جهة خارجية'), said('change_rights', 'Change rights', 'تغيير الصلاحيات')],
    policies: [policyOf(1, 'open_task', 'approve'), policyOf(2, 'read_figures', 'forbid', { data: 'restricted', department: { id: 4, name: 'Marketing', name_ar: 'التسويق' } })],
    policies_before: [policyOf(3, 'make_report', 'forbid', { ended_by: HUDA, ended_at: '2026-12-12T08:00:00Z', ended_because: 'No longer needed.', may: [] })],
    grants: [grantOf(3, 'asked', { may: ['withdraw'] }), grantOf(2, 'in_force', { may: ['take_back'] }), grantOf(1, 'ran_out')], may: ['set_policy', 'ask_grant'], ...over,
} });
export const governanceChoices = () => ({ data: {
    acts: [...ACTS.map(({ key }) => act(key)), said('spend', 'Spend money', 'إنفاق المال')], rules: [said('forbid', 'Forbidden', 'ممنوع'), said('approve', 'Only with an approval', 'باعتماد فقط')], departments: [{ id: 4, name: 'Marketing', name_ar: 'التسويق' }],
    brands: [{ id: 6, name: 'Invented Care', name_ar: 'عناية مبتكرة' }], activities: [{ key: 'retail', name: 'Retail', name_ar: 'التجزئة' }], fields: [said('money', 'Amounts of money', 'المبالغ المالية'), said('names', 'Names and descriptions', 'الأسماء والأوصاف')],
    permissions: Object.values(PERMISSION), most_days: 30, employees: [NURA, OMAR], work: [{ id: 39, title: 'Compare the prices of three rivals', stage: 'running', employee: 14 }],
} });

const SCOPES = { office: ['The whole office', 'المكتب كله'], department: ['A department', 'قسم'], employee: ['An employee', 'موظف'], run: ['A piece of work with its parts', 'عمل بأجزائه'], budget: ['What costs money', 'ما يكلّف مالاً'], everything: ['Everything', 'كل شيء'] };
const KINDS = { pause: said('pause', 'Pause', 'إيقاف مؤقت'), stop: said('stop', 'Emergency stop', 'إيقاف طوارئ') };
export const holdOf = (id, scope, state, over = {}) => ({
    id, office_id: scope === 'everything' ? null : 21, scope: said(scope, ...SCOPES[scope]), kind: KINDS.pause, about: null, why: 'The figures of November are wrong.', asked_by: HUDA, asked_at: '2026-12-22T08:30:00Z', ran: 2, still_running: state === 'stopping' ? 2 : 0,
    in_flight: state === 'stopping' ? { amount: '0.350000', currency: 'USD' } : null, state, confirmed_at: state === 'stopping' ? null : '2026-12-22T08:34:00Z', lifted_by: state === 'lifted' ? HUDA : null, lifted_at: state === 'lifted' ? '2026-12-22T09:00:00Z' : null,
    lifted_why: state === 'lifted' ? 'They were put right.' : null, may: state === 'lifted' ? [] : ['lift'], lifting_takes_a_reason: false, ...over,
});
const LAW_WAITS = said('the_law_is_not_read_meanwhile', 'Changes of the law on public pages would not be read meanwhile.', 'لن تُقرأ في الأثناء تغييرات القانون على الصفحات العامة.');
export const switches = () => [
    { what: said('research_company', 'Research on the web, for this company', 'البحث في الويب لهذه الشركة'), id: 7, name: 'Rosalie Trading', name_ar: 'روزالي للتجارة', on: true, stopped: null, warnings: [LAW_WAITS] },
    { what: said('provider', 'Provider of models', 'مزوّد نماذج'), id: 2, name: 'Invented provider', name_ar: 'مزوّد مخترع', on: false, stopped: null, warnings: [] },
];
export const emergency = (over = {}) => ({ data: {
    standing: [holdOf(5, 'department', 'stopping', { about: { id: 4, name: 'Marketing', name_ar: 'التسويق', to: '/workforce/organisation?department=4&office=21' } })],
    before: [holdOf(2, 'office', 'lifted', { kind: KINDS.stop })], may: ['office', 'department', 'employee', 'schedule', 'run', 'budget'], everywhere: true, scopes: Object.entries(SCOPES).map(([key, names]) => said(key, ...names)), switches: switches(), ...over,
} });
export const everything = (over = {}) => ({ data: { standing: [], before: [], may: ['everything'], everywhere: true, scopes: [said('everything', ...SCOPES.everything)], switches: [], ...over } });
export const targets = () => ({ data: { employees: [NURA, OMAR], departments: [{ id: 3, name: 'Finance', name_ar: 'المالية' }, { id: 4, name: 'Marketing', name_ar: 'التسويق' }], runs: [{ id: 39, title: 'Compare the prices of three rivals', stage: 'running', employee: 14 }, { id: 41, title: null, stage: 'queued', employee: 12 }] } });
export const foreseen = (over = {}) => ({ data: {
    in_flight: { amount: '0.350000', currency: 'USD' }, may: true, problems: [], work: { running: 2, waiting: 3, employees: 4, offices: 1 },
    warnings: [said('the_law_is_followed_up_by_nobody', 'The legal officer would stand still. Nobody in this office follows up the dates of the law.', 'سيتوقف المسؤول القانوني، ولن يتابع أحد في هذا المكتب مواعيد القانون.')],
    goes_on: [said('work_by_hand', 'What people do with their own hands.', 'ما يفعله الناس بأيديهم.'), said('the_older_centers', 'Law, strategy, finance and every other center.', 'القانون والاستراتيجية والمالية وكل مركز آخر.')],
    cannot: [said('what_was_sent_is_paid', 'What was sent to a provider already is billed.', 'ما أُرسل إلى مزوّد بالفعل يُحاسَب عليه.')], ...over,
} });

const entryOf = (id, action, by, kind, of, told = []) => ({ id, action, by, by_the_platform: by === null, about: { kind, id: of }, changes: {}, said: told, at: '2026-12-21T08:00:00Z' });
export const trail = (over = {}) => {
    const data = [
        entryOf(90, 'workforce.hold.placed', HUDA, 'WorkforceHold', 5, [{ what: 'scope', names: [said('department', ...SCOPES.department)] }]), entryOf(89, 'workforce.office.state_changed', HUDA, 'WorkforceOffice', 21, [{ what: 'state', of: 'office', from: 'on', to: 'paused' }]),
        entryOf(88, 'workforce.policy.set', HUDA, 'WorkforcePolicy', 1, [{ what: 'act', names: [act('open_task')] }, { what: 'rule', from: null, to: said('approve', 'Only with an approval', 'باعتماد فقط') }]),
        entryOf(87, 'workforce.grant.given', HUDA, 'WorkforceGrant', 2, [{ what: 'permissions', names: [PERMISSION.reports, PERMISSION.orders] }]), entryOf(86, 'workforce.something.new', null, 'SomethingNew', 3),
    ];

    return { data, meta: { ...metaOf(data), actions: data.map(({ action }) => action), people: [{ id: 6, name: 'Huda Nasser' }], ...over } };
};

export const GOV_PAGES = ['workforce.approvals', 'workforce.approvals.one', 'workforce.governance', 'workforce.emergency', 'workforce.trail'];
/** Every address of the piece in one office, and what one piece of work cost. */
export const govAnswers = ({ center = everything(), 'POST center/12/lift': lifted, ...over } = {}) => ({
    '/workforce/center/emergency': center, 'POST /workforce/center/emergency/12/lift': lifted, '/workforce/center/emergency/foreseen': foreseen({ work: { running: 5, waiting: 9, employees: 11, offices: 3 } }),
    ...Object.fromEntries(Object.entries({
        '/approvals': approvals(), '/approvals/7': versionRequest(), '/approvals/8': workRequest(), '/approvals/9': grantRequest(), '/approvals/11': lawRequest(), '/governance': governance(), '/governance/choices': governanceChoices(),
        '/emergency': emergency(), '/emergency/targets': targets(), '/emergency/foreseen': foreseen(), '/trail': trail(), '/costs/of/order/39': costOf(), ...over,
    }).map(([path, answer]) => { const [method, at] = path.includes(' ') ? path.split(' ') : [null, path]; return [`${method ? `${method} ` : ''}/workforce/offices/21${at}`, answer]; })),
});
