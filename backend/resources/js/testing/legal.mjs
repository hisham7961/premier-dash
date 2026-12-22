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
        source: 'recorded',
        ...entity,
    }));

    return { data: rows, meta: { registered: rows.length, planned: 0, scope: { entity_ids: rows.map((row) => row.id), is_combined: false, connection_ids: [1] } } };
}

/** A figure as the server sends one. */
export const money = (value, over = {}) => ({ state: 'ok', value, currency: 'KWD', decimals: 3, ...over });

export const estimate = (value, basis = 'Approved rates applied to recorded sales.', basisAr = 'نِسب معتمدة على مبيعات مسجَّلة.') => (
    { ...money(value), state: 'estimated', basis, basis_ar: basisAr }
);

export const unavailable = (reason, detail = null, detailAr = null) => (
    { state: 'unavailable', value: null, reason, detail, detail_ar: detailAr }
);
