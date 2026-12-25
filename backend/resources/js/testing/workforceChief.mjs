/* Invented plans and projects of the Chief of Staff, in the shape the server answers them. */
const AT = '2026-12-22T09:00:00Z';
const said = (text, text_ar = text, key = undefined) => ({ ...(key ? { key } : {}), text, text_ar });
const nobody = { department: null, department_ar: null, look: { cast: null } };
const employee = (id, name, name_ar, title, title_ar) => ({ ...nobody, id: `d${id}`, being: 'ai', name, name_ar, title, title_ar, state: 'active', to: `/workforce/employees/${id}?office=21` });

export const CHIEF = employee(48, 'Nour', 'نور', 'Chief of Staff', 'مدير المكتب التنفيذي');
export const SAMI = employee(49, 'Sami', 'سامي', 'Market Researcher', 'باحث أسواق');
export const REEM = employee(50, 'Reem', 'ريم', 'Chief Strategy Officer', 'مدير الاستراتيجية');
export const HUDA = { ...nobody, id: 'u7', being: 'human', name: 'Huda', name_ar: 'هدى', title: null, title_ar: null, state: null, to: '/workforce/people/7' };

const NO_SCOUT = said('Nobody in this office has this role.', 'لا أحد في هذا المكتب يشغل هذا الدور.', 'nobody_has_this_role');
const step = (key, title, title_ar, who, more = {}) => ({
    key, title, title_ar, method: `${key}_picture`, skill: null, role: { key: `${key}_role`, name: who?.title ?? 'Opportunity Scout', name_ar: who?.title_ar ?? 'مكتشف الفرص' }, who, reviewer: null,
    after: [], at: 1, risk: 'routine', risk_text: said('usual', 'معتاد'), may_be_missing: false, why_nobody: null, instead: [], became: null, ...more,
});
/** Two that begin at once, one that waits for the first, and nobody for the second. */
export const steps = (became = {}) => [
    step('market', 'What is known of the market', 'ما يُعرف عن السوق', SAMI),
    step('demand', 'What public sources say', 'ما تقوله المصادر العامة', null, { may_be_missing: true, why_nobody: NO_SCOUT, instead: [SAMI] }),
    step('fit', 'How it fits', 'مدى الانسجام', REEM, { after: ['market'], at: 2 }),
].map((one) => ({ ...one, became: became[one.key] ?? null }));

export const became = (stage, more = {}) => ({ order_id: 31, stage, why: null, left_out: null, attempts: 0, began_at: null, ended_at: null, result: null, to: '/workforce/work/31', ...more });

const understood = (more = {}) => ({
    purpose: said('Launch of a brand or a line: hair care', 'إطلاق علامة أو خط منتجات: العناية بالشعر'), playbook: 'launch', version: 1, language: 'en', period: { range: 'last_365_days' },
    inputs: [{ key: 'subject', value: 'hair care', ...said('hair care', 'العناية بالشعر'), from: said('You said it', 'ذكرته في الطلب', 'said') }, { key: 'country', value: 'SA', ...said('Saudi Arabia', 'السعودية'), from: said('You said it', 'ذكرته في الطلب', 'said') }],
    known: {}, outside: [said('It orders nothing.', 'لا يطلب شراء أي شيء.', 'buy')], decides: said('The decision board decides', 'يُحسم في لوحة القرارات', 'strategic'), model: null, why_no_model: null, ...more,
});

export const plan = (more = {}) => ({
    can_begin: true, made_by: said('From a playbook', 'من دليل عمل', 'playbook'), chief: CHIEF, understood: understood(more.understood), question: null, problems: [], steps: steps(),
    missing: [{ step: 'demand', role: { key: 'opportunity_scout', name: 'Opportunity Scout', name_ar: 'مكتشف الفرص' }, needed: false, why: NO_SCOUT, instead: [SAMI] }],
    risk: 'moderate', cost: { state: 'nothing', amount: null, currency: null, why: null, ...said('No cost: only the built-in engines work', 'بلا تكلفة') }, limits: { steps: 12, at_once: 4, attempts: 3, seconds: 900 },
    will_not: [said('It orders nothing.', 'لا يطلب شراء أي شيء.', 'buy'), said('It pays nothing.', 'لا يدفع أي مبلغ.', 'pay')], ...more, understood: understood(more.understood),
});
/** As the server answers: with what was settled, and with what a model said in place of the wish to ask one. */
export const planFor = ({ body }) => {
    const { model, ...settled } = body.known ?? {};
    const proposed = model ? { by: 'model-x', playbook: 'launch' } : settled.proposed;

    return { data: plan({ understood: { known: { ...settled, ...(proposed ? { proposed } : {}) }, model: proposed?.by ?? null } }) };
};
/** A plan that cannot be made before one thing is known. */
export const asks = (more = {}) => plan({
    can_begin: false, steps: [], missing: [], question: {
        key: 'countries', step: null, field: null, type: 'several', more: true, ...said('Which countries are meant?', 'ما البلدان المقصودة؟'),
        choices: [{ value: 'KW', label: 'Kuwait', label_ar: 'الكويت' }, { value: 'SA', label: 'Saudi Arabia', label_ar: 'السعودية' }], ...more,
    },
});
const version = (number, state, more = {}) => ({ number, state, state_text: said(state), because: null, by: HUDA, accepted_as: null, accepted_by: null, accepted_at: null, approval_id: null, at: AT, ...more });
export const versionOf = (number, state, more = {}) => ({ ...plan(more), ...version(number, state), ...more, understood: understood(more.understood) });

const WORDS = { planning: 'Being planned', proposed: 'Waits for approval', running: 'Under way', stuck: 'Held up', to_decide: 'Waits for a decision', completed: 'Finished', refused: 'Refused', cancelled: 'Called off' };
export const projectLine = (id, state, more = {}) => ({
    id, title: `Project ${id}`, playbook: 'launch', state, state_text: said(WORDS[state]), state_at: AT, why: null, steps: null, priority: 'normal', priority_text: said('normal', 'عادية'), risk: 'routine', risk_text: said('usual', 'معتاد'),
    decides: said('The decision board decides', 'يُحسم في لوحة القرارات', 'strategic'), comes_first: null, due_on: null, look_on: null, chief: CHIEF, asked_by: HUDA, responsible: HUDA, order_id: null, at: AT, seen: 3, to: `/workforce/projects/${id}`, ...more,
});
export const projects = (rows, { may = ['ask'], counts = {} } = {}) => ({ data: rows, meta: { total: rows.length, page: 1, pages: 1, may, counts: Object.entries(WORDS).map(([state, text]) => ({ state, ...said(text), count: counts[state] ?? 0 })) } });
export const project = (state, more = {}) => ({ data: {
    ...projectLine(4, state), request: 'Assess launching hair care in Saudi Arabia', language: 'en', note: null, expected_outcome: null, came_from: null, plan: null, proposed: null, plans: [version(1, 'proposed')],
    result: null, verdict: null, led_to: [], lies_with: null, outcome: null, trail: [], may: [], ...more,
} });

export const playbooks = (may = ['ask']) => ({ data: [{
    key: 'launch', version: 1, name: 'Launch of a brand or a line', name_ar: 'إطلاق علامة أو خط منتجات', result: 'Whether it is worth launching', result_ar: 'هل يستحق الإطلاق', decides: said('The decision board decides', 'يُحسم في لوحة القرارات', 'strategic'),
    takes: [{ key: 'subject', required: true }, { key: 'country', required: true }], steps: steps().map(({ key, title, title_ar, method, after, may_be_missing, role }) => ({ key, title, title_ar, method, after, may_be_missing, role })),
}], meta: { may } });
