/*
 * Six invented skills as the addresses of the library and of an office tell them, one for each way one can stand.
 */
const lineOf = (key, name, name_ar, over = {}) => ({
    key, version: 1, name, name_ar, purpose: `What ${name.toLowerCase()} is for.`, purpose_ar: `الغرض من ${name_ar}.`, shelf: 'finance', departments: ['finance'], fits: [],
    effect: 'none', review: 'checks', cost: 'none', reach: 'company', data: 'confidential', needs_a_review: false, ...over,
});
const SAID = {
    something_is_missing: { en: 'Something it needs is not there.', ar: 'ينقصها شيء تحتاج إليه.' },
    not_permitted: { en: 'A right it asks for is not yours.', ar: 'تتطلب صلاحية ليست لديك.' },
    waits_for_review: { en: 'This version waits until somebody has reviewed its risk.', ar: 'ينتظر هذا الإصدار حتى يراجع أحد مخاطره.' },
    skill_is_off: { en: 'Somebody turned this skill off for every office.', ar: 'أوقف أحدهم هذه المهارة لكل المكاتب.' },
    its_piece_is_not_there: { en: 'Another part of the center does this and is not there yet.', ar: 'يقوم بذلك جزء آخر من المركز غير متوفر بعد.' },
};
const DEPARTMENTS = [{ key: 'finance', name: 'Finance', name_ar: 'المالية' }, { key: 'strategy', name: 'Strategy', name_ar: 'الاستراتيجية' }];

const LINES = [
    lineOf('financial_analysis', 'Financial analysis', 'التحليل المالي'),
    lineOf('receivables_review', 'Money customers owe', 'مستحقات العملاء'),
    lineOf('group_portfolio', 'Group portfolio', 'محفظة المجموعة', { shelf: 'strategy', departments: ['strategy'], reach: 'group' }),
    lineOf('decision_draft', 'Draft of a decision', 'مسودة قرار', { shelf: 'strategy', departments: ['strategy'], effect: 'draft', review: 'person', needs_a_review: true }),
    lineOf('plan_draft', 'Draft of a plan', 'مسودة خطة', { shelf: 'strategy', departments: ['strategy'], effect: 'draft', review: 'person', needs_a_review: true }),
    lineOf('open_task', 'Open a task', 'فتح مهمة', { shelf: 'work', effect: 'task', needs_a_review: true }),
];
const WHY = { decision_draft: 'waits_for_review', plan_draft: 'waits_for_review', open_task: 'skill_is_off' };
const HERE = { receivables_review: 'not_permitted', group_portfolio: 'something_is_missing', ...WHY };

const reasoned = (why) => ({ why: why ?? null, said: why === undefined ? null : SAID[why] });
const wholeOf = (line) => ({
    act: 'read_figures', input: { type: 'object' }, output: { type: 'object' }, tests: ['contract', 'without_its_data', 'another_company'],
    takes: [{ key: 'period', name: 'Period', name_ar: 'الفترة', required: false }, { key: 'question', name: 'The question', name_ar: 'السؤال', required: true }],
    gives: { figures: null, tables: [{ key: 'financial_summary', name: 'Financial summary', name_ar: 'الملخص المالي' }] },
    rights: [{ key: 'finance.view', name: 'View finance', name_ar: 'عرض المالية' }], more_with: [], needs: [], instead: [],
    works_for: DEPARTMENTS.filter(({ key }) => line.departments.includes(key)), suits: [],
});

/** `GET center/skills`. `on` names those somebody has put on since. */
export function skillLibrary({ governs = true, on = [], versions = {} } = {}) {
    const skills = LINES.map((line) => ({ ...line, version: versions[line.key] ?? 1, on: on.includes(line.key) || !(line.key in WHY), ...reasoned(on.includes(line.key) ? undefined : WHY[line.key]) }));

    return { data: { skills, counts: {}, departments: DEPARTMENTS, may: governs ? ['review', 'turn_off'] : [] } };
}

/** `GET center/skills/reviews`: what is not on. */
export const skillsWaiting = (over = {}) => ({ data: { skills: skillLibrary(over).data.skills.filter(({ on }) => !on) } });

/** `GET center/skills/{key}` */
export function skillInLibrary(key, { governs = true, passed = true, versions = [], ...over } = {}) {
    const line = skillLibrary(over).data.skills.find((one) => one.key === key);

    return { data: {
        ...line, ...wholeOf(line), versions, may: governs ? ['review', 'turn_off'] : [],
        check: { passed, found: passed ? [] : [{ key: 'found:acts_outside', text: 'It acts outside.', text_ar: 'تعمل خارج البيت.' }] },
    } };
}

const standing = (line) => ({
    ready: !(line.key in HERE), ...reasoned(HERE[line.key]),
    missing: HERE[line.key] === 'something_is_missing' ? [{ key: 'a_group', said: { en: 'An office of several companies', ar: 'مكتب لعدة شركات' } }] : [],
    lacks: HERE[line.key] === 'not_permitted' ? [{ key: 'finance.view_receivables', name: 'View receivables', name_ar: 'عرض الذمم المدينة' }] : [],
    use_instead: HERE[line.key] === 'not_permitted' ? [{ key: 'financial_analysis', name: 'Financial analysis', name_ar: 'التحليل المالي' }] : [],
});

/** `GET offices/{office}/skills` */
export const skillsHere = (lines = LINES) => ({ data: { skills: lines.map((line) => ({ ...line, ...standing(line), held_by: line.key === 'financial_analysis' ? 2 : 0 })), departments: DEPARTMENTS, counts: {} } });

/** `GET offices/{office}/skills/{key}` */
export function skillHere(key, { holders = [], uses = {} } = {}) {
    const line = LINES.find((one) => one.key === key);

    return { data: { ...line, ...wholeOf(line), ...standing(line), holders, uses: { of: 'yours', days: 30, count: 0, recent: [], ...uses } } };
}
