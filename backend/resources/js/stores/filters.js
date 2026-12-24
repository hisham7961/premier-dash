/*
 * The global analytics filter: period, companies, currency, tax basis.
 *
 * Shared by every analytics page so moving the date range on the dashboard and then opening
 * Sales does not silently change the question being asked. Persisted per browser session,
 * not per account — it is a view preference, not data.
 */

import { defineStore } from 'pinia';
import { setRequestScope } from '../api/client.js';
import { analytics as analyticsApi } from '../api/endpoints.js';
import { OWN_BOOKS } from '../lib/legalEntities.js';

const STORAGE_KEY = 'premier.filters';
const ISO_DATE = /^\d{4}-\d{2}-\d{2}$/;
const ACTIVITY_CODE = /^[a-z0-9][a-z0-9_.-]{0,63}$/i;

/** A day there is: the thirty-first of February is no day to read a register on. */
const isDay = (value) => {
    const day = ISO_DATE.test(value ?? '') ? new Date(`${value}T00:00:00Z`) : null;

    return day !== null && !Number.isNaN(day.getTime()) && day.toISOString().startsWith(value);
};

/** A legal form is written down in words, as somebody recorded it. */
const isForm = (value) => typeof value === 'string' && value.trim() !== '' && value.length <= 120;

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

/*
 * V3 §7 describes the active scope as naming "one Odoo connection", then a company or a
 * combined set. The switcher stores companies and only companies, and that is deliberate: a
 * company determines its connection, so a stored connection would be a second scope dimension
 * that every cache key, export row and AI tool would have to be kept in step with. What was
 * actually missing is smaller and is presentation: a reader with companies in two connected
 * Odoo accounts had nothing on the screen telling them which account a company belongs to, or
 * which account the figures in front of them come out of.
 *
 * So a connection is a *grouping* of the companies already in the switcher. These two
 * functions are that grouping, and they are pure and exported because the only JavaScript
 * test runner here is `node --test`, with no DOM: the component calls them, and they are what
 * the test can hold.
 */

/**
 * The switcher's companies, gathered under the Odoo account each belongs to.
 *
 * Order is the server's — `sequence`, the owner's own ordering — both inside a group and
 * between groups, which are returned in the order their first company appears. Nothing is
 * sorted by name, because the owner's order is the order they think in.
 *
 * A company whose account the server did not name goes into a single unnamed group rather
 * than being given a heading this code invented. That is the whole behaviour against a server
 * too old to send `odoo_connection`: one unnamed group, which draws exactly the flat list the
 * switcher drew before.
 *
 * @param {Array<{id: number, odoo_connection?: {id: ?number, name: ?string}}>} companies
 * @returns {Array<{id: ?number, name: ?string, companies: Array<object>}>}
 */
export function companyGroups(companies) {
    const groups = [];
    const byKey = new Map();

    for (const company of companies ?? []) {
        const connection = company?.odoo_connection ?? null;
        const id = typeof connection?.id === 'number' ? connection.id : null;
        const name = typeof connection?.name === 'string' && connection.name !== '' ? connection.name : null;
        // Keyed on the id, not the name: two accounts may be called the same thing, and an
        // account with no id is not evidence that two such companies share one.
        const key = id === null ? 'unnamed' : `connection:${id}`;

        let group = byKey.get(key);
        if (group === undefined) {
            group = { id, name, companies: [] };
            byKey.set(key, group);
            groups.push(group);
        }

        group.companies.push(company);
    }

    return groups;
}

/**
 * Of the chosen companies, the pairs that look like one business kept in two Odoo accounts, by name.
 *
 * The server says which look alike (`companies_kept_twice`), among the companies this reader holds.
 * Chosen together their figures are added, and such a business is then counted twice.
 *
 * @param {Array<{company_id: number, other_company_id: number}>|undefined} pairs
 * @param {Array<object>} companies  those the reader may choose between
 * @param {number[]} chosen
 * @returns {Array<{one: string, other: string}>}
 */
export function keptTwiceAmong(pairs, companies, chosen) {
    const nameOf = (id) => {
        const found = chosen.includes(id) ? companies.find((company) => company.id === id) : undefined;
        return found?.display_name ?? found?.name;
    };

    return (pairs ?? [])
        .map((pair) => ({ one: nameOf(pair.company_id), other: nameOf(pair.other_company_id) }))
        .filter((pair) => pair.one && pair.other);
}

/**
 * The account whose figures are on the screen, or null when naming one would say nothing.
 *
 * Null in four cases, all of them honest silence rather than a gap: the reader holds companies
 * in only one account, so a heading that is always the same word is noise; the selection is not
 * known yet; it spans two accounts, so no single account is "the" account; or the server named
 * no account at all.
 *
 * Built out of `companyGroups` rather than beside it, which is the whole point. This counted
 * distinct account *names* while the grouping counted ids, so two accounts that happen to
 * share a name collapsed into one here and stayed two there: a selection spanning both was
 * labelled with the shared name, and the pill answered "whose figures am I reading" with one
 * account's name over figures that combine two. Keying the indicator on the same thing the
 * grouping keys on is what stops the two from ever disagreeing again.
 *
 * @param {Array<object>} companies every company the reader may see
 * @param {Array<number>} selectedIds the switcher's current selection
 * @returns {?string}
 */
export function activeConnectionName(companies, selectedIds) {
    const all = companies ?? [];
    if (companyGroups(all).length < 2) return null;

    const inScope = companyGroups(all.filter((company) => (selectedIds ?? []).includes(company.id)));

    if (inScope.length !== 1) return null;

    // The unnamed group — the server named no account — is the third silence: `companyGroups`
    // has already reduced a blank or missing name to null, and a client told no name must
    // draw no heading rather than a placeholder one.
    const [only] = inScope;

    return only.id === null ? null : only.name;
}

/** Whether something kept from an earlier visit can name a set of books at all. */
const isABook = (id) => Number.isInteger(id) || id === OWN_BOOKS;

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
        if (!Number.isInteger(saved.entity)) delete saved.entity;
        if (saved.everyEntity !== true) delete saved.everyEntity;
        if (typeof saved.filingPeriod !== 'string') delete saved.filingPeriod;
        if (!isABook(saved.booksCompany)) delete saved.booksCompany;
        if (!Number.isInteger(saved.jurisdiction)) delete saved.jurisdiction;
        if (!ACTIVITY_CODE.test(saved.activity ?? '')) delete saved.activity;
        if (!isDay(saved.asOf)) delete saved.asOf;
        if (!isForm(saved.legalForm)) delete saved.legalForm;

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

const idsIn = (companies) => [...new Set(String(companies ?? '').split(',').filter(Boolean).map(Number))];

/**
 * Whether the companies a link names can be shown together to this reader. A link that names none is about
 * those in view.
 */
export function canFollow(companies, granted, mayCombine) {
    const ids = idsIn(companies);

    return ids.every((id) => (granted ?? []).some((company) => company.id === id)) && (ids.length <= 1 || mayCombine);
}

export const useFilterStore = defineStore('filters', {
    state: () => ({
        range: 'last_30_days',
        start: null,
        end: null,
        /*
         * The companies the figures cover, always named. Empty means only that the session has
         * not arrived yet; it was once this store's spelling of "every company", while the
         * server answers a request that names none for a single one.
         */
        companies: [],
        currency: null, // null = the user's own reporting currency
        taxBasis: 'excluding_tax',
        /*
         * How tax is presented in the Business Intelligence engine. Unlike taxBasis, which is
         * a true/false switch the older endpoints take, this resolves a metric to a different
         * recorded figure — net, gross, the tax itself, or all three side by side.
         */
        tax: 'excluding',
        /*
         * The legal entity and the filing period the Legal & Compliance Center is looking at, kept
         * so that moving between its pages does not change whose filings are being read. Null is
         * "not chosen": the center then opens on an entity with books behind it, and on the
         * current quarter. Neither is part of `query` — a sales figure has no filing period.
         */
        entity: null,
        filingPeriod: null,
        /*
         * A list was asked for over every company its reader may open, in place of the one above. The
         * one above stays what it was: a page that reads one company at a time goes on showing it.
         */
        everyEntity: false,
        /*
         * Whose books are being read, where the entity answers for more than one company. Two
         * companies' books are never read as one, so this is one of them and not a selection. Null
         * is the entity's first.
         */
        booksCompany: null,
        /*
         * What the center's registers are narrowed to: a country or a part of one, an activity, the
         * day they are read on, and the legal form of the companies where several are read. Null is
         * every place, every activity, today and every form. A place is a view and never a grant: the
         * companies above decide what may be seen, wherever it is.
         */
        jurisdiction: null,
        activity: null,
        asOf: null,
        legalForm: null,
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

        /**
         * The same for the registers of the Legal & Compliance Center, in the server's words. Only
         * what somebody chose is in it, and a page sends the part of it that its answer follows
         * (`useLegalView`).
         */
        legalQuery: (state) => ({
            ...(state.jurisdiction === null ? {} : { jurisdiction_id: state.jurisdiction }),
            ...(state.activity === null ? {} : { activity_code: state.activity }),
            ...(state.asOf === null ? {} : { as_of: state.asOf }),
            ...(state.legalForm === null ? {} : { legal_form: state.legalForm }),
        }),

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

        /**
         * What a link names is what its page shows: the days it is about, and the companies where the reader holds
         * every one of them. On this tab alone, because following a link is not choosing a company.
         *
         * @param {{range?: string, start?: string, end?: string, companies?: string}} named  of the address
         * @param {Array<{id: number}>} granted  every company the reader may choose between
         * @param {boolean} mayCombine  whether the reader holds `reports.view_combined`
         */
        follow({ range, start, end, companies }, granted, mayCombine) {
            // The days of one company are not shown over another: where its companies cannot come, nothing does.
            if (!canFollow(companies, granted, mayCombine)) return;
            const ids = idsIn(companies);

            if (ids.length > 0) this.setCompanies(ids);
            if (range === 'custom' && isDay(start) && isDay(end)) this.setCustomRange(start, end);
            else if (RANGE_PRESETS.includes(range)) this.setRange(range);
        },

        setCompanies(ids) {
            this.companies = [...ids];
            this.persist();
        },

        /*
         * The reader chose a company, which is a different thing from this tab reading one.
         *
         * The owner's decision of 2026-12-19: a company selection is stored only by a request
         * that means to store one. `ResolveCompanyContext` used to write the selection down on
         * any read naming `companies`, and `query` below attaches `companies` to every scoped
         * read once there is a selection — so a second tab, a deep link or a background poll
         * relocated the reader's other surfaces mid-session, and a record list they were
         * reading became a 404 with no act of theirs.
         *
         * So the switcher says so explicitly, and nothing else does. Called from
         * `DateFilterSheet.apply()`, which is where a reader actually switches; `setCompanies`
         * stays the local-only setter for the callers that are not a reader choosing
         * (`confineToGranted`, and the tests).
         *
         * The selection is applied locally first and unconditionally. Every read carries it in
         * its own query, so the figures on this tab are right whether or not the server
         * recorded the preference; what a failure costs is stickiness — the next silent
         * request lands where it landed before — and that is not worth an error in front of
         * the reader. A refusal (a combination without `reports.view_combined`) is the server
         * refusing the same scope it would refuse on every read, which the sheet already hides
         * the affordance for.
         */
        chooseCompanies(ids) {
            this.setCompanies(ids);

            return analyticsApi.chooseCompanies(this.companies).catch(() => null);
        },

        /*
         * A link can lead to a record of a company this tab is not showing, and it would be missing
         * from the page it opens. One of the companies it can be seen in comes into view: on this
         * tab alone, because following a link is not choosing a company.
         *
         * @param {number[]} companies the reader's own companies that show the record
         * @returns {?number} the company that came into view, or null where nothing had to move
         */
        bringIntoView(companies) {
            if (companies.length === 0 || companies.some((id) => this.companies.includes(id))) return null;
            this.setCompanies([companies[0]]);

            return companies[0];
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

        /** One company, which ends the reading of them all. */
        setEntity(id) {
            this.entity = Number.isInteger(id) ? id : null;
            this.everyEntity = false;
            this.persist();
        },

        /** Every company the reader may open, where a list can be read so. */
        setEveryEntity() {
            this.everyEntity = true;
            this.persist();
        },

        /** A company's number, or the word for the own books of an entity, which are no company's. */
        setBooksCompany(id) {
            this.booksCompany = isABook(id) ? id : null;
            this.persist();
        },

        setFilingPeriod(key) {
            this.filingPeriod = key || null;
            this.persist();
        },

        /** Any of the four, and the others stay as they are. What is not one is "not chosen". */
        setLegalView({ jurisdiction = this.jurisdiction, activity = this.activity, asOf = this.asOf, legalForm = this.legalForm }) {
            this.jurisdiction = Number.isInteger(jurisdiction) ? jurisdiction : null;
            this.activity = ACTIVITY_CODE.test(activity ?? '') ? activity : null;
            this.asOf = isDay(asOf) ? asOf : null;
            this.legalForm = isForm(legalForm) ? legalForm : null;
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

        /*
         * Settle whose figures this tab shows, now that the session has arrived.
         *
         * A selection saved on this tab is kept as far as the reader may still hold it: ids
         * outside the grant go, and so does a combination once `reports.view_combined` has,
         * since the server refuses both on every read. Where nothing is left, the tab takes the
         * company the server says it answers a silent request for, so that the control names it.
         *
         * @param {Array<object>} companies every company the reader may choose between
         * @param {Array<number>} landing `selected_company_ids` from the session
         * @param {boolean} mayCombine whether the reader holds `reports.view_combined`
         */
        confineToGranted(companies, landing = [], mayCombine = true) {
            const granted = (companies ?? []).map((company) => company.id);
            if (granted.length === 0) return;

            const allowed = (ids) => {
                const held = (ids ?? []).filter((id) => granted.includes(id));
                return held.length > 1 && !mayCombine ? [] : held;
            };
            const kept = allowed(this.companies);
            const settled = kept.length > 0 ? kept : allowed(landing);

            if (settled.length === this.companies.length && settled.every((id) => this.companies.includes(id))) {
                return;
            }

            this.companies = settled;
            this.persist();
        },

        /*
         * Back to the state a reader who has never signed in would see. `$reset()` alone is
         * not enough: this store's `state()` reads `sessionStorage`, so Pinia's own reset
         * would hand the next reader the previous one's selection straight back.
         */
        reset() {
            sessionStorage.removeItem(STORAGE_KEY);
            this.$reset();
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
                    entity: this.entity,
                    everyEntity: this.everyEntity,
                    filingPeriod: this.filingPeriod,
                    booksCompany: this.booksCompany,
                    jurisdiction: this.jurisdiction,
                    activity: this.activity,
                    asOf: this.asOf,
                    legalForm: this.legalForm,
                }),
            );
        },
    },
});

/*
 * Every request names the companies this tab is showing, including the ones no page thought to
 * scope. The server answers a request that names none for the selection stored last, which a
 * second tab or the phone may have moved: the list said one company, and a record opened from it
 * was looked for in another and not found.
 */
setRequestScope(() => {
    try {
        return useFilterStore().companies;
    } catch {
        // Before Pinia exists there is no reader and nothing to name.
        return [];
    }
});
