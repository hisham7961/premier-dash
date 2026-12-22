/*
 * One answer to `GET /analytics/metrics` per question, shared by everyone who asks it.
 *
 * Two independent consumers read this endpoint for two different fields of the same response:
 * `useMetricDictionary` wants `data` (the vocabulary behind every "how is this measured?"),
 * and `stores/terminology` wants `meta.profile` (what this business calls a customer). Each
 * held its own cache, so a cold load of the landing page — and of each of the four main
 * sections — made the request twice, against an endpoint the server builds from the whole
 * metric registry per company context.
 *
 * The cache is keyed by the question, not by the caller: the catalogue is permission-filtered
 * and the profile is computed from the companies in scope, so a request naming companies and
 * one naming none are two different questions and get two entries. The promise is cached
 * rather than the result, so consumers mounting together wait on one request between them.
 *
 * Cleared on sign-out through `stores/readerScoped.js`, like everything else a reader's
 * session leaves behind: this is permission-filtered content and the next reader's
 * permissions are not this reader's.
 */
import { intelligence } from './endpoints.js';
import { useAuthStore } from '../stores/auth.js';
import { registerReaderScopedReset } from '../stores/readerScoped.js';

/** scope key → the in-flight or settled promise for that question. */
const asked = new Map();

/** The companies a request names, in a stable order, as one string. */
function keyOf(companies) {
    const ids = [...(companies ?? [])].map(Number).filter(Number.isFinite).sort((a, b) => a - b);

    return ids.length === 0 ? 'all' : ids.join(',');
}

/**
 * The metric catalogue for one company scope.
 *
 * It comes with the dashboards. The menu asks for it on every page, so a reader who has none would
 * be refused on every page, and is not asked for.
 *
 * @param {?number[]} companies the companies in scope, or nothing for the reader's default
 * @returns {Promise<object>} the response body
 */
export function metricCatalogue(companies = null) {
    const reader = useAuthStore();
    if (reader.user && !reader.can('dashboard.view')) return Promise.reject(new Error('This reader has no dashboards.'));

    const key = keyOf(companies);
    const held = asked.get(key);
    if (held) return held;

    const ids = [...(companies ?? [])];
    const request = intelligence
        .metrics(ids.length > 0 ? { companies: ids } : undefined)
        /*
         * A failed request is not cached. Both consumers treat a missing catalogue as "keep
         * the defaults and say nothing", so holding on to the rejection would make one
         * dropped connection permanent for the rest of the session.
         */
        .catch((cause) => {
            asked.delete(key);
            throw cause;
        });

    asked.set(key, request);

    return request;
}

/** Forget every answer. Called when a session ends. */
export function forgetMetricCatalogue() {
    asked.clear();
}

/*
 * Registered at the module, not by a consumer. What is cached here is permission-filtered —
 * the catalogue the reader may see and the profile of the companies they may see — and the
 * next reader on this tab has neither. A cache that outlived the session would hand them the
 * previous reader's answer with no request made, which is the shape of the leak that made the
 * terminology store reset itself in the first place.
 */
registerReaderScopedReset(forgetMetricCatalogue);
