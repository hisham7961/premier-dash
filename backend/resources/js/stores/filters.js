/*
 * The global analytics filter: period, companies, currency, tax basis.
 *
 * Shared by every analytics page so moving the date range on the dashboard and then opening
 * Sales does not silently change the question being asked. Persisted per browser session,
 * not per account — it is a view preference, not data.
 */

import { defineStore } from 'pinia';

const STORAGE_KEY = 'premier.filters';
const ISO_DATE = /^\d{4}-\d{2}-\d{2}$/;

/*
 * Every period the server can answer, in the order a person reads them: the recent past
 * first, then the named calendar windows. "All available history" is not in this list
 * because it has no fixed dates — the Statistics Centre asks the server how far the data
 * actually reaches and sets a custom range from the answer.
 */
export const RANGE_PRESETS = [
    'today',
    'yesterday',
    'last_7_days',
    'last_14_days',
    'last_30_days',
    'last_60_days',
    'last_90_days',
    'last_180_days',
    'last_365_days',
    'this_week',
    'last_week',
    'month_to_date',
    'this_month',
    'last_month',
    'this_quarter',
    'last_quarter',
    'year_to_date',
    'this_year',
    'last_year',
];

/** The four ways tax can be presented. The server resolves each to a different real figure. */
export const TAX_PRESENTATIONS = ['excluding', 'including', 'tax_only', 'breakdown'];

function restore() {
    try {
        const saved = JSON.parse(sessionStorage.getItem(STORAGE_KEY) ?? 'null');
        if (!saved || typeof saved !== 'object') return null;

        /*
         * A preference saved by an older build can name a period or a tax presentation this
         * one no longer has. Sending it would make every request fail validation, so an
         * unrecognised value falls back to the default rather than being restored.
         */
        if (saved.range && saved.range !== 'custom' && !RANGE_PRESETS.includes(saved.range)) delete saved.range;
        if (saved.tax && !TAX_PRESENTATIONS.includes(saved.tax)) delete saved.tax;

        return saved;
    } catch {
        // A corrupt preference is not worth an error message; fall back to the defaults.
    }
    return null;
}

/*
 * A link can name the period it was taken at: /products/5964?range=last_365_days, or
 * ?range=custom&start=2026-01-01&end=2026-03-31. Whoever opens it sees the same question,
 * and the server still re-resolves their own companies and permissions on every request —
 * the link carries a view, never a grant.
 *
 * The address bar is read when the page loads, not rewritten as the range changes; moving
 * the period updates the figures and the stored preference, and the link stays as it was
 * pasted. Reading beats the saved preference, because a link was chosen deliberately.
 */
function fromUrl() {
    try {
        const params = new URLSearchParams(window.location.search);
        const range = params.get('range');
        if (!range) return null;

        if (range === 'custom') {
            const start = params.get('start');
            const end = params.get('end');
            return ISO_DATE.test(start ?? '') && ISO_DATE.test(end ?? '') ? { range, start, end } : null;
        }

        return RANGE_PRESETS.includes(range) ? { range, start: null, end: null } : null;
    } catch {
        // No address to read — a test runner, or a document with no location.
    }
    return null;
}

export const useFilterStore = defineStore('filters', {
    state: () => ({
        range: 'last_30_days',
        start: null,
        end: null,
        companies: [], // empty = every company the user may see
        currency: null, // null = the user's own reporting currency
        taxBasis: 'excluding_tax',
        /*
         * How tax is presented in the Business Intelligence engine. Unlike taxBasis, which is
         * a true/false switch the older endpoints take, this resolves a metric to a different
         * recorded figure — net, gross, the tax itself, or all three side by side.
         */
        tax: 'excluding',
        ...(restore() ?? {}),
        // A period named in the link wins over the one saved from an earlier page.
        ...(fromUrl() ?? {}),
    }),

    getters: {
        /** Exactly the query the analytics endpoints accept. */
        query: (state) => {
            const params = { range: state.range, tax_basis: state.taxBasis };
            if (state.range === 'custom') {
                params.start = state.start;
                params.end = state.end;
            }
            if (state.companies.length > 0) params.companies = state.companies;
            if (state.currency) params.currency = state.currency;
            return params;
        },

        /** The same question, plus the tax presentation the intelligence engine takes. */
        analyticsQuery() {
            return { ...this.query, tax: this.tax };
        },

        isCustom: (state) => state.range === 'custom',
    },

    actions: {
        setRange(range) {
            this.range = range;
            if (range !== 'custom') {
                this.start = null;
                this.end = null;
            }
            this.persist();
        },

        setCustomRange(start, end) {
            this.range = 'custom';
            this.start = start;
            this.end = end;
            this.persist();
        },

        setCompanies(ids) {
            this.companies = [...ids];
            this.persist();
        },

        toggleCompany(id) {
            this.companies = this.companies.includes(id)
                ? this.companies.filter((c) => c !== id)
                : [...this.companies, id];
            this.persist();
        },

        setCurrency(code) {
            this.currency = code || null;
            this.persist();
        },

        setTaxBasis(basis) {
            this.taxBasis = basis === 'including_tax' ? 'including_tax' : 'excluding_tax';
            // And the engine's own switch with it. These two say the same thing to two
            // generations of endpoint — `tax_basis` to the dashboard and the customer list,
            // `tax` to the BI engine — and `setTax` below has always kept them in step in one
            // direction. This direction was missed, so a reader who moved the basis in the
            // filter sheet left the engine on the old one, and the Customers list printed
            // revenue including VAT beside a Statistics ranking that excluded it, both under a
            // column headed Revenue. Flutter's `setTaxBasis` has always set both.
            this.tax = this.taxBasis === 'including_tax' ? 'including' : 'excluding';
            this.persist();
        },

        setTax(presentation) {
            if (!TAX_PRESENTATIONS.includes(presentation)) return;
            this.tax = presentation;
            // Keep the older endpoints in step: they only know gross or net.
            this.taxBasis = presentation === 'including' ? 'including_tax' : 'excluding_tax';
            this.persist();
        },

        persist() {
            sessionStorage.setItem(
                STORAGE_KEY,
                JSON.stringify({
                    range: this.range,
                    start: this.start,
                    end: this.end,
                    companies: this.companies,
                    currency: this.currency,
                    taxBasis: this.taxBasis,
                    tax: this.tax,
                }),
            );
        },
    },
});
