/*
 * What this business calls things — V3 §15.
 *
 * §15 lists "applicable business terminology" among what a profile defines, and says "The
 * profile changes presentation and feature availability." The server has defined the words
 * since M3: `BusinessProfile::describe()` publishes `terminology`, `terminology_ar` and
 * `disputed_terms` on every `GET /analytics/metrics`. Until this store existed nothing on
 * either client read them, so a retail owner was still shown "Orders" and a SaaS owner was
 * still shown "Customers".
 *
 * ## What this is not
 *
 * It is not a second translation layer. Every label still comes from `i18n/` and is still the
 * default; terminology only *replaces* a default where the profile has a word for that exact
 * thing. The resolver below is therefore written as "default, unless" rather than "look up,
 * and hope" — there is no path through it that returns an empty string, because a blank label
 * is worse than the wrong word, and a reader who sees "Orders" on a retail install has lost
 * nothing but a nicety.
 *
 * ## The four reasons the default stands
 *
 * 1. **No profile.** Nobody has classified the business, the request was refused, or it has
 *    not come back yet. An unclassified company is the default install and always was.
 * 2. **No word for this key.** `wholesale` and `ecommerce` define no terminology at all, and
 *    even `retail` defines nothing for a product. A key the table does not carry is not a gap
 *    to fill — it is the profile saying this business uses the ordinary word.
 * 3. **Disputed.** A company that is both retail and services has two answers for what an
 *    order is called. `terminology()` on the server gives the word to the first activity in
 *    registry order and `disputed_terms` names what it did that to, precisely so an interface
 *    can decline to pick a side the owner did not. We decline.
 * 4. **No Arabic word.** Arabic is the default locale, not a translation of the English. A
 *    term with an English word and no Arabic one falls back to the Arabic *default label* —
 *    never to the English word, which would put a Latin noun in the middle of an Arabic
 *    screen.
 */

import { defineStore } from 'pinia';
import { watch } from 'vue';
import { metricCatalogue } from '../api/metricsCatalogue.js';
import { useAuthStore } from './auth.js';
import { useFilterStore } from './filters.js';
import { locale } from '../i18n/index.js';

/*
 * The request in flight, if any. A module variable rather than store state because a promise
 * is not something a component should be able to watch, and because the request is per page
 * load rather than per store instance — the same reasoning, and the same shape, as the metric
 * dictionary's own cache.
 */
let inFlight = null;

/** The scope `inFlight` was started for, so a second asker joins it only if it asks the same. */
let pendingScope = null;

/*
 * Which generation of the request the answers belong to.
 *
 * A promise cannot be cancelled, so the two things that supersede one — signing out, and
 * narrowing the scope switcher — bump this instead, and a reply from an earlier generation is
 * dropped on arrival. Without it a sign-out mid-flight would be followed by the previous
 * reader's profile landing in a store that had just been emptied of it.
 */
let epoch = 0;

/** Stops the scope watcher, or null while nothing is watching. */
let unwatchScope = null;

/** The filter store that watcher is bound to, so a second Pinia gets a watcher of its own. */
let watchedFilters = null;

/**
 * The selection, as one comparable string.
 *
 * Sorted and numeric, so a selection re-chosen in another order is the same scope and does not
 * cost a request. Empty — the store's "every company I may see" — is the empty string.
 *
 * @param {Array<number>} ids
 * @returns {string}
 */
function scopeKey(ids) {
    return [...(ids ?? [])].map(Number).sort((a, b) => a - b).join(',');
}

/**
 * The terminology keys the server's activity registry actually defines.
 *
 * Checked rather than trusted: this is the contract between the two sides, and a client that
 * asked for a key the registry has no concept of would be inventing a word for something the
 * owner was never asked about. A key outside this list resolves to the default, so a typo in a
 * call site shows up as an unchanged label rather than as a word nobody chose.
 *
 * `order`/`orders` and `product`/`products` are defined as pairs; `customer` and
 * `qty_undelivered` are singular-only, and nothing here pluralises a word the registry left
 * singular — "Shopper" to "Shoppers" is mechanical in English and guesswork in Arabic.
 */
export const TERM_KEYS = ['order', 'orders', 'customer', 'product', 'products', 'qty_undelivered'];

/**
 * One word, or the default label.
 *
 * Pure, and exported on its own so the rule can be tested without a store, a network or a
 * component. `profile` is the shape `describe()` publishes; anything missing from it is
 * treated as absent rather than as an error.
 *
 * @param {{terminology?: object, terminology_ar?: object, disputed_terms?: string[]}|null} profile
 * @param {string} key one of `TERM_KEYS`
 * @param {string} fallback the default label, already translated
 * @param {string} localeCode 'ar' or 'en'
 * @returns {string}
 */
export function resolveTerm(profile, key, fallback, localeCode = 'ar') {
    // A caller with no default label has nothing to fall back to, which would be the one way
    // to render an empty label. Treat the key itself as the floor rather than returning ''.
    const base = typeof fallback === 'string' && fallback !== '' ? fallback : String(key ?? '');

    if (!profile || typeof profile !== 'object') return base;
    if (!TERM_KEYS.includes(key)) return base;
    if (Array.isArray(profile.disputed_terms) && profile.disputed_terms.includes(key)) return base;

    const table = localeCode === 'ar' ? profile.terminology_ar : profile.terminology;
    if (!table || typeof table !== 'object') return base;

    const word = table[key];
    if (typeof word !== 'string') return base;

    const trimmed = word.trim();

    return trimmed === '' ? base : trimmed;
}

export const useTerminologyStore = defineStore('terminology', {
    state: () => ({
        /*
         * The profile as the server describes it, or null while nobody has asked or the ask
         * failed. Held whole rather than picked apart: `kind` and `configured` are what a
         * future screen needs to explain *why* a word changed, and dropping them here would
         * mean fetching the same response twice.
         */
        profile: null,
        status: 'idle', // idle | loading | ready | unavailable

        /*
         * The company selection `profile` was computed for, as `scopeKey` writes it, or null
         * while nothing has been loaded. Held so `load()` can tell "already answered" from
         * "answered for a different question": the words describe the companies in scope, so
         * narrowing the switcher to the retail company of a retail-and-SaaS grant is a
         * different question with a different answer.
         */
        scope: null,
    }),

    getters: {
        /** Whether a profile is loaded and says anything at all about what to call things. */
        hasTerms: (state) => {
            const en = state.profile?.terminology ?? {};
            const ar = state.profile?.terminology_ar ?? {};

            return Object.keys(en).length > 0 || Object.keys(ar).length > 0;
        },
    },

    actions: {
        /**
         * One word for the reader's current locale, or the default label.
         *
         * `fallback` is the caller's own `t('nav.orders')` — already translated, already
         * correct. This method can only replace it, never blank it.
         */
        term(key, fallback) {
            return resolveTerm(this.profile, key, fallback, locale.value);
        },

        /**
         * Follow the scope switcher, so the words move with the question.
         *
         * One watcher per filter store, kept for as long as that store is the one in play: the
         * switcher is global and so is this store, and `reset()` drops the watcher with the
         * session rather than leaving it to fetch for a reader who has gone. `watch` rather
         * than `$subscribe`, because only the companies change the answer — moving the date
         * range must not cost a request.
         */
        followScope() {
            const filters = useFilterStore();
            if (watchedFilters === filters) return;

            if (unwatchScope !== null) unwatchScope();

            watchedFilters = filters;
            unwatchScope = watch(
                () => scopeKey(filters.companies),
                () => {
                    // Signing out clears the switcher's selection, which IS a scope change, and
                    // the reset that drops this watcher runs in the same pass but not reliably
                    // first. Without the guard the last act of a session is a request for the
                    // profile sent with a token that has just been thrown away.
                    if (!useAuthStore().isAuthenticated) return;

                    this.load();
                },
                // Synchronously, because nothing here renders: the switcher applies a
                // selection and the next thing that happens is the request for that scope.
                { flush: 'sync' },
            );
        },

        /**
         * Fetch the profile for the companies currently in scope.
         *
         * Shared with `useMetricDictionary`, which reads the same response for a different
         * field; both are idempotent and both swallow failure, because a reader who may not
         * ask for the metric catalogue is a reader who keeps the default labels rather than a
         * reader who sees an error. The promise is cached rather than the result, so a side
         * navigation and three pages mounting together make one request between them.
         *
         * ## Why the selection goes with it
         *
         * The server computes the profile from `CompanyContext`, so a request that names no
         * company is answered for whichever single company `ScopeSelection` fell back to —
         * never for the companies the reader is actually looking at. An owner whose grant
         * spans a retail and a SaaS company could narrow the switcher to the retail one and
         * still read the mixed profile, with `order`/`orders` in `disputed_terms` and so with
         * every default word left standing: the feature was silently off for exactly the
         * multi-company owner §7 and §9 are built for.
         *
         * Only the store's own selection is sent, which is a selection the server gave the
         * client in the first place, and the server intersects it with the reader's grant
         * again on arrival. So this can narrow the profile's scope and never widen it.
         */
        load() {
            this.followScope();

            // The catalogue is one permission, and a reader known not to have it would be refused
            // on every page they open. They keep the default words, as they do after a refusal.
            const auth = useAuthStore();
            if (auth.user && !auth.can('dashboard.view')) return Promise.resolve();

            const selected = [...(useFilterStore().companies ?? [])];
            const key = scopeKey(selected);

            if (this.status === 'ready' && this.scope === key) return Promise.resolve();
            if (inFlight !== null && pendingScope === key) return inFlight;

            const generation = ++epoch;
            pendingScope = key;
            this.status = 'loading';

            /*
             * Through the shared catalogue, not straight at the endpoint. `useMetricDictionary`
             * asks the same endpoint for a different field of the same response, and with both
             * holding their own cache a cold page load made the request twice.
             */
            inFlight = metricCatalogue(selected)
                .then((response) => {
                    if (generation !== epoch) return;
                    const described = response?.meta?.profile ?? null;
                    this.profile = described && typeof described === 'object' ? described : null;
                    this.scope = key;
                    this.status = 'ready';
                })
                .catch(() => {
                    if (generation !== epoch) return;
                    // Permission, network, or a server that has no profile to describe. The
                    // screen keeps every default label and nothing is said about it: §15's
                    // terminology is presentation, and a missing nicety is not an error.
                    this.profile = null;
                    this.scope = key;
                    this.status = 'unavailable';
                })
                .finally(() => {
                    if (generation !== epoch) return;
                    inFlight = null;
                    pendingScope = null;
                });

            return inFlight;
        },

        /**
         * Forget everything this reader's profile said. Called when a session ends.
         *
         * `TopBar` signs out with `router.push('/login')` — SPA navigation, no page reload —
         * so nothing resets Pinia between one reader and the next in that tab. Without this
         * the store kept `status: 'ready'` and the previous reader's `profile`, `load()`
         * short-circuited for the person signing in after them, and the navigation and every
         * app bar read the first reader's business words: a disclosure of what kind of
         * business their company is. The same care the sign-out already took over anything
         * else held from the last session.
         *
         * The in-flight request is superseded rather than awaited, so a reply that was already
         * on its way cannot land in the emptied store.
         */
        reset() {
            epoch += 1;
            inFlight = null;
            pendingScope = null;

            if (unwatchScope !== null) {
                unwatchScope();
                unwatchScope = null;
                watchedFilters = null;
            }

            this.$reset();
        },
    },
});
