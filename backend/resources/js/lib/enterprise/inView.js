/*
 * What the pages of the center can be narrowed to beside companies. Days, the tax basis and the currency are those of
 * the whole application; how each stands in an address is said once, for every center. What only one table of a page can
 * be narrowed to, such as a source or a campaign, belongs to that table and stands in its definition (`filters.js`).
 */
export { companiesIn, daysIn, inAddress, readable } from '../strategy/filters.js';

/** In the order they are offered in. */
export const FILTERS = ['days', 'country', 'basis', 'currency'];

/** None of them belongs to one company alone. */
export const OF_A_COMPANY = [];

/** What the center keeps itself. */
export const KEPT_HERE = ['country'];
