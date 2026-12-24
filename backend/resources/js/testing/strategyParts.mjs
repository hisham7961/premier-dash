/*
 * Invented records as the server sends them for the shared parts of the strategic center: sentences,
 * figures, evidence, scores. The tests of a page take them for its answers. Nothing in them is real.
 */
export const said = (text, textAr, key = 'strategy_parts.invented') => ({ key, text, text_ar: textAr });

const money = (value, state = 'ok') => ({ state, value, currency: 'KWD', decimals: 3 });
const days = { preset: 'custom', start: '2026-10-01', end: '2026-12-22', days: 83, granularity: 'week' };

export const figures = {
    sales: { id: 'revenue', kind: 'money', metric: money('184250.500'), days, parts: [] },
    estimated: { id: 'revenue', kind: 'money', metric: { ...money('92000.000', 'estimated'), basis: 'Two of the three months are known.', basis_ar: 'شهران من ثلاثة معروفان.' }, days, parts: [] },
    twoBooks: {
        id: 'revenue',
        kind: 'money',
        metric: { state: 'unavailable', value: null, reason: 'strategy_core.books.not_added', detail: 'Its books stand in more than one Odoo account, so there is one figure for each and none for all of them.', detail_ar: 'دفاترها في أكثر من حساب أودو، ولذلك يوجد رقم لكل منها ولا يوجد رقم يجمعها.' },
        days,
        parts: [{ company_id: 1, name: 'Rosalie Kuwait', metric: money('120400.250') }, { company_id: 2, name: 'روزالي عُمان', metric: { ...money('63850.250'), currency: 'OMR' } }],
    },
    margin: { id: 'margin_percent', kind: 'percent', metric: { state: 'ok', value: '31.40' }, days, parts: [] },
};

export const confidence = { level: 'medium', because: [said('Only one source says it.', 'يقوله مصدر واحد فقط.'), said('What it rests on is old.', 'ما يستند إليه قديم.')] };

export const evidence = {
    withheld: true,
    rows: [
        { id: 1, kind: 'public_observation', role: 'supports', said: said('A jar is offered at 12.500 OMR.', 'تُعرض العبوة بسعر 12.500 OMR.'), source: null, quote: 'Rose cream 50 ml, now 12.500 OMR', page: null, address: 'https://shop.example/rose-cream', standing: 'observed_public', confidence, value: '12.500', unit: 'piece', currency: 'OMR', place: 'OM', happened_from: null, happened_to: null, published_on: '2026-11-30', observed_at: '2026-12-02T08:00:00+00:00', fresh_until: '2026-12-09', limitations: [said('The price is shown without tax.', 'السعر معروض دون الضريبة.')], stale: 'out_of_date' },
        { id: 2, kind: 'internal_figure', role: 'supports', said: null, source: { text: 'Net sales', text_ar: 'صافي المبيعات' }, quote: null, page: null, address: null, standing: 'verified_internal', confidence: null, value: '184250.500', unit: 'money', currency: 'KWD', place: null, happened_from: '2026-10-01', happened_to: '2026-12-22', published_on: null, observed_at: '2026-12-22T06:00:00+00:00', fresh_until: null, limitations: [], stale: null },
        { id: 3, kind: 'statement', role: 'contradicts', said: null, source: { text: 'Sara Example', text_ar: 'Sara Example' }, quote: 'لا نبيع هذا المنتج في عُمان حالياً.', page: null, address: 'javascript:alert(1)', standing: 'owner_stated', confidence: null, value: null, unit: null, currency: null, place: null, happened_from: null, happened_to: null, published_on: null, observed_at: '2026-11-04T06:00:00+00:00', fresh_until: null, limitations: [], stale: 'corrected' },
    ],
};

export const score = {
    model: 'party.fit',
    model_version: 2,
    value: '72.4000',
    coverage: '80.6000',
    why_none: null,
    blockers: [said('It sells only against payment in advance.', 'لا يبيع إلا بالدفع المسبق.')],
    parts: [
        { key: 'activity', weight: '40.0000', value: '90.0000', contribution: '44.6000', missing: null },
        { key: 'price', weight: '40.0000', value: '55.5000', contribution: '27.8000', missing: null },
        { key: 'reach', weight: '20.0000', value: null, contribution: null, missing: said('Nothing is known about this part.', 'لا يُعرف شيء عن هذا الجزء.') },
    ],
};
export const noScore = { ...score, value: null, coverage: '20.0000', blockers: [], parts: [], why_none: said('Only 20% of what counts is known, and at least 50% is needed for a score.', 'المعروف مما يُحتسب 20% فقط، والنتيجة تحتاج إلى 50% على الأقل.') };

export const law = {
    state: 'partly_known',
    said: said('Part of it is on record, and part is still open.', 'بعضه مسجل وبعضه ما زال مفتوحاً.'),
    blockers: [said('A registration is needed before the first sale.', 'يلزم التسجيل قبل أول عملية بيع.')],
    conditions: [said('A label in Arabic', 'ملصق باللغة العربية'), said('An agent in the country', 'وكيل في الدولة')],
    costs: [{ what: said('Registration', 'التسجيل'), metric: { state: 'ok', value: '250.000', currency: 'OMR', decimals: 3 } }],
    references: [{ type: 'study', id: 4, version: 1, title: 'Selling cosmetics in Oman', title_ar: 'بيع مستحضرات التجميل في عُمان', link: '/legal/expansion' }],
    as_of: '2026-12-01',
};

const card = (key, title, state, sentence, more = {}) => ({ key, title, state, said: sentence, figure: null, count: null, as_of: '2026-12-22', coverage: null, link: null, ...more });
export const cards = [
    card('office.waiting', said('Waiting for a decision', 'بانتظار قرار'), 'act', said('The oldest has waited for 6 days.', 'أقدمها ينتظر منذ 6 أيام.'), { count: 3, link: '/strategy/settings' }),
    card('group.sales', said('Net sales', 'صافي المبيعات'), 'good', said('Up on the quarter before.', 'أعلى من الربع السابق.'), { figure: figures.sales }),
    card('rivals.changes', said('Changes at competitors', 'تغييرات لدى المنافسين'), 'watch', said('Two prices fell this week.', 'انخفض سعران هذا الأسبوع.'), { count: 2, coverage: '64.0000' }),
    card('presence.health', said('Brand score', 'تقييم العلامة'), 'unknown', said('Nobody has looked at the site yet.', 'لم يُنظر إلى الموقع بعد.'), { as_of: null }),
];

/** Three companies on five lines, with what is not known in some of them. */
export const compared = {
    things: [
        { key: 'a', name: 'Rosalie Trading', note: 'Ours' },
        { key: 'b', name: 'Gulf Harbour Cosmetics and Perfumes Company' },
        { key: 'c', name: 'شركة الواحة' },
    ],
    lines: [
        { key: 'sales', label: 'Sales', facts: { a: { figure: figures.sales }, b: { why_none: said('It publishes no figures.', 'لا تنشر أرقامها.') } } },
        { key: 'fit', label: 'Fit', note: 'Out of 100', facts: { a: { value: '88.0000' }, b: { value: '72.4000', coverage: '80.6000' }, c: { value: null, why_none: said('Too little is known.', 'المعروف قليل جداً.') } } },
        { key: 'price', label: 'Price of the same cream', facts: { a: { text: '11.900 KWD', standing: 'verified_internal' }, b: { text: '12.500 OMR', standing: 'observed_public', as_of: '2026-12-02', stale: true }, c: null } },
        { key: 'shops', label: 'Shops', facts: { a: { count: 4 }, b: { count: 0 }, c: { count: 12 } } },
    ],
};

export const statements = [
    { key: 'name', title: 'Trade name', says: { text: 'Rosalie Trading', standing: 'verified_internal', as_of: '2026-12-01', evidence: true } },
    { key: 'markets', title: 'Sells in', says: [{ text: 'Kuwait and Oman', standing: 'owner_stated', evidence: true }, { text: 'Kuwait only', standing: 'observed_public', place: 'KW', as_of: '2026-11-02', confidence }] },
    { key: 'goal', title: 'Goal for next year', says: null },
];

export const points = [
    { key: 'a', name: 'Rosalie Trading', across: '62.0', up: '88.0', group: 'ours', to: '/strategy/settings' },
    { key: 'b', name: 'Gulf Harbour', across: '78.5', up: '72.4', group: 'theirs' },
    { key: 'c', name: 'شركة الواحة', across: '35.0', up: '54.0', group: 'theirs' },
    { key: 'd', name: 'Northern Wholesale', across: '100', up: '0', group: 'partner' },
    { key: 'e', name: 'Desert Rose', across: null, up: '61.0', group: 'theirs' },
];

export const entries = [
    { key: 'r1', name: 'One supplier for the best seller', across: 3, up: 4 },
    { key: 'r2', name: 'The licence of the shop runs out', across: 1, up: 3, to: '/strategy/settings' },
    { key: 'r3', name: 'A price war in Oman', across: 3, up: 4 },
    { key: 'r4', name: 'Late deliveries', across: 4, up: 0 },
];
