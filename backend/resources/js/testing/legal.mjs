/*
 * What a page of the Legal & Compliance Center needs before it can draw anything of its own.
 */

/** `GET /legal/entities`: the entities the reader may choose between. */
export function legalEntities(...entities) {
    const rows = (entities.length > 0 ? entities : [{}]).map((entity, index) => ({
        id: index + 1,
        kind: 'registered',
        status: 'active',
        name: 'First Trading Company W.L.L.',
        name_ar: 'شركة الأولى للتجارة ذ.م.م',
        short_name: null,
        display_name: entity.name ?? 'First Trading Company W.L.L.',
        country_code: 'KW',
        jurisdiction: null,
        functional_currency: 'KWD',
        company_links: [{ id: 1, company_id: 1, company_name: 'First Trading', link_state: 'verified' }],
        source: 'odoo_linked',
        ...entity,
    }));

    return { data: rows, meta: { registered: rows.length, planned: 0, scope: { entity_ids: rows.map((row) => row.id), is_combined: false, connection_ids: [1] } } };
}

/**
 * `GET /auth/me` for somebody from outside the business, engaged by the first entity: which parts it
 * opens to them, and what they may do there beside reading.
 */
export const fromOutside = (areas, ...may) => ({
    user: {
        id: 41, name: 'Salem Example', from_outside: true, is_owner: false, permissions: [], companies: [], selected_company_ids: [],
        security: { must_change_password: false, two_factor_enabled: true }, preferences: { locale: 'en', reporting_currency: 'KWD' },
        engagements: [{
            id: 4, state: 'standing', areas, permissions: ['legal.view', ...may.filter((one) => !one.startsWith('page:'))],
            // Pages about the whole entity that were given by name, said here as `page:tax_position`.
            pages: may.filter((one) => one.startsWith('page:')).map((one) => one.slice(5)), pages_to_take: [],
            entity: { id: 1, name: 'First Trading Company W.L.L.', name_ar: 'شركة الأولى للتجارة ذ.م.م' },
        }],
    },
    demo_mode: false, server_time: '2026-12-22T09:00:00Z',
});

/** The same, told which single records that engagement opens: `{ obligation: [16] }`. */
export const givenRecords = (records, areas, ...may) => {
    const me = fromOutside(areas, ...may);

    return { ...me, user: { ...me.user, engagements: me.user.engagements.map((one) => ({ ...one, open_records: records })) } };
};

/** What a record the legal officer made says of that, as every kind of record carries it. */
export const fromTheOfficer = (over = {}) => ({
    part: { code: 'made', en: 'Made', ar: 'أنشأه' }, stands_as: { code: 'draft', en: 'Draft', ar: 'مسودة' },
    operation: { code: 'draft_texts', en: 'Draft contracts, letters and replies', ar: 'صياغة مسودات العقود والخطابات والردود' },
    class: { code: 'autonomous', en: 'By itself', ar: 'يفعله وحده' }, because: { code: 'letters', en: 'Letters to answer', ar: 'خطابات تنتظر الرد' },
    rests_on: null, at: '2026-12-20T08:00:00+00:00', run: { id: 5, to: '/legal/officer/runs/5?entity=1' }, ...over,
});

/** `GET /legal/choices/view`: the places and the activities a register can be narrowed to. */
export const legalChoices = () => ({
    data: {
        places: [
            { id: 1, parent_id: null, level: 'country', name: 'Kuwait', name_ar: 'الكويت', is_yours: true },
            { id: 2, parent_id: null, level: 'country', name: 'Oman', name_ar: 'عُمان', is_yours: false },
            { id: 3, parent_id: null, level: 'country', name: 'United Arab Emirates', name_ar: 'الإمارات العربية المتحدة', is_yours: true },
            { id: 4, parent_id: 3, level: 'emirate', name: 'Dubai', name_ar: 'دبي', is_yours: true },
            { id: 5, parent_id: 4, level: 'free_zone', name: 'Example Free Zone', name_ar: 'المنطقة الحرة المثال', is_yours: false },
        ],
        activities: [
            { code: 'cosmetics', label: 'Cosmetics', label_ar: 'مستحضرات التجميل' },
            { code: 'import_export', label: 'Import and export', label_ar: 'الاستيراد والتصدير' },
        ],
    },
});

/** `GET /legal/product-priorities` of one Odoo account: nothing lacking and nothing without a file, unless told. */
export const productPriorities = (...accounts) => ({
    data: (accounts.length > 0 ? accounts : [{}]).map((over, place) => ({
        id: place + 1, name: `Account ${place + 1}`, companies: ['First Trading Company'],
        sales: { from: '2025-12-23', to: '2026-12-22', ranked: 5, read_from: null, withheld: null }, purchases: { withheld: null },
        on_file: { total: 0, rows: [] }, without_a_file: { total: 0, rows: [] }, ...over,
    })),
    meta: { as_of: '2026-12-22', most: 50 },
});

/** A figure as the server sends one. */
export const money = (value, over = {}) => ({ state: 'ok', value, currency: 'KWD', decimals: 3, ...over });

export const estimate = (value, basis = 'Approved rates applied to recorded sales.', basisAr = 'نِسب معتمدة على مبيعات مسجَّلة.') => (
    { ...money(value), state: 'estimated', basis, basis_ar: basisAr }
);

export const unavailable = (reason, detail = null, detailAr = null) => (
    { state: 'unavailable', value: null, reason, detail, detail_ar: detailAr }
);
