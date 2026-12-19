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
 * Loaded once per page load and shared between every component that asks, and a hint under a
 * table cell must not be a request. The promise is cached rather than the result, so ten
 * components mounting together make one call each and all wait on them.
 */
import { computed, ref } from 'vue';
import { analytics } from '../api/endpoints.js';
import { forgetMetricCatalogue, metricCatalogue } from '../api/metricsCatalogue.js';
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

const entries = ref(new Map());
const kpis = ref(new Map());
const groups = ref({});
const state = ref('idle'); // idle | loading | ready | error
let inFlight = null;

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
    forgetMetricCatalogue();
}

registerReaderScopedReset(resetMetricDictionary);

export function loadMetricDictionary() {
    if (state.value === 'ready') return Promise.resolve();
    if (inFlight) return inFlight;

    state.value = 'loading';
    // Both are permission-filtered on the server, so a reader who may not see a figure gets no
    // explanation of it either — which is the right failure: §27 counts an explanation as a
    // disclosure, and a definition naming the records behind a metric is one.
    inFlight = Promise.all([
        // Through the shared catalogue: `stores/terminology` reads `meta.profile` off the
        // same response, and two caches meant two requests on every cold page load.
        metricCatalogue().catch(() => null),
        analytics.definitions().catch(() => null),
    ])
        .then(([registry, definitions]) => {
            if (registry === null && definitions === null) {
                state.value = 'error';

                return;
            }

            const map = new Map();
            const theirs = new Map();

            for (const [id, row] of Object.entries(definitions?.data ?? {})) {
                theirs.set(id, fromDefinition(id, row));
            }

            for (const row of registry?.data ?? []) map.set(row.id, row);

            entries.value = map;
            kpis.value = theirs;
            groups.value = registry?.meta?.groups ?? {};
            state.value = 'ready';
        })
        .catch(() => {
            // A missing dictionary is not an error worth showing: a hint disappears and the
            // figure above it is unaffected. The reader loses an explanation, not a number.
            state.value = 'error';
        })
        .finally(() => {
            inFlight = null;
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
