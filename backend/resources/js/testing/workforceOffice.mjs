/* An invented office as `GET /workforce/offices/{office}/now` tells it, and one of its people. Four floors of the sample house are left out. */
import { LAYOUTS } from '../office/samples.js';

export const OFFICE_PAGES = ['workforce.overview', 'workforce.office', 'workforce.employees', 'workforce.employee', 'workforce.orders', 'workforce.order', 'workforce.approvals', 'workforce.approvals.one', 'workforce.studio'];
/** The addresses of this piece that the written interface does not hold until it is made anew. */
export const OFFICE_NOT_THERE_YET = /^\/workforce\/(offices\/\d+\/(now|events|figures\/[du]\d+)|mine\/houses)$/;

const both = (en, ar) => ({ en, ar });
const DEPARTMENTS = { finance: { id: 1, key: 'finance', name: 'Finance', name_ar: 'المالية' }, legal: { id: 2, key: 'legal', name: 'Legal', name_ar: 'الشؤون القانونية' } };

export function layout() {
    const house = LAYOUTS.group();
    const arabic = { f1: 'الطابق الأرضي', f2: 'الطابق 1', r1: 'المالية', r2: 'الشؤون القانونية', 'f1.m': 'غرفة الاجتماعات' };
    const english = { f1: 'Ground floor', f2: 'Floor 1', r1: 'Finance', r2: 'Legal', 'f1.m': 'Meeting room' };
    const named = (one) => ({ ...one, label: english[one.id] ?? `Room ${one.id}`, label_ar: arabic[one.id] ?? `غرفة ${one.id}` });

    return { ...house, id: 'o21', version: 4, floors: house.floors.slice(0, 2).map((floor) => ({ ...named(floor), rooms: floor.rooms.map(named) })) };
}

export const figure = (id, name, over = {}) => ({
    id, being: id.startsWith('d') ? 'ai' : 'human', name, name_ar: `${name}-ع`, title: 'Accountant', title_ar: 'محاسب', role: 'accountant', department: DEPARTMENTS.finance, look: {}, to: null,
    state: 'available', mark: 'none', posture: 'sits', room: 'r1', seat: null, desk: { floor: 'f1', room: 'r1', seat: null }, is_at_work: false, said: both('Available', 'متاح'), why: null,
    since: '2026-12-25T08:00:00Z', last_heard: null, is_withheld: false, doing: null, meeting: null, waiting: null, elsewhere: null, may: ['talk', 'give_work', 'pause'], ...over,
});

export const FIGURES = [
    figure('d1', 'Layla', {
        state: 'working', mark: 'busy', is_at_work: true, seat: 'r1.d1:1', posture: 'works_at_desk', said: both('Working', 'يعمل'),
        doing: { order: 31, title: 'Week of the bank', stage: 'running', step: both('Read the books', 'قراءة الدفاتر'), steps_done: 3, steps_known: 5, steps_said: both('3 of 5 steps', '3 من 5 خطوات'), to: '/workforce/work/31?office=21' },
    }),
    figure('d2', 'Omar', { state: 'waiting_approval', mark: 'waits', seat: 'r1.d2:1', said: both('Waits for an approval', 'ينتظر موافقة'), why: both('Finance decides on it.', 'تبت فيه المالية.'), role: 'buyer' }),
    figure('d3', 'Huda', { state: 'failed', mark: 'failed', room: 'r2', department: DEPARTMENTS.legal, said: both('Did not succeed', 'لم ينجح'), desk: { floor: 'f1', room: 'r2', seat: null } }),
    figure('d4', 'Amal', { room: 'r8', desk: { floor: 'f2', room: 'r8', seat: null } }),
    figure('u7', 'Karim', { state: 'off', room: null, posture: 'away', said: both('Off', 'خارج العمل'), may: [], department: DEPARTMENTS.legal, desk: null }),
];

export function now(over = {}, id = 21) {
    const figures = over.figures ?? FIGURES;

    return { data: {
        seq: 40, office_id: id, as_of: '2026-12-25T08:24:00Z', poll_after: 5, known: 'k1', office: { id, kind: 'company', name: 'Rosalie Trading', name_ar: 'روزالي للتجارة', state: 'on', zone: 'Asia/Dubai', holds: [], may: ['talk', 'give_work', 'pause', 'arrange', 'meet'] },
        layout: layout(), gatherings: [{ id: 'm5', meeting: 5, room: 'f1.m', figures: ['u7', 'd4'], speaking: null, since: '2026-12-25T08:10:00Z', subject: 'Margin of the quarter', to: null }],
        counts: { employees: 4, people: 1, at_work: 1, states: {}, rooms: { r1: { at_work: 1, of: 2 }, r2: { at_work: 0, of: 1 }, r8: { at_work: 0, of: 1 } }, floors: { f1: { at_work: 1, of: 3 }, f2: { at_work: 0, of: 1 } }, pieces: {}, reviews_waiting: 0 },
        why: null, ...over, figures,
    } };
}

export const after = (over = {}) => ({ data: { ...now().data, resync: false, figures: [], gone: [], events: [], errands: [], next_after: null, ...over } });

export const panel = (id = 'd1', over = {}) => ({ data: {
    as_of: '2026-12-25T08:24:00Z', office_id: 21, figure: FIGURES.find((one) => one.id === id), work: id === 'd1' ? { order: 31, seen: 6, may: ['cancel'] } : null, gathering: null,
    manager: { being: 'human', name: 'Lina Haddad', name_ar: 'لينا حداد' }, reviewer: null, answers_for_it: null, level: 2, doing: [{ id: 32, title: 'Close the month', title_ar: null, stage: 'queued', stage_said: both('Queued', 'في الانتظار'), why: null, due_on: null, to: null }], held_up: [], done: [],
    steps: [{ position: 1, title: 'Open the books', title_ar: 'فتح الدفاتر', state: 'done', state_text: { text: 'Done', text_ar: 'تمت' } }, { position: 2, title: 'Read the books', title_ar: 'قراءة الدفاتر', state: 'running', state_text: { text: 'Running', text_ar: 'جارية' } }],
    reviews: [], approvals: [{ id: 9, to: '/workforce/approvals/9?office=21' }], timeline: [{ seq: 39, type: 'run_began', at: '2026-12-25T08:01:00Z', by: null, figure: 'd1', order: 31, title: 'Week of the bank', said: both('Work began', 'بدأ العمل') }], cost: null, ...over,
} });

export const houses = () => ({ data: [
    { id: 'o21', office_id: 21, kind: 'company', name: 'Rosalie Trading', name_ar: 'روزالي للتجارة', state: 'on', is_held: false, character: null, floors: 2, on_floors: [{ id: 'f1', at_work: 1, of: 3 }, { id: 'f2', at_work: 0, of: 1 }], at_work: 1, of: 4, states: {}, to: '/workforce/office?office=21' },
    { id: 'o22', office_id: 22, kind: 'company', name: 'Gulf Harbour', name_ar: 'ميناء الخليج', state: 'on', is_held: false, character: null, floors: 1, on_floors: [{ id: 'f1', at_work: 0, of: 0 }], at_work: 0, of: 0, states: {}, to: '/workforce/office?office=22' },
], meta: {} });
