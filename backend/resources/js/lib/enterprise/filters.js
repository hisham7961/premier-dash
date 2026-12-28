/* What a view can be narrowed by, one word for one thing on every page (`Enterprise\Views\Filter` on the server). */

/** Those a view names for itself, in the order they stand on a page. */
export const FILTERS = [
    'search', 'source', 'provider', 'brand', 'project', 'channel', 'country', 'product', 'campaign', 'carrier', 'place', 'supplier', 'process', 'customer', 'order', 'payment', 'state',
];

/** Those that belong to every view. */
export const OF_EVERY_VIEW = ['range', 'start', 'end', 'against', 'currency', 'tax_basis', 'page', 'size', 'sort'];

/** What makes an empty page a page with nothing that fits. */
export const NARROWING = FILTERS;

/** What goes along from one view to the next: the days and the currency. The rest belongs to the view it was chosen on. */
export const TAKEN_ALONG = ['companies', 'range', 'start', 'end', 'against', 'currency', 'tax_basis'];

export const COMPARISONS = ['none', 'previous', 'last_year'];
/** In an address, that every amount is in its own currency: an address that says nothing of it leaves it to its reader. */
export const OWN_CURRENCY = 'own';
export const TAX = ['excluding_tax', 'including_tax'];

/** Where a page of the center stands for these companies: behind its area, of which the tower is the center itself. */
export const addressOfView = ({ key, area }, companies) => `/enterprise${area === 'tower' ? '' : `/${area}`}?${companies.length > 1 ? 'entities' : 'entity'}=${companies.join(',')}&view=${key}`;
