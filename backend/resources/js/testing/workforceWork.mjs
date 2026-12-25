/* The work of an invented office as its addresses answer: the board, one piece of work in each state, and results. */
export const NOUR = { id: 'd12', being: 'ai', title: 'Financial analyst', title_ar: 'محللة مالية', state: 'active', department: null, name: 'Nour', name_ar: 'نور', photo: null, to: '/workforce/employees/12' };
export const RANA = { id: 'u7', being: 'human', title: 'Accountant', title_ar: 'محاسبة', state: null, department: null, name: 'Rana Example', name_ar: 'رنا مثال', photo: null, to: '/workforce/colleagues/7' };
const AT = '2026-12-21T08:00:00Z';
const said = (key, text, textAr) => ({ key, text, text_ar: textAr });

export const lineOf = (id, title, more = {}) => ({
    id, office_id: 21, task_id: 100 + id, title, title_ar: null, is_closed_to_you: false, who: NOUR, department: null, stage: 'running', task_state: 'open', why: null, note: null, since: AT,
    steps_done: null, steps_known: null, due: '2026-12-28', due_zone: 'Asia/Kuwait', is_overdue: false, priority: 'normal', risk: 'routine', project_id: null, parent_id: null, at: AT, seen: 3, plan_version: 1, to: `/workforce/work/${id}`, ...more,
});
const rowOf = (order, more = {}) => ({ id: order.task_id, from: 'workforce', kind: 'general', title: order.title, is_closed_to_you: false, state: 'open', reason: null, due: order.due, holder: null, who: order.who, order_id: order.id, order, to: order.to, ...more });
const law = { id: 501, from: 'law', kind: 'renewal', title: 'رخصة المخزن', is_closed_to_you: false, state: 'blocked', reason: 'بانتظار الوزارة', due: '2026-12-24', holder: RANA, who: RANA, order_id: null, order: null, to: '/legal/status/4' };
const strategy = { id: 502, from: 'strategy', kind: 'research', title: 'قراءة سوق جدة', is_closed_to_you: false, state: 'open', reason: null, due: null, holder: null, who: null, order_id: null, order: null, to: '/strategy/plans/9' };
const kept = { ...rowOf(lineOf(6, null, { who: RANA, is_closed_to_you: true })), title: null, is_closed_to_you: true, to: null };

export const asking = () => rowOf(lineOf(4, 'أرقام الربع الأخير', { stage: 'needs_answer' }));
export const working = () => rowOf(lineOf(5, 'تكلفة التوصيل', { steps_done: 2, steps_known: 6 }));
const GROUPS = [['asks_you', 'Asks you a question', 'سؤال لك'], ['to_approve', 'Waits for your approval', 'بانتظار موافقتك'], ['to_review', 'To be looked at by you', 'بانتظار مراجعتك'], ['yours', 'Yours to do', 'عليك'], ['stands_still', 'Stands still', 'متوقف']];

export const board = ({ yours = { asks_you: [asking()] }, parts, may = ['give'] } = {}) => {
    const rows = parts ?? { now: [working()], held_up: [asking(), law], next: [strategy, kept], done: [] };

    return {
        data: { yours: GROUPS.map(([what, label, labelAr]) => ({ what, label, label_ar: labelAr, total: yours[what]?.length ?? 0, rows: yours[what] ?? [] })), parts: Object.entries(rows).map(([part, list]) => ({ part, total: part === 'held_up' && list.length > 0 ? 11 : list.length, rows: list })) },
        meta: { most: 8, may, as_of: '2026-12-22T09:00:00Z' },
    };
};
export const tasks = (rows = [working(), law, strategy]) => ({ data: rows, meta: { total: rows.length, page: 1, pages: 1, may: ['give'] } });

export const orderIn = (stage, more = {}) => ({
    data: {
        ...lineOf(4, 'أرقام الربع الأخير', { stage }), detail: null, kind: 'direct', purpose: 'معرفة سبب انخفاض هامش الربح', input: { period: { from: '2026-10-01', to: '2026-12-20' } }, expects: { result: 'جواب في أسطر' }, sources: [], expected_outcome: null, look_on: null,
        skill: null, playbook: null, limits: {}, attempts: 1, version: 2, asked_by: RANA, on_behalf_of: RANA, responsible: RANA, reviewer: null, came_from: null, about: null, needs_permissions: [], parent: null, children: [], needs: [], holds_up: [], waits_for: null, decided_at: null, run: null, links: [],
        aims: [{ number: 1, purpose: 'معرفة سبب انخفاض هامش الربح', input: {}, expects: {}, due: null, why: null, by: RANA, at: AT }], said: [], trail: [{ id: 1, seq: 1, type: 'order.given', at: AT, who: RANA, about: null, facts: [], why: null }], may: ['redirect', 'reassign', 'pause', 'cancel'], ...more,
    },
});
export const question = (more = {}) => orderIn('needs_answer', { waits_for: { what: 'answer', asked: 'أي شركة تقصد؟', at: AT }, may: ['answer', 'redirect', 'cancel'], ...more });

const step = (position, title, titleAr, state, more = {}) => ({ position, kind: 'skill', title, title_ar: titleAr, state, why: null, tries: 1, began_at: null, ended_at: null, gave: null, is_closed_to_you: false, is_kept_from_before: false, may_be_missing: false, ...more });
export const run = (more = {}) => ({
    id: 31, number: 2, state: 'running', plan_version: 1, employee_version: 2, steps_done: 1, steps_known: 3, step: 'Margins', heard_at: '2026-12-22T08:59:00Z', not_before: null, why: null, outcome: null, asked: null, cost: null, began_at: AT, ended_at: null,
    steps: [
        step(1, 'Sales by month', 'المبيعات شهراً بشهر', 'done', { ended_at: AT, gave: { figures: 4, tables: 1, findings: 0, sources: 2, unknown: 1 } }), step(2, 'Margins', 'هامش الربح', 'running', { began_at: AT, tries: 2 }),
        step(3, 'Words of a model', 'صياغة نموذج', 'waiting', { kind: 'words', may_be_missing: true }),
    ], ...more,
});
export const runs = (list = [run(), run({ id: 30, number: 1, state: 'over', outcome: 'failed', why: said('source_is_silent', 'A source did not answer.', 'لم يجب أحد المصادر.') })], asks = null) => ({ data: list, meta: { asks, may: [], seen: 3 } });

const check = (key, name, nameAr, passed, why = null) => ({ key, name, name_ar: nameAr, passed, why });
export const resultLine = (id, state, more = {}) => ({
    id, order_id: 4, run_id: 31, number: 1, form: 'report', title: 'أرقام الربع الأخير', is_closed_to_you: false, state, state_text: said(state, state, state), why: null, is_final: state === 'passed', first_line: { text: 'The margin fell by 2.4%.', text_ar: 'انخفض هامش الربح بنسبة 2.4%.' },
    who: NOUR, plan_version: 1, is_of_a_former_aim: false, at: AT, to: `/workforce/results/${id}`, to_order: '/workforce/work/4', to_review: null, ...more,
});
export const results = (rows = [resultLine(9, 'passed'), resultLine(8, 'in_review', { to_review: '/workforce/quality/reviews/3' })], withheld = 0) => ({ data: rows, meta: { total: rows.length, page: 1, pages: 1, withheld } });
export const result = (state = 'passed', more = {}) => ({
    data: {
        ...resultLine(9, state), content: {}, answer: [{ text: 'The margin fell by 2.4%.', text_ar: 'انخفض هامش الربح بنسبة 2.4%.' }],
        findings: [{ key: 'margin.fell', part: 'a', severity: 'urgent', words: { en: 'Costs rose in November.', ar: 'ارتفعت التكاليف في نوفمبر.' } }, { key: 'disagree.margin', part: 'a', severity: 'notable', words: { en: 'Two answers name another margin.', ar: 'ذكر جوابان هامشين مختلفين.' } }],
        figures: [
            { key: 'net', part: 'a', label: { en: 'Net sales', ar: 'صافي المبيعات' }, value: '1250.500', currency: 'KWD', unit: 'money', as_of: '2026-12-20', source: null, unknown: null, estimated: true, said: null },
            { key: 'cost', part: 'a', label: { en: 'Delivery cost', ar: 'تكلفة التوصيل' }, value: null, currency: 'KWD', unit: 'money', as_of: null, source: null, unknown: 'no_cost_yet', estimated: false, said: said('no_cost_yet', 'No cost is recorded.', 'لم تُسجل أي تكلفة.') },
        ],
        tables: [{ id: 'by_shop', part: 'a', title: { en: 'By shop', ar: 'حسب المتجر' }, columns: [{ key: 'shop', kind: 'text', label: { en: 'Shop', ar: 'المتجر' } }, { key: 'share', kind: 'figure', label: { en: 'Share', ar: 'الحصة' } }, { key: 'net', kind: 'figure', label: { en: 'Net sales', ar: 'صافي المبيعات' } }], rows: [{ shop: 'السالمية', share: { value: '61.5', unit: 'percent', currency: null, unknown: null, estimated: false }, net: { value: null, unit: 'money', currency: 'KWD', unknown: 'no_cost_yet', estimated: false } }] }],
        sources: [{ kind: 'report', id: 2, title: 'تقرير المبيعات', as_of: '2026-12-20' }], coverage: [{ covered: 78, of: 81, unit: 'days', what: 'days' }], unknown: [{ why: said('no_cost_yet', 'No cost is recorded.', 'لم تُسجل أي تكلفة.') }],
        assumptions: [{ key: 'rate', words: { en: 'The rate of today was used for all months.', ar: 'استُخدم سعر اليوم لكل الأشهر.' } }], advice: [{ words: { en: 'Agree on delivery prices again.', ar: 'إعادة الاتفاق على أسعار التوصيل.' } }], words: null, parts: [],
        checks: [check('names_its_sources', 'Names its sources', 'يذكر مصادره', true), check('agrees', 'Does not contradict itself', 'لا يناقض نفسه', false, said('agrees', 'Two parts name another margin.', 'ذكر جزآن هامشين مختلفين.'))],
        checked_at: AT, note: null, settled_by: null, settled_at: null, may: ['file'], formats: ['pdf', 'xlsx', 'csv'], ...more,
    },
});

export const whom = () => ({ data: [{ ...NOUR, held: null, may_review: false }, { ...NOUR, id: 'd13', name: 'Salem', name_ar: 'سالم', held: said('paused', 'It is paused.', 'موقوف مؤقتاً.'), may_review: false }, { ...RANA, held: null, may_review: true }], meta: { may: ['give'] } });
export const methods = (fits = true) => ({
    data: !fits ? [] : [{
        key: 'margins', name: 'Margins of a period', name_ar: 'هوامش فترة', for: 'Says why a margin changed.', for_ar: 'يوضح سبب تغير الهامش.', form: 'report', skills: ['finance'], who: [], is_ready: true, why: null,
        fields: [{ name: 'market', label: { en: 'Market', ar: 'السوق' }, type: 'text', choices: [], is_needed: true }, { name: 'depth', label: { en: 'How deep', ar: 'مدى التفصيل' }, type: 'choice', choices: [{ value: 'short', label: { en: 'Short', ar: 'مختصر' } }], is_needed: false }],
    }, { key: 'cash', name: 'Cash in sight', name_ar: 'النقد المتوقع', for: 'Looks ahead.', for_ar: 'ينظر إلى المقبل.', form: 'report', skills: ['cash'], who: [], is_ready: false, why: [said('source_missing', 'No bank account is connected.', 'لا يوجد حساب بنكي مرتبط.')], fields: [] }],
});
