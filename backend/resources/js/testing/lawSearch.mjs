/* What the server answers about the law as it is looked for by itself. Every place, site and text is invented. */
import { worded } from './legalDuty.mjs';

const place = { id: 1, name: 'Example Land', name_ar: 'بلد المثال' };
const VAT = { en: 'Tax on sales', ar: 'ضريبة المبيعات' };
const SUBJECTS = [{ code: 'value_added_tax', ...VAT }, { code: 'employment', en: 'Employment', ar: 'العمل' }];
const paged = (rows, over = {}) => ({ total: rows.length, current_page: 1, per_page: 25, last_page: 1, ...over });

export const STATES = {
    observed: worded('observed', 'Found by itself, and nobody has said yet what it is', 'وُجد تلقائيًا، ولم يقل أحد بعد ما هو'),
    proposed: worded('proposed', 'Nobody has accepted it yet', 'لم يقبله أحد بعد'),
    rejected: worded('rejected', 'Refused as a source', 'رُفض مصدرًا'),
};
const LIST = worded('site_map', 'In the list of pages the site gives itself', 'في قائمة الصفحات التي يعطيها الموقع');
const LISTED = worded('listed_site', 'A person listed it as a public body’s site', 'سمّاه شخص موقعًا لجهة عامة');

export const seen = (over = {}) => ({
    id: 41, name: 'Act on value added tax', name_ar: null, title: 'Act on value added tax', url: 'https://law.example.test/acts/value-added-tax', original_language: 'en', language_was_said: true,
    review_state: STATES.observed, standing: worded('observed', 'Found by itself. Nobody has said yet what it is, and nothing is cited from it.', 'وُجد تلقائيًا. لم يقل أحد بعد ما هو، ولا يُستشهد بشيء منه.'),
    kind: worded('other_official', 'Another official publication', 'منشور رسمي آخر'), jurisdiction: place, authority: null,
    publisher_known_by: LISTED, topic: 'value_added_tax', topic_name: VAT, how: LIST,
    published_on: '2026-02-03', modified_on: null, effective_on: '2026-03-01', effective_quote: 'This Act takes effect on 1 March 2026.', effective_doubt: null,
    found_at: '2026-12-20T08:00:00+00:00', read_at: '2026-12-20T08:01:00+00:00', next_look_at: '2027-01-19T08:00:00+00:00', not_read: null, open_changes: 0,
    taken_up_by: null, taken_up_at: null, set_aside: null, ...over,
});
export const foundList = (rows, over = {}) => ({ data: rows, meta: { ...paged(rows), may_decide: true, subjects: SUBJECTS, ...over } });
export const wholeSeen = (over = {}, meta = {}) => ({
    data: {
        ...seen(), words: 'Article 1. The rate is five percent.', words_are_cut: false, versions: [{ id: 9, read_at: '2026-12-20T08:01:00+00:00', has_words: true, published_on: '2026-02-03' }],
        changes: [], reading: { why_not: null, is_under_way: false, asked: null }, page_id: 77,
        walks: [{ id: 7, jurisdiction_id: 1, topic: 'value_added_tax', topic_name: VAT, asked_at: '2026-12-20T07:59:00+00:00' }], ...over,
    },
    meta: { may_decide: true, kinds: [worded('ministry', 'Ministry', 'وزارة'), worded('other_official', 'Another official publication', 'منشور رسمي آخر')], trust_tiers: [worded('official', 'Official', 'رسمي')], ...meta },
});

export const walk = (over = {}) => ({
    id: 7, jurisdiction: place, topic: 'value_added_tax', topic_name: VAT, state: worded('done', 'Finished', 'انتهى'), why: null, is_under_way: false,
    cause: worded('person', 'Somebody asked', 'طلبه شخص'), asked_by: 'Example officer', asked_at: '2026-12-20T07:59:00+00:00', ended_at: '2026-12-20T08:02:00+00:00',
    pages: 12, searches: 1, observed: 1, known: 1, refused: 1, sites_known: 1, sites_not_read: 0, left_over: 0, ...over,
});
export const site = (over = {}) => ({ host: 'law.example.test', known_by: LISTED, start_address: null, ...over });
export const walkList = (rows, meta = {}) => ({ data: rows, meta: { ...paged(rows, { per_page: 10 }), may_ask: true, subjects: SUBJECTS, sites: [site()], ...meta } });
export const wholeWalk = (over = {}) => ({
    data: {
        ...walk(over), sites: [{ host: 'law.example.test', known_by: LISTED, pages: 12, not_read: null }],
        finds: [
            { id: 1, address: seen().url, host: 'law.example.test', title: null, how: LIST, state: worded('observed', 'New, and only observed', 'جديد'), why: null, source: { id: 41, name: 'Act on value added tax', name_ar: null, review_state: STATES.observed } },
            { id: 2, address: 'https://law.example.test/acts/old', host: 'law.example.test', title: null, how: LIST, state: worded('known', 'Known already', 'معروف'), why: null, source: { id: 21, name: 'Older act', name_ar: null, review_state: worded('accepted', 'Accepted as a source', 'مقبول') } },
            { id: 3, address: 'https://shop.example.test/law', host: 'shop.example.test', title: 'A law blog', how: worded('search', 'A search', 'بحث'), state: worded('refused', 'Not kept', 'لم يُحفظ'), why: worded('not_a_public_body', 'Nobody has said that a public body publishes on this site.', 'لم يقل أحد إن جهة عامة تنشر في هذا الموقع.'), source: null },
        ], ...over,
    },
});

const LIMITS = [
    ['pages_a_day', 'Pages read in a day', 'الصفحات المقروءة في اليوم', 200, 2000], ['megabytes_a_day', 'Megabytes taken in in a day', 'الميغابايت المستلمة في اليوم', 100, 1000],
    ['days_between_walks', 'Days between two walks of one place', 'الأيام بين جولتين في مكان واحد', 7, 90],
];
export const searchRules = (over = {}, mayChange = true) => ({
    data: {
        is_unattended: true, limits: LIMITS.map(([code, en, ar, is, most]) => ({ code, en, ar, is, usual: is, most })), used_today: { pages: 12, megabytes: 3.5, renders: 0, searches: 1 },
        only_these_hosts: [], paid_research_is_on: false, observed: 1,
        sites: [{ id: 5, host: 'law.example.test', with_subdomains: false, start_address: 'https://law.example.test/acts', note: null, standing: worded('official', 'A public body publishes there', 'تنشر فيه جهة عامة'), jurisdiction: place, set_by: 'Example officer', set_at: '2026-12-01T08:00:00+00:00' }],
        ...over,
    },
    meta: { may_change: mayChange },
});
export const companySearch = (preferences = {}, asked = [], meta = {}) => ({
    data: { preferences: { is_on: true, may_pay: false, topics: null, languages: null, left_out_places: [], updated_by: null, updated_at: null, ...preferences }, asked_for: asked },
    meta: { ...paged(asked, { per_page: 10 }), may_change: true, may_ask: true, subjects: SUBJECTS, ...meta },
});
export const errand = (over = {}) => ({
    id: 3, kind: 'walk', work_id: 7, jurisdiction: place, topic: 'value_added_tax', topic_name: VAT, state: worded('done', 'Finished', 'انتهى'),
    asked_by: 'Example owner', by_officer: false, asked_at: '2026-12-20T07:59:00+00:00', ended_at: null, ...over,
});

/** The parts of a page of a place that these are not about, with nothing in them. */
export const placeAnswers = () => ({
    '/legal/jurisdictions/1': {
        data: {
            id: 1, code: 'ZZ', name: place.name, name_ar: place.name_ar, level_name: worded('country', 'Country', 'دولة'), parent_id: null, currency_code: 'KWD', timezone: 'Asia/Kuwait',
            fiscal_year_start_month: null, fiscal_year_start_day: null, notes: null, is_active: true, switched_off: null, children: [], lineage: [place], authorities: [],
        },
        meta: { dependents: { records_total: 1, knowledge_total: 0 }, authority_kinds: [] },
    },
    '/legal/jurisdictions/1/coverage': {
        data: {
            topics: [], summary: { in_force: 0, of: 14, in_preparation: 0, invented: 0 }, published: null,
            support: { ...worded('none', 'Nothing on record', 'لا شيء مسجَّل'), means: worded('none', 'Nobody has written its law down.', 'لم يكتب أحد قانونه.') },
        },
    },
    '/legal/rules/in-force': { data: { governing: [], ambiguous: [] } }, '/legal/jurisdictions/1/forms-of-company': { data: { forms: [], unsettled: [] } },
    '/legal/jurisdictions/1/rule-research': { data: [], meta: { may_ask: false, no_model: null, texts: [], subjects: [] } },
    '/legal/jurisdictions/1/source-searches': { data: [], meta: { may_ask: false, missing: [], needs: null, total: 0, page: 1, per_page: 10, pages: 1 } },
    '/legal/jurisdictions/1/exchange-rates': { data: [], meta: { jurisdiction: { id: 1 }, total: 0, page: 1, per_page: 20, pages: 1 } },
});
