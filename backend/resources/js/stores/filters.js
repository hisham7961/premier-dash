/*
 * The global analytics filter: period, companies, currency, tax basis.
 *
 * Shared by every analytics page so moving the date range on the dashboard and then opening
 * Sales does not silently change the question being asked. Persisted per browser session,
 * not per account — it is a view preference, not data.
 */

import { defineStore } from 'pinia';

const STORAGE_KEY = 'premier.filters';

export const RANGE_PRESETS = [
    'today',
    'yesterday',
    'last_7_days',
    'last_30_days',
    'last_90_days',
    'this_month',
    'last_month',
    'this_quarter',
    'this_year',
    'last_year',
];

function restore() {
    try {
        const saved = JSON.parse(sessionStorage.getItem(STORAGE_KEY) ?? 'null');
        if (saved && typeof saved === 'object') return saved;
    } catch {
        // A corrupt preference is not worth an error message; fall back to the defaults.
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
        ...(restore() ?? {}),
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
                }),
            );
        },
    },
});
