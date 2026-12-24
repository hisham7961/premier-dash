/*
 * The companies of an invented reader in the strategic center, as `/strategy/center/companies` answers.
 *
 * Two of them, each with one company of Odoo behind it. `off` and `part` name those the center is off
 * for and those the reader holds in part.
 */
export const strategyCompanies = ({ isOn = true, off = [], part = [], none = false } = {}) => ({
    data: {
        is_on: isOn,
        companies: none ? [] : [
            { id: 7, name: 'Rosalie Trading', name_ar: 'روزالي للتجارة', kind: 'operating', books: [1] },
            { id: 8, name: 'Gulf Harbour', name_ar: 'ميناء الخليج', kind: 'operating', books: [2] },
        ].map((one) => ({ ...one, is_on: !off.includes(one.id), closed: part.includes(one.id) ? 'part_of_the_books' : null })),
    },
});
