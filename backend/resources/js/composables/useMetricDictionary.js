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
 * Loaded once per page load and shared between every component that asks — the catalogue is the
 * same 92 entries for the whole session, and a hint under a table cell must not be a request.
 * The promise is cached rather than the result, so ten components mounting together make one
 * call and all wait on it.
 */
import { computed, ref } from 'vue';
import { intelligence } from '../api/endpoints.js';

const entries = ref(new Map());
const groups = ref({});
const state = ref('idle'); // idle | loading | ready | error
let inFlight = null;

export function loadMetricDictionary() {
    if (state.value === 'ready') return Promise.resolve();
    if (inFlight) return inFlight;

    state.value = 'loading';
    inFlight = intelligence
        .metrics()
        .then((response) => {
            const map = new Map();
            for (const row of response?.data ?? []) map.set(row.id, row);
            entries.value = map;
            groups.value = response?.meta?.groups ?? {};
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

    /** The registry's own entry, or null for a key it does not carry. */
    const entry = (key) => entries.value.get(key) ?? null;

    /*
     * A label for a key. The fallback is the key with its underscores opened out rather than
     * the key itself: `gross_margin` reads as "gross margin" and not as a column name, and a
     * reader can still tell it was not translated.
     */
    const label = (key) => {
        const row = entry(key);
        if (!row) return String(key ?? '').replace(/_/g, ' ');

        return (arabic.value ? row.label_ar : row.label) || row.label || key;
    };

    const describe = (key) => {
        const row = entry(key);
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
        /** Every key the catalogue holds, for a screen that offers a choice of metric. */
        keys: computed(() => [...entries.value.keys()]),
    };
}
