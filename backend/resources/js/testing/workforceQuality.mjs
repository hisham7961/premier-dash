/* The reviews, measures and models of an invented office, as its addresses answer. Every word comes with the answer, as it does there. */
import { NOUR, RANA, result } from './workforceWork.mjs';

const w = (code, en, ar) => ({ code, en, ar });
const AT = '2026-12-21T08:00:00Z';
export const SALEM = { ...NOUR, id: 'd13', name: 'Salem', name_ar: 'سالم', to: '/workforce/employees/13' };
export const AUDITOR = { ...NOUR, id: 'd14', name: 'Hessa', name_ar: 'حصة', title: 'Chief auditor', title_ar: 'كبيرة المدققين', to: '/workforce/employees/14' };
/** Whoever reads in these tests: the holder of `testing/workforce.mjs`. */
export const READER = { ...RANA, id: 'u1', name: 'Test reader', name_ar: 'قارئ', to: '/workforce/people/1' };

export const VERDICTS = {
    accepted: w('accepted', 'Accepted', 'مقبولة'), returned: w('returned', 'Sent back', 'أُعيدت'), refused: w('refused', 'Refused', 'مرفوضة'), cannot_say: w('cannot_say', 'Could not decide', 'تعذّر البت'),
    this_one_holds: w('this_one_holds', 'This one holds', 'هذه هي الصحيحة'), the_other_holds: w('the_other_holds', 'The other one holds', 'الأخرى هي الصحيحة'), both_stand: w('both_stand', 'Both stand, the disagreement stays open', 'تبقى الاثنتان ويبقى الخلاف مفتوحاً'),
    came_true: w('came_true', 'It came true', 'تحقق'), partly: w('partly', 'Partly', 'تحقق جزئياً'), did_not: w('did_not', 'It did not', 'لم يتحقق'),
};
const KINDS = { due: w('due', 'Before it counts', 'قبل اعتمادها'), sample: w('sample', 'Looked at afterwards', 'نظرة لاحقة'), third_look: w('third_look', 'Two results that contradict', 'نتيجتان متناقضتان') };
const LEVELS = { checks: w('checks', 'The checks alone', 'الفحوص وحدها'), reviewer: w('reviewer', 'A second look, by a person or another AI employee', 'نظرة ثانية من شخص أو موظف آخر'), person: w('person', 'A person', 'شخص'), qualified: w('qualified', 'A qualified person', 'شخص مؤهل') };
const STATES = { waiting: w('waiting', 'Waiting', 'بانتظار المراجعة'), given: w('given', 'Reviewed', 'تمت'), withdrawn: w('withdrawn', 'No longer needed', 'لم تعد مطلوبة') };
export const SEVERITIES = { note: w('note', 'Note', 'ملاحظة'), minor: w('minor', 'Minor', 'بسيطة'), material: w('material', 'Material', 'جوهرية'), critical: w('critical', 'Critical', 'حرجة') };
const ISSUES = { wrong_figure: w('wrong_figure', 'Wrong figure', 'رقم خاطئ'), missing_source: w('missing_source', 'Source missing', 'مصدر ناقص') };
const AI_LOOKED = w('an_ai_looked', 'An AI looked at this. It is no certificate of an auditor, a lawyer or an accountant.', 'نظر في هذا ذكاء اصطناعي. وليس شهادة من مدقق أو محامٍ أو محاسب.');

export const line = (id, { kind = 'due', state = 'waiting', verdict = null, title = 'هامش الربح لشهر نوفمبر', level = 'person', ...more } = {}) => ({
    id, kind: KINDS[kind], level: LEVELS[level], why: w('asked_by_its_risk', 'Its risk asks for it', 'تتطلبها درجة المخاطرة'), state: STATES[verdict ? 'given' : state], order: { id: 4, title, to: '/workforce/work/4?office=21' },
    made_by: NOUR, reviewer: READER, answers_to: null, verdict: verdict && VERDICTS[verdict], severity: null, method: verdict ? w('read_by_a_person', 'Read by a person', 'قرأه شخص') : null, findings: [], note: null, qualification: null, remarks: [], set_aside: null,
    asked_at: AT, given_at: verdict ? '2026-12-21T10:30:00Z' : null, digest: 'a'.repeat(64), lock_version: 3, to: `/workforce/quality/reviews/${id}?office=21`, ...more,
});
export const byAnAi = (id, more = {}) => line(id, { kind: 'sample', verdict: 'accepted', title: 'مخزون الفروع', reviewer: AUDITOR, answers_to: RANA, method: w('checked_again_by_an_ai', 'An AI looked: every check was made again and the figures were asked for again', 'نظر ذكاء اصطناعي: أُعيد كل فحص وطُلبت الأرقام من جديد'), remarks: [AI_LOOKED], ...more });
const FOUND = { issue: ISSUES.wrong_figure, severity: SEVERITIES.material, said: 'تذكر الدفاتر مبلغاً آخر.', evidence: [], order: { id: 6, to: '/workforce/work/6?office=21' } };
export const sentBack = (id, more = {}) => line(id, { verdict: 'returned', severity: SEVERITIES.material, findings: [FOUND], note: 'أعد القراءة من الدفاتر.', ...more });

const check = (key, name, name_ar, how, how_ar, state = 'passed', why = null, more = {}) => ({
    key, name, name_ar, how, how_ar, moment: w('after', 'Before it counted', 'قبل الاعتماد'), severity: SEVERITIES.critical, saw: {}, at: AT, may_be_set_aside: false, why,
    state: { passed: w('passed', 'Holds', 'مجتاز'), noted: w('noted', 'Holds, with a remark', 'مجتاز مع ملاحظة'), failed: w('failed', 'Does not hold', 'لم يُجتز'), not_applicable: w('not_applicable', 'Does not apply', 'لا ينطبق') }[state], ...more,
});
export const checks = ({ agrees = true, form = true } = {}) => [
    check('is_of_this_office', 'Right company', 'الشركة الصحيحة', 'Every figure and name belongs to the companies of this office.', 'كل رقم واسم يخص شركات هذا المكتب.'),
    check('agrees_with_the_engine', 'Figures agree with the books', 'الأرقام مطابقة للدفاتر', 'Each figure was asked for again and is the same: amount, currency and day.', 'طُلب كل رقم من جديد وجاء كما هو: المبلغ والعملة واليوم.', agrees ? 'passed' : 'failed', agrees ? null : w('another_amount', 'A figure is not what the books say.', 'أحد الأرقام ليس كما في الدفاتر.'), { saw: { compared: 6, agreed: agrees ? 6 : 5, moved_on: 0, not_asked: 0 } }),
    check('law_has_its_rule', 'Law has its rule', 'القانون مسنود بقاعدة', 'What is said of the law rests on an approved rule.', 'ما يُقال عن القانون يقوم على قاعدة معتمدة.', 'not_applicable', w('no_question_of_law', 'It says nothing of the law.', 'لا يذكر شيئاً عن القانون.')),
    check('is_what_was_asked', 'Is what was asked for', 'مطابق للمطلوب', 'It has the form and the language that were asked for.', 'بالشكل واللغة المطلوبين.', form ? 'passed' : 'failed', form ? null : w('not_in_the_form', 'It is not in the form that was asked for.', 'ليس بالشكل المطلوب.'), { may_be_set_aside: true }),
    check('says_what_is_missing', 'Says what is missing', 'يصرّح بالنواقص', 'What was not read or is not known is said.', 'يذكر ما لم يُقرأ وما ليس معروفاً.', 'noted', w('something_is_missing_and_said', 'Something is missing, and it says so.', 'ينقصه شيء، وقد صرّح به.')),
];

const list = (of) => Object.values(of);
const content = () => {
    const { data } = result();

    return Object.fromEntries(['answer', 'parts', 'figures', 'tables', 'findings', 'sources', 'coverage', 'unknown', 'assumptions', 'advice', 'words'].map((key) => [key, data[key]]));
};
/** `GET quality/reviews/{id}` */
export const review = (over = {}, one = line(41)) => ({ data: {
    ...one, may: ['give'], why_not: [], verdicts: ['accepted', 'returned', 'refused', 'cannot_say'].map((key) => VERDICTS[key]), choices: { issues: list(ISSUES), severities: list(SEVERITIES) },
    result: { id: 9, number: 2, form: 'report', state: 'in_review', made_at: AT, model: null, to: '/workforce/results/9?office=21', content: content() },
    beside: null, beside_is_hidden: false, differences: [], checks: checks(), may_be_set_aside: [], before: [], ...over,
} });
export const contradiction = (over = {}) => review({
    verdicts: ['this_one_holds', 'the_other_holds', 'both_stand', 'cannot_say'].map((key) => VERDICTS[key]),
    beside: { id: 7, number: 1, form: 'report', state: 'passed', made_at: AT, model: null, to: '/workforce/results/7?office=21', content: content(), made_by: SALEM, order: { id: 8, title: 'مبيعات الربع الأخير', to: '/workforce/work/8?office=21' } },
    differences: [{ key: 'net', label: { en: 'Net sales', ar: 'صافي المبيعات' }, as_of: '2026-12-20', currency: 'KWD', unit: 'money', this: '1250.500', other: '1205.500' }], ...over,
}, line(42, { kind: 'third_look' }));

/** `GET quality/reviews` */
export const reviews = (rows = [line(41), byAnAi(40), sentBack(39)], total = rows.length) => ({ data: rows, meta: { total, page: 1, per_page: 25, last_page: Math.ceil(total / 25), choices: { states: list(STATES), kinds: list(KINDS), verdicts: list(VERDICTS) } } });

/** `GET quality` */
export const quality = (over = {}) => ({ data: {
    days: 30, waiting: { all: 12, due: 9, sample: 2, third_look: 1, mine: 3, oldest_at: '2026-12-18T07:15:00Z' }, given: { all: 41, accepted: 33, returned: 6, refused: 1, cannot_say: 1, by_people: 28, by_ai: 13 }, results: 118,
    checks: checks().map(({ key, name, name_ar, how, how_ar }, index) => ({ key, name, name_ar, how, how_ar, made: 118 - index, failed: [4, 2, 0, 0, 0][index] })),
    issues: [{ ...ISSUES.wrong_figure, count: 5 }, { ...ISSUES.missing_source, count: 2 }], needs_a_look: [line(41), line(42, { kind: 'third_look', title: 'مبيعات الربع الأخير' }), line(43, { reviewer: AUDITOR, kind: 'sample', title: 'مخزون الفروع' })], may: ['review', 'change_rules'], ...over,
} });
export const noQuality = () => quality({ waiting: { all: 0, due: 0, sample: 0, third_look: 0, mine: 0, oldest_at: null }, given: { all: 0, accepted: 0, returned: 0, refused: 0, cannot_say: 0, by_people: 0, by_ai: 0 }, results: 0, checks: [], issues: [], needs_a_look: [], may: [] });

/** `GET orders/{order}/quality`: sent back once, corrected, and accepted. */
export const workQuality = (over = {}) => ({ data: {
    order: { id: 4, title: 'هامش الربح لشهر نوفمبر', to: '/workforce/work/4?office=21', stage: 'completed', look_on: '2027-01-31', expected_outcome: null }, before: checks().slice(0, 1),
    results: [
        { id: 8, number: 1, form: 'report', state: 'sent_back', made_at: AT, model: null, to: '/workforce/results/8?office=21', checks: checks({ agrees: false }), reviews: [sentBack(39)] },
        { id: 9, number: 2, form: 'report', state: 'passed', made_at: '2026-12-21T09:00:00Z', model: null, to: '/workforce/results/9?office=21', checks: checks(), reviews: [line(41, { verdict: 'accepted' })] },
    ],
    outcomes: ['came_true', 'partly', 'did_not', 'cannot_say'].map((key) => VERDICTS[key]), may: ['say_outcome', 'ask_for_a_look'], ...over,
} });

/** `GET quality/rules` */
export const rules = (over = {}) => {
    const look = { routine: LEVELS.checks, moderate: LEVELS.reviewer, sensitive: LEVELS.person };
    const sample = { routine: 5, moderate: 15, sensitive: 25 };

    return { data: {
        number: 2, rules: { look: { routine: 'checks', moderate: 'reviewer', sensitive: 'person' }, sample, least_sample: 20, books_days: 3, public_days: 180, kinds: { research: { sample: { moderate: 30 } } }, departments: { finance: { look: { moderate: 'person' } } } },
        holds: [{ ...w('law', 'Law and tax', 'القانون والضرائب'), look: { routine: LEVELS.reviewer, moderate: LEVELS.person, sensitive: LEVELS.qualified }, sample }, { ...w('finance', 'Finance', 'المالية'), look, sample }, { ...w('research', 'Research outside', 'البحث الخارجي'), look, sample: { ...sample, moderate: 30 } }, { ...w('other', 'Other work', 'أعمال أخرى'), look, sample }],
        bounds: { least_sample: [10, 200], books_days: [1, 14], public_days: [7, 365] }, least_drawn: { routine: 2, moderate: 5, sensitive: 10 }, departments: [{ key: 'finance', name: 'Finance', name_ar: 'المالية' }],
        checks: checks().map((one) => ({ key: one.key, moment: 'after', severity: 'critical', may_be_set_aside: one.may_be_set_aside, name: one.name, name_ar: one.name_ar, how: one.how, how_ar: one.how_ar })),
        choices: { levels: list(LEVELS), issues: list(ISSUES), severities: list(SEVERITIES) }, versions: [{ number: 2, why: 'بحث السوق يحتاج إلى عينة أكبر.', by: RANA, at: AT }], may: ['change'], ...over,
    } };
};

const MEASURE_STATES = { verified: w('verified', 'Verified', 'مثبت'), sampled: w('sampled', 'From a sample', 'من عينة'), pending: w('pending', 'Not judged yet', 'لم يُحكم عليه بعد'), unavailable: w('unavailable', 'Not available', 'غير متاح') };
const NAMES = {
    accuracy: ['Right results', 'نتائج صحيحة', 'Figures that were the same when the books were asked again.', 'أرقام جاءت كما هي عند سؤال الدفاتر من جديد.'], accepted_first_time: ['Accepted the first time', 'مقبولة من المرة الأولى', 'Results accepted at the first review.', 'نتائج قُبلت في أول مراجعة.'],
    rework: ['Had to be done again', 'احتاجت إلى إعادة', 'Work of which a result was sent back.', 'أعمال أُعيدت إحدى نتائجها.'], on_time: ['Finished on time', 'أُنجزت في موعدها', 'Work finished by its day.', 'أعمال أُنجزت في يومها.'], forecast_error: ['Forecast against what came', 'التوقع مقابل ما حدث', 'Estimates within a tenth of what was measured.', 'تقديرات لم تبتعد أكثر من عُشر عما قيس.'],
};
export const measure = (key, share, numerator, denominator, { state = 'verified', why = null, target = null, reaches = null, extra = {}, of_all = denominator, more_is_better = key !== 'rework' } = {}) => ({
    key, name: NAMES[key][0], name_ar: NAMES[key][1], how: NAMES[key][2], how_ar: NAMES[key][3], state: MEASURE_STATES[state], why, share, numerator, denominator, sample: denominator ?? 0, of_all: of_all ?? 0, least_sample: 20, more_is_better, target, reaches, extra,
});
const FEW = w('too_few_to_say', 'Too few to give a share. The counts are shown.', 'أقل من أن تُعطى نسبة. وتُعرض الأعداد.');
export const measures = () => [
    measure('accuracy', '98.4', 246, 250, { target: '99.0', reaches: false }), measure('accepted_first_time', '90.0', 27, 30, { state: 'sampled', of_all: 84, target: '85.0', reaches: true, extra: { by_people: 18, by_ai: 12 } }),
    measure('rework', null, 2, 9, { state: 'pending', why: FEW }), measure('on_time', '92.5', 37, 40), measure('forecast_error', null, null, null, { state: 'unavailable', why: w('nothing_was_forecast', 'Nothing was forecast in these days.', 'لم يُتوقع شيء في هذه الأيام.') }),
];
const LOAD = { open: 4, late: 1, in_review: 2, stuck: 0 };

/** `GET performance` */
export const performance = (over = {}) => ({ data: { from: '2026-09-24', until: '2026-12-22', staff: [
    { who: { ...NOUR, department: 'Finance', department_ar: 'المالية' }, version: 3, measures: measures(), left_out: 2, load: LOAD, cost: null },
    { who: { ...SALEM, department: 'Finance', department_ar: 'المالية' }, version: 1, measures: [measure('accuracy', null, null, null, { state: 'unavailable', why: w('no_results_yet', 'No results in these days.', 'لا نتائج في هذه الأيام.') })], load: { open: 0, late: 0, in_review: 0, stuck: 0 }, cost: null },
    { who: { ...AUDITOR, department: 'Audit', department_ar: 'التدقيق' }, version: 1, measures: measures().slice(1, 4), load: { ...LOAD, late: 0 }, cost: null },
], may: [], ...over } });

const month = (from, until, version, share, numerator, method = 2) => ({ from, until, version, method_version: method, measures: [share === null ? measure('accuracy', null, numerator, null, { state: 'unavailable', why: w('no_results_yet', 'No results in these days.', 'لا نتائج في هذه الأيام.') }) : measure('accuracy', share, numerator, 80), measure('rework', null, 1, 6, { state: 'pending', why: FEW })] });
/** `GET performance/{deployment}` */
export const oneOf = (over = {}) => ({ data: {
    who: { ...NOUR, department: 'Finance', department_ar: 'المالية' }, from: '2026-09-24', until: '2026-12-22', version: null, measures: measures(), results: 84, left_out: 2, median_seconds: 95, load: LOAD,
    cost: { runs: 91, unknown: 2, results: 84, spent: [{ currency: 'USD', amount: '6.720000', per_result: null }, { currency: 'EUR', amount: '0.050000', per_result: null }] },
    versions: [{ id: 73, number: 3, state: 'approved', results: 52 }, { id: 72, number: 2, state: 'replaced', results: 32 }], models: [{ model: 'example-large', results: 60 }],
    months: [month('2026-07-01', '2026-07-31', 1, '91.2', 73, 1), month('2026-08-01', '2026-08-31', 2, '93.7', 75), month('2026-09-01', '2026-09-30', 2, null, null), month('2026-10-01', '2026-10-31', 3, '97.5', 78), month('2026-11-01', '2026-11-30', 3, '98.7', 79)],
    months_left_out: ['2026-06-01'], findings: [sentBack(39)], others: [SALEM], beside: null, may: ['view_costs'], ...over,
} });
export const beside = (comparable = true) => (comparable
    ? { who: SALEM, version_id: null, comparable, why: null, works: ['sales', 'stock'], this: measures(), other: [measure('accuracy', '99.2', 124, 125)] }
    : { who: SALEM, version_id: null, comparable, why: w('no_work_in_common', 'They did no work of the same kind in these days.', 'لم ينجزا عملاً من النوع نفسه في هذه الأيام.'), works: [], this: [], other: [] });

/** `GET quality/advice` and `GET center/advice/sharing` */
const KEY = { train: 'a1'.repeat(10), move_work: 'b2'.repeat(10), hold: 'c3'.repeat(10), share: 'd4'.repeat(10) };
const opened = (all, may) => all.map((one) => ({ ...one, key: KEY[one.kind.code], form: may.length === 0 ? null : { train: `/workforce/academy/employees/12?advice=${KEY.train}`, move_work: `/workforce/employees/12?act=hand_over&advice=${KEY.move_work}` }[one.kind.code] }));
/** `GET quality/advice/{key}`: one of them, with what its form has in it */
export const adviceForm = (code, filled, because) => ({ data: { key: KEY[code], kind: { code, en: code, ar: code }, who: NOUR, with: null, leads_to: 'suspend', form: null, because: because.map((en) => ({ key: 'critical_findings', en, ar: en })), filled, note: 'sealed-note' }, meta: { days: 90 } });
export const adviceKey = (code) => KEY[code];
/** `GET quality/advice/carried-out` */
export const carriedOut = () => ({ data: [{ id: 5, kind: w('hold', 'Pause until the reason is mended', 'إيقاف حتى معالجة السبب'), who: NOUR, with: null, because: [{ key: 'critical_findings', en: '3 pieces of work with a critical finding in 90 days', ar: '3 أعمال فيها ملاحظة حرجة خلال 90 يوماً' }], did: w('paused', 'Paused', 'أُوقف مؤقتاً'), done_to: NOUR, to: '/workforce/employees/12?part=history', by: SALEM, advised_at: '2026-12-20T08:00:00+00:00', at: '2026-12-20T08:10:00+00:00' }] });
export const advice = (may = ['change_staff']) => ({ data: opened([
    { kind: w('train', 'Train', 'تدريب'), who: NOUR, with: null, leads_to: 'academy', because: [{ key: 'same_finding', count: 4, of: 12, share: null, issue: 'wrong_figure', en: 'The same finding on 4 of 12 reviewed: Wrong figure', ar: 'الملاحظة نفسها في 4 من أصل 12 روجعت: رقم خاطئ' }] },
    { kind: w('move_work', 'Move work to another', 'نقل عمل إلى آخر'), who: NOUR, with: SALEM, leads_to: 'orders', because: [{ key: 'open_work', count: 14, of: null, share: null, en: '14 open pieces of work here', ar: '14 عملاً مفتوحاً هنا' }, { key: 'open_work_there', count: 1, of: null, share: null, en: '1 open there', ar: '1 مفتوح هناك' }] },
], may), meta: { days: 90, may } });
export const sharing = () => ({ data: [{ kind: w('share', 'Share between offices', 'مشاركة بين المكاتب'), role: 'legal_reader', orders: 3, key: KEY.share, form: `/workforce/studio/new?from=role:legal_reader&kind=shared&advice=${KEY.share}&office=21`, en: 'The same role in 2 offices, with 3 pieces of work together in 90 days', ar: 'الدور نفسه في 2 من المكاتب، مع 3 أعمال معاً خلال 90 يوماً', staff: [{ office_id: 21, who: SALEM }, { office_id: 22, who: AUDITOR }] }], meta: { days: 90 } });

const model = (id, name, state, over = {}) => ({
    id, name, name_ar: null, provider: 'Example Provider', is_local: false, state: { good_enough: w('good_enough', 'Good enough', 'يكفي'), not_good_enough: w('not_good_enough', 'Not good enough', 'لا يكفي'), cannot_say: w('cannot_say', 'Cannot be said', 'لا يمكن الحكم') }[state], why: null,
    cases: 60, right: 58, broke: 0, share: '96.6', margin: '4.5', milliseconds: 2300, cost_micros: 4200, evaluated_on: '2026-12-02', cases_version: 4, work: { looked_at: 25, accepted: 23 }, ...over,
});
/** `GET quality/models` */
export const models = ({ may = ['view_costs'], none = false } = {}) => {
    const all = [
        model(1, 'Example Large', 'good_enough'), model(2, 'Example Small', 'not_good_enough', { why: w('below_the_floor', 'It answered too few cases right for this kind of work.', 'أجاب عن عدد قليل من الحالات إجابة صحيحة لهذا النوع من العمل.'), right: 49, share: '81.6', milliseconds: 700, cost_micros: 300 }),
        model(3, 'House Model', 'cannot_say', { is_local: true, provider: 'Own Server', why: w('not_evaluated', 'It was never evaluated.', 'لم يُقيَّم قط.'), cases: 0, right: 0, share: null, milliseconds: null, cost_micros: null, evaluated_on: null, work: { looked_at: 0, accepted: 0 } }),
    ].map(({ cost_micros, ...one }) => (may.includes('view_costs') ? { ...one, cost_micros } : one));
    const kind = (code, en, ar, floor, of = all) => ({ kind: w(code, en, ar), floor, least_cases: 30, models: none ? [] : of });

    return { data: [kind('law', 'Law and tax', 'القانون والضرائب', 95, all.slice(1)), kind('finance', 'Finance', 'المالية', 95), kind('other', 'Other work', 'أعمال أخرى', 80)], meta: { most_days: 180, never_cheaper: ['law', 'finance'], may } };
};
