/* Invented messages, meetings and assistants, as `/workforce/offices/{o}` answers. Nobody here exists. */
import { NOUR, RANA, resultLine, results, tasks, whom } from './workforceWork.mjs';

const both = (en, ar) => ({ en, ar });
export const SALEM = { ...NOUR, id: 'd13', name: 'Salem', name_ar: 'سالم', title: 'Market researcher', title_ar: 'باحث أسواق', to: '/workforce/employees/13' };
export const HALA = { ...NOUR, id: 'd40', name: 'Hala', name_ar: 'هلا', title: 'Personal assistant', title_ar: 'مساعدة شخصية', to: '/workforce/employees/40' };
export const READER = { ...RANA, id: 'u1', name: 'Test Reader', name_ar: 'قارئ التجربة', title: 'Owner', title_ar: 'المالك', to: '/workforce/colleagues/1' };
export const FAISAL = { ...RANA, id: 'u9', name: 'Faisal Example', name_ar: 'فيصل مثال', title: 'Purchasing', title_ar: 'المشتريات', to: '/workforce/colleagues/9' };

export const cameOut = (more = {}) => ({
    result: 9, withheld: false, lines: [both('The second supplier is 4.2% cheaper for the same gloves.', 'المورد الثاني أرخص بنسبة 4.2% للقفازات نفسها.'), both('Its delivery took 11 days in the last quarter.', 'استغرق توصيله 11 يوماً في الربع الأخير.')],
    sources: 3, unknown: 1, disagreements: [], needs: [], as_of: '2026-12-21T08:20:00Z', to: '/workforce/results/9?office=21', ...more,
});
const aboutOrder = { kind: 'order', id: 4, title: 'Compare the glove suppliers', title_ar: null, to: '/workforce/work/4?office=21' };
export const refOf = (more = {}) => ({ kind: 'result', id: 9, title: 'Glove prices', state: 'passed', to: '/workforce/results/9?office=21', ...more });
export const WITHHELD = { kind: 'withheld', id: null, title: null, state: null, to: null };

export const message = (id, more = {}) => ({
    id, kind: 'note', at: '2026-12-21T08:00:00Z', words: 'The second price list came this morning. Please use it.', words_are_gone: false, from: RANA, on_behalf_of: null, to: READER,
    about: aboutOrder, refs: [], withheld: 0, answers: null, asked: null, in_your_inbox: { why: 'to_you', read_at: '2026-12-21T08:10:00Z' }, told: null, ...more,
});
export const unread = () => message(51, { in_your_inbox: { why: 'mention', read_at: null }, refs: [refOf(), WITHHELD], withheld: 1 });
export const request = (more = {}) => message(52, {
    kind: 'request', words: 'What did the gloves cost in the last quarter?', from: NOUR, on_behalf_of: READER, to: SALEM, in_your_inbox: null,
    asked: { id: 5, title: 'Cost of the gloves', stage: 'completed', stage_said: both('Completed', 'مكتمل'), why: null, due_on: null, to: '/workforce/work/5?office=21', came_out: cameOut() }, ...more,
});
export const sent = () => message(53, { from: READER, to: RANA, in_your_inbox: null, told: [{ person: 'Rana Example', why: 'to_you', told_at: '2026-12-21T08:01:00Z', read_at: null }, { person: 'Faisal Example', why: 'mention', told_at: null, read_at: null }] });
export const messages = (rows = [unread(), request(), message(50)], meta = {}) => ({ data: rows, meta: { total: rows.length, page: 1, pages: 1, inbox: 2, unread: 1, may: ['write', 'request'], ...meta } });
export const thread = (rows = [message(50), sent(), unread()], may = ['write', 'request']) => ({ data: { id: 51, thread: rows, may } });

export const head = (id, state, more = {}) => ({
    id, subject: 'Choosing the glove supplier', kind: 'work', state, outcome: null, room: null, called_by: READER, asked_by: null, starts_at: null, opened_at: '2026-12-21T08:00:00Z', ended_at: null, to: `/workforce/meetings/${id}?office=21`, persons: 3, employees: 2, ...more,
});
export const meetings = (rows = [head(70, 'open'), head(71, 'asked', { subject: 'The late containers', opened_at: null, asked_by: NOUR, persons: 1, employees: 0 }), head(72, 'planned', { subject: 'Stock for the spring', kind: 'planning', opened_at: null, starts_at: '2026-12-28T07:00:00Z' })], may = ['call']) => ({ data: rows, meta: { total: rows.length, page: 1, pages: 1, may } });
export const now = (more = []) => ({ data: [{ meeting: 70, room: null, kind: 'work', since: '2026-12-21T08:00:00Z', people: [1, 7], employees: [], subject: 'Choosing the glove supplier', is_yours_to_open: true }, ...more] });
export const closedNow = { meeting: 79, room: null, kind: 'work', since: '2026-12-21T08:30:00Z', people: [9], employees: [], subject: null, is_yours_to_open: false };

export const point = (id, words, state = 'noted', more = {}) => ({
    id, words, words_are_gone: words === null, by: RANA, at: `2026-12-21T08:${String(id).padStart(2, '0')}:00Z`, state, answers: null, refs: [], seen: 1, belongs_to: 'here', decided_at_page: null, decided_by: null, decided_at: null, note: null, to: null, due_on: null, order: null, may: [], ...more,
});
export const minutesOf = (more = {}) => ({
    people: [
        { who: READER, did: 'joined', joined_at: '2026-12-21T08:01:00Z', left_at: null, stays: [{ from: '2026-12-21T08:01:00Z', to: null }], keeps_words: true }, { who: RANA, did: 'left', joined_at: '2026-12-21T08:02:00Z', left_at: '2026-12-21T08:50:00Z', stays: [{ from: '2026-12-21T08:02:00Z', to: '2026-12-21T08:50:00Z' }], keeps_words: false },
        { who: FAISAL, did: 'invited', joined_at: null, left_at: null, stays: [], keeps_words: null },
    ],
    employees: [
        { who: NOUR, asked_for: 'Which supplier is cheaper for the same gloves?', did: 'gave', why_not: null, order: { id: 5, stage: 'completed', to: '/workforce/work/5?office=21' }, gave: cameOut() },
        { who: SALEM, asked_for: 'What do others in the market pay?', did: 'works_on_it', why_not: null, order: { id: 6, stage: 'running', to: '/workforce/work/6?office=21' }, gave: null },
    ],
    evidence: [refOf({ title: 'Glove prices of the last quarter' }), point(14, 'The signed offer is in the file of the supplier.', 'noted', { refs: [refOf({ kind: 'order', id: 4, title: 'Compare the glove suppliers' }), WITHHELD] })],
    questions: [point(12, 'Can they deliver before the season?', 'open', { may: ['answer', 'take_back'], by: READER }), point(10, 'Is the quality the same?', 'answered')],
    options: [point(16, 'Split the order between both.')],
    said: [point(11, 'Yes, both have the same certificate.', 'noted', { answers: 10, by: READER, may: ['take_back'] }), point(13, 'We should not depend on one supplier.')],
    disagreements: [point(17, 'The price alone does not decide it: the first one was never late.', 'noted'), { id: null, words: null, found: both('Two sources give another price: 1.250 and 1.310 KWD.', 'مصدران يذكران سعرين مختلفين: 1.250 و1.310 KWD.'), to: '/workforce/results/9?office=21' }],
    decisions: [
        point(20, 'Order the spring stock from the second supplier.', 'proposed', { may: ['decide'] }), point(21, 'Keep the first supplier as a reserve.', 'approved', { decided_by: 'Test Reader', decided_at: '2026-12-21T08:40:00Z', note: 'For one year.' }),
        point(22, 'Enter the market of Dubai.', 'proposed', { belongs_to: 'strategy', decided_at_page: '/strategy/decisions' }),
    ],
    actions: [
        point(30, 'Ask the second supplier for a written delivery date.', 'proposed', { to: FAISAL, due_on: '2026-12-27', may: ['give'], came_out: null }),
        point(31, 'Compare the freight costs of both.', 'given', { to: NOUR, due_on: null, order: { id: 8, stage: 'running', to: '/workforce/work/8?office=21' }, came_out: null }),
    ],
    withheld: 0, digest: 'd'.repeat(64), confirmed: null, ...more,
});
export const meeting = (state = 'open', more = {}, minutes = {}) => ({ data: {
    ...head(70, state), aim: 'To choose who delivers the gloves for the spring.', agenda: ['Prices', 'Delivery times', 'Who decides'], why: null, limits: {}, keeps_words: true, about: aboutOrder, seen: 4,
    may: { open: ['leave', 'write', 'invite', 'ask_an_employee', 'decide', 'give', 'end'], asked: ['agree', 'decline'], planned: ['open', 'move', 'invite', 'call_off'], ended: ['decide', 'give', 'confirm'] }[state] ?? [], minutes: minutesOf(minutes), in_short: null, ...more,
} });
/** Nobody has done anything in it yet. */
export const bare = (state, more = {}) => meeting(state, { opened_at: state === 'open' ? '2026-12-21T08:00:00Z' : null, starts_at: '2026-12-28T07:00:00Z', ...more }, {
    people: [{ who: READER, did: 'invited', joined_at: null, left_at: null, stays: [], keeps_words: null }], employees: [], evidence: [], questions: [], options: [], said: [], disagreements: [], decisions: [], actions: [],
});
export const heldWithoutMe = () => meeting('ended', {
    ended_at: '2026-12-21T09:00:00Z', outcome: 'ended', may: [], in_short: {
        was_there: false, lines: [both('Joined: 2 of 3 people who were invited.', 'انضم 2 من 3 أشخاص دُعوا.'), both('Decided: Keep the first supplier as a reserve.', 'تقرر: Keep the first supplier as a reserve.')],
        yours: [point(30, 'Ask the second supplier for a written delivery date.', 'given', { to: READER, due_on: '2026-12-27', order: { id: 8, stage: 'queued', to: '/workforce/work/8?office=21' } })],
    },
}, { said: [point(13, null)], confirmed: { by: 'Rana Example', at: '2026-12-21T09:10:00Z', still: false } });

export const tick = (permission, name, nameAr, more = {}) => ({ permission, allowed: false, name, name_ar: nameAr, says: `${name}: totals and lists.`, says_ar: `${nameAr}: المجاميع والقوائم.`, opens: [], open_work: 0, ...more });
export const assistant = (more = {}) => ({ data: {
    assistant: { ...HALA, state: 'active' }, may_ask_for_one: false, is_ready: true, context: { kind: 'workforce_assistant', id: '40' },
    offered: [
        tick('reports.view', 'View reports', 'عرض التقارير', { allowed: true, opens: [both('Report as a file', 'تقرير في ملف')], open_work: 2, says: 'Every report and its figures.', says_ar: 'كل التقارير وأرقامها.' }),
        tick('dashboard.view', 'View dashboard', 'عرض لوحة التحكم', { says: 'Open the executive dashboard and its summary cards.', says_ar: 'فتح اللوحة الرئيسية وبطاقاتها الموجزة.' }),
        tick('strategy.view', 'View the strategic center', 'عرض المركز الاستراتيجي', { opens: [both('Executive brief', 'موجز تنفيذي')], says: 'Goals, plans and what stands behind them.', says_ar: 'الأهداف والخطط وما تستند إليه.' }),
    ],
    allowed_at: '2026-12-20T08:00:00Z', speaks_freely: false, limits: [both('It approves nothing for you.', 'لا يعتمد شيئاً نيابةً عنك.'), both('It writes to nobody in your name.', 'لا يكتب إلى أحد باسمك.')],
    waits: { asks_you: 1, to_review: 0, yours: 3, stands_still: 0 }, messages: { inbox: 4, unread: 1 }, meetings: 2, ...more,
} });
export const noAssistant = () => assistant({ assistant: null, may_ask_for_one: true, is_ready: false, context: null, offered: [], allowed_at: null });

const line = (id, title, stage, more = {}) => ({ id, title, stage, stage_said: both(stage, stage), why: null, due_on: null, to: `/workforce/work/${id}?office=21`, ...more });
export const talk = (more = {}) => ({ data: {
    who: { ...NOUR, state: 'active' }, context: { kind: 'workforce_employee', id: '12' }, has_more: [], doing: [line(5, 'Cost of the gloves', 'running', { due_on: '2026-12-28' })], held_up: [line(6, 'Freight in March', 'needs_answer', { why: both('It asks which company you mean.', 'يسأل أي شركة تقصد.') })],
    done: [line(4, 'Compare the glove suppliers', 'completed', { came_out: cameOut() })], cost: { actual: [{ currency: 'USD', amount: '1.200000' }], estimated: [{ currency: 'USD', amount: '0.300000' }], unknown: null }, may: ['give_work'], why_not: null, ...more,
} });
export const offer = (more = {}) => ({ type: 'offer', key: 'workforce_work', label: both('Give this as work', 'إسناد هذا عملاً'), about: 'Nour', holds: [both('A result with its sources', 'نتيجة مع مصادرها')], path: '/workforce/offices/21/employees/12/work', parameters: { question: 'Compare the freight' }, can_make: true, why_not: null, ...more });
export const answered = (blocks, id = 91) => ({ data: { conversation: { id: 33, title: 'Freight' }, joined: false, question: { id: id - 1, role: 'user', state: 'answered', content: 'Compare the freight', blocks: [], sources: [] }, message: { id, role: 'assistant', state: 'answered', blocks, sources: [{ label: 'Compare the glove suppliers', href: '/workforce/work/4?office=21', kind: 'workforce_order' }] } } });

export const TALK_PAGES = ['workforce.messages', 'workforce.messages.one', 'workforce.meetings', 'workforce.meetings.one', 'workforce.assistant'];
export const choices = () => ({ data: { department: [{ value: 3, name: 'Finance', name_ar: 'المالية' }], role: [] } });
/** Answers by the address behind the office 21; one with a method in front answers that alone. */
export const talkAnswers = (over = {}) => ({
    '/ai/conversations': { data: [], meta: { kept_days: null } }, '/ai/capabilities': { data: {} },
    ...Object.fromEntries(Object.entries({
        '/messages': messages(), '/messages/51': thread(), 'POST /messages/51/read': { data: { inbox: 2, unread: 0 } }, '/meetings': meetings(), '/meetings/now': now(), '/meetings/70': meeting(), '/assistant': assistant(), '/employees/40/talk': talk({ who: HALA, context: { kind: 'workforce_assistant', id: '40' } }),
        '/employees/12/talk': talk(), '/performance/12': { data: { measures: [] } }, '/whom': whom(), '/choices': choices(), '/tasks': tasks(), '/results': results([resultLine(9, 'passed', { title: 'Glove prices' })]), ...over,
    }).filter(([at]) => !at.includes('/ai/')).map(([path, answer]) => { const [method, at] = path.includes(' ') ? path.split(' ') : [null, path]; return [`${method ? `${method} ` : ''}/workforce/offices/21${at}`, answer]; })),
    ...Object.fromEntries(Object.entries(over).filter(([at]) => at.includes('/ai/'))),
});
