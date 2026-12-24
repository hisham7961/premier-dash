/*
 * The metric dictionary — V3 §29.
 *
 * "Create a central bilingual Metric Dictionary … Use the same explanations on Web, Flutter,
 * reports, exports, and AI-generated results. Do not display a formula that differs from the
 * implementation."
 *
 * The last sentence is the whole design. Nothing here writes an explanation: every field comes
 * from `GET /analytics/metrics`, which the server builds from the same registry the engine
 * computes from. A metric whose derivation changes changes its explanation in the same commit,
 * because there is only one copy and it is not this one.
 *
 * ## Two sources, one dictionary
 *
 * The analytics vocabulary lives in `GET /analytics/metrics` and the dashboard's own headline
 * figures in `GET /kpis/definitions`. They are kept apart on the server for a reason: the registry
 * is what the query engine computes from, while the dashboard's definitions describe figures that
 * engine does not publish, such as net profit and the cash position. §29 asks the reader for one
 * dictionary, not two, so both are loaded here into one shape.
 *
 * They overlap, and where they do they are not synonyms. `cost_of_sales` in the registry is the
 * cost carried on sales **order** lines; `cost_of_sales` in the dashboard's definitions is the
 * figure the ledger holds. A screen showing one and explaining the other would be showing a
 * formula that differs from the implementation, which is the one thing §29 forbids by name. So a
 * caller says which source its figures came from, and `entry` is told rather than guessing. The
 * default, for a caller that does not say, is the registry — the vocabulary most screens draw on.
 *
 * Loaded once per reader, per company scope, and shared between every component that asks:
 * a hint under a table cell must not be a request. The promise is cached rather than the
 * result, so ten components mounting together make one call between them and all wait on it.
 * What the cache is keyed on, and why it is not simply "once per page load", is in
 * `loadMetricDictionary` below — the answer the server gives depends on both the reader and
 * the companies in scope, and neither of them is constant for the life of a tab.
 */
import { computed, ref, watch } from 'vue';
import { analytics } from '../api/endpoints.js';
import { forgetMetricCatalogue, metricCatalogue } from '../api/metricsCatalogue.js';
import { useAuthStore } from '../stores/auth.js';
import { useFilterStore } from '../stores/filters.js';
import { registerReaderScopedReset } from '../stores/readerScoped.js';

/**
 * A dashboard definition in the registry's shape.
 *
 * The two sources answer §29's questions under different names — `formula` against `derivation`,
 * `source` against `source_description` — and one shape is what lets one hint component explain
 * any figure on any screen. Nothing is invented in the translation: a field the definition does
 * not carry stays absent, and `date_basis`, `currency_behaviour`, `tax_basis` and `aggregation`
 * are deliberately left out, because the dashboard's definitions state those as prose rather
 * than as the registry's enumerations and printing prose through an enumeration's dictionary
 * would mistranslate it.
 */
function fromDefinition(id, row) {
    return {
        id,
        label: row.name ?? id,
        label_ar: row.name_ar ?? row.name ?? id,
        description: row.formula ?? null,
        description_ar: row.formula_ar ?? row.formula ?? null,
        source_description: row.source ?? null,
        source_description_ar: row.source_ar ?? row.source ?? null,
        derivation: row.date_basis ?? null,
        derivation_ar: row.date_basis_ar ?? row.date_basis ?? null,
        permission: row.permission ?? null,
        // What the figure says when it cannot be measured, which §29 lists as an availability
        // limitation and the registry has no column for.
        unavailable_when: row.unavailable_when ?? null,
        unavailable_when_ar: row.unavailable_when_ar ?? row.unavailable_when ?? null,
        caution: row.caution ?? null,
        caution_ar: row.caution_ar ?? row.caution ?? null,
    };
}

/** The permission a figure needs, by the name people know it by. Without a name it is not said. */
function named(row, names) {
    const known = names?.[row.permission];

    return { ...row, permission: known?.name ?? null, permission_ar: known?.name_ar ?? null };
}

const entries = ref(new Map());
const kpis = ref(new Map());
const groups = ref({});
const state = ref('idle'); // idle | loading | ready | error
let inFlight = null;

/*
 * ## The cache is per reader and per company scope, and says which
 *
 * `GET /analytics/metrics` is answered for the companies the request names: the server builds
 * it from `MetricRegistry::permitted()` for the reader and `BusinessProfile::forCompanies()`
 * for the scope, so two readers get two catalogues and two scopes get two sets of relevant
 * ids. What is held here is therefore an answer to one question, not the dictionary, and it
 * has to be labelled with the question or it will be served for another one.
 *
 * Two bookkeeping variables rather than a bare `state === 'ready'` flag:
 *
 *  - `loadedScope` is the scope `entries` belong to. With only the flag, the first scope a tab
 *    loaded was the only one it ever had — after a company switch the short-circuit returned
 *    immediately and the hints went on describing the previous company's business profile,
 *    with no request made to find out otherwise.
 *  - `pendingScope` is the scope `inFlight` was started for, so a second asker joins the
 *    request in flight only if it is asking the same question.
 *
 * And `epoch`, because a promise cannot be cancelled: signing out and switching company both
 * supersede a request, so they bump it and a reply from an earlier generation is dropped on
 * arrival rather than landing in a cache that has just been emptied of it.
 */
let loadedScope = null;
let pendingScope = null;
let epoch = 0;

/** Stops the scope watcher, or null while nothing is watching. */
let unwatchScope = null;

/** The filter store that watcher is bound to, so a second Pinia gets a watcher of its own. */
let watchedFilters = null;

/**
 * The companies a load is answered for, as one comparable string.
 *
 * Sorted and numeric, so the same selection re-chosen in another order is the same question
 * and does not re-ask it. Written to match `api/metricsCatalogue.js`, which keys its shared
 * promise the same way.
 */
function scopeKey(ids) {
    const numeric = [...(ids ?? [])].map(Number).filter(Number.isFinite).sort((a, b) => a - b);

    return numeric.length === 0 ? 'all' : numeric.join(',');
}

/*
 * This cache is a module global, not a Pinia store, so the sign-out reset that walks the
 * stores would never reach it — and what it holds is permission-filtered: a definition
 * naming the records behind a metric is a disclosure, and the next reader on this tab is not
 * this one. Registered here, at the module, so a page that imports the composable cannot
 * forget to.
 */
export function resetMetricDictionary() {
    entries.value = new Map();
    kpis.value = new Map();
    groups.value = {};
    state.value = 'idle';
    inFlight = null;
    loadedScope = null;
    pendingScope = null;
    epoch += 1;

    if (unwatchScope !== null) {
        unwatchScope();
        unwatchScope = null;
        watchedFilters = null;
    }

    forgetMetricCatalogue();
}

registerReaderScopedReset(resetMetricDictionary);

/**
 * Follow the scope switcher, so the dictionary moves with the question.
 *
 * One watcher per filter store, kept for as long as that store is the one in play. The three
 * consumers call `useMetricDictionary()` once, in setup, so without this a company switch
 * would leave every already-mounted hint explaining the previous company's figures until the
 * reader navigated. `reset()` drops the watcher with the session rather than leaving it to
 * fetch for a reader who has gone.
 */
function followScope() {
    const filters = useFilterStore();
    if (watchedFilters === filters) return;

    if (unwatchScope !== null) unwatchScope();

    watchedFilters = filters;
    unwatchScope = watch(
        // What it lists depends on the permissions of its reader as well.
        () => [scopeKey(filters.companies), useAuthStore().user?.authority].join(' '),
        () => {
            /*
             * Not for a reader who has gone. Sign-out clears the switcher's selection as part
             * of emptying this reader's stores, and that clearing is a scope change like any
             * other: without this the last act of a session would be a request for the
             * catalogue, sent with a token that has just been thrown away. The reset that
             * drops this watcher runs in the same pass but not necessarily first, so the
             * ordering cannot be relied on and is not.
             */
            if (!useAuthStore().isAuthenticated) return;

            loadMetricDictionary();
        },
        // Synchronously, because nothing here renders: the switcher applies a selection and
        // the next thing that happens is the request for that scope.
        { flush: 'sync' },
    );
}

export function loadMetricDictionary() {
    followScope();

    const selected = [...(useFilterStore().companies ?? [])];
    const key = scopeKey(selected);

    if (state.value === 'ready' && loadedScope === key) return Promise.resolve();
    if (inFlight !== null && pendingScope === key) return inFlight;

    const generation = ++epoch;
    pendingScope = key;
    state.value = 'loading';

    // Both are permission-filtered on the server, so a reader who may not see a figure gets no
    // explanation of it either — which is the right failure: §27 counts an explanation as a
    // disclosure, and a definition naming the records behind a metric is one.
    inFlight = Promise.all([
        /*
         * Through the shared catalogue: `stores/terminology` reads `meta.profile` off the
         * same response, and two caches meant two requests on every cold page load. The
         * selection goes with it — only the store's own selection, which the server gave the
         * client and intersects with the reader's grant again on arrival, so this can narrow
         * the scope the catalogue is answered for and never widen it.
         */
        metricCatalogue(selected).catch(() => null),
        analytics.definitions().catch(() => null),
    ])
        .then(([registry, definitions]) => {
            if (generation !== epoch) return;

            if (registry === null && definitions === null) {
                state.value = 'error';

                return;
            }

            const map = new Map();
            const theirs = new Map();

            for (const [id, row] of Object.entries(definitions?.data ?? {})) {
                theirs.set(id, named(fromDefinition(id, row), definitions.meta?.permissions));
            }

            for (const row of registry?.data ?? []) map.set(row.id, named(row, registry.meta?.permissions));

            entries.value = map;
            kpis.value = theirs;
            groups.value = registry?.meta?.groups ?? {};
            loadedScope = key;
            state.value = 'ready';
        })
        .catch(() => {
            if (generation !== epoch) return;
            // A missing dictionary is not an error worth showing: a hint disappears and the
            // figure above it is unaffected. The reader loses an explanation, not a number.
            state.value = 'error';
        })
        .finally(() => {
            if (generation !== epoch) return;
            inFlight = null;
            pendingScope = null;
        });

    return inFlight;
}

export function useMetricDictionary(locale) {
    loadMetricDictionary();

    const arabic = computed(() => (locale ? locale.value === 'ar' : false));

    /**
     * One figure's entry, from the source the caller names.
     *
     * `kpis` is the dashboard's own definitions, `registry` the analytics vocabulary. Either way
     * the other is the fallback, because a key that only one source carries should still be
     * explained — the preference decides which wins where both do, not which is allowed.
     */
    const entry = (key, source = 'registry') => {
        const first = source === 'kpis' ? kpis.value : entries.value;
        const second = source === 'kpis' ? entries.value : kpis.value;

        return first.get(key) ?? second.get(key) ?? null;
    };

    /*
     * A label for a key. The fallback is the key with its underscores opened out rather than
     * the key itself: `gross_margin` reads as "gross margin" and not as a column name, and a
     * reader can still tell it was not translated.
     */
    const label = (key, source = 'registry') => {
        const row = entry(key, source);
        if (!row) return String(key ?? '').replace(/_/g, ' ');

        return (arabic.value ? row.label_ar : row.label) || row.label || key;
    };

    const describe = (key, source = 'registry') => {
        const row = entry(key, source);
        if (!row) return null;

        return (arabic.value ? row.description_ar : row.description) || row.description || null;
    };

    return {
        state: computed(() => state.value),
        ready: computed(() => state.value === 'ready'),
        groups: computed(() => groups.value),
        entry,
        label,
        describe,
        /** Every key the analytics catalogue holds, for a screen that offers a choice of metric. */
        keys: computed(() => [...entries.value.keys()]),
    };
}
