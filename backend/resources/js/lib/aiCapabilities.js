/*
 * What the AI surface will accept for this reader, fetched once.
 *
 * `/ai/capabilities` reports three unrelated things that happen to be settled at the same
 * moment: which file types the server will read, whether voice is available, and which record
 * kinds this reader may ask the assistant about. A detail page may hold several buttons that
 * each need the third of those, and a page load should not ask four times.
 *
 * Module state rather than store state: it is a capability report, not application state. It
 * does not change while a reader is signed in, and nothing writes to it — the server
 * re-authorises every question regardless of what this says.
 *
 * It is a cache of a courtesy. Nothing here is a permission check.
 */

import { ref, watch } from 'vue';
import { ai } from '../api/endpoints.js';
import { locale } from '../i18n/index.js';
import { useAuthStore } from '../stores/auth.js';

export const capabilities = ref(null);

/** Nothing can be asked about anything. */
const NOTHING = { ask_about: { kinds: [], intents: {}, labels: {}, nouns: {} } };

let inflight = null;
let fetchedFor = null;

/**
 * Fetch the report once per reader; concurrent callers share the one request.
 *
 * Kept against the id of the reader it was fetched for, because signing out does not reload
 * this application. Two people signing in one after the other would otherwise share a copy,
 * and the second would be shown the buttons the first was entitled to — every one of which
 * the server refuses, but the row of them says which modules the first reader could open.
 *
 * And against the language it was fetched in. The action labels and the word for each record
 * kind are composed by the server in the reader's language, and switching language here does
 * not reload the application either: a copy taken in Arabic left Arabic buttons on an English
 * screen until the next refresh.
 */
export async function loadCapabilities() {
    const auth = useAuthStore();
    // The assistant is for people who work here, and for those of them who may ask it.
    if (auth.isFromOutside || !auth.can('ai.use')) return NOTHING;

    const reader = `${auth.user?.id ?? null}:${locale.value}`;

    if (capabilities.value && fetchedFor === reader) return capabilities.value;
    if (fetchedFor !== reader) forgetCapabilities();

    fetchedFor = reader;

    inflight ??= ai
        .capabilities()
        .then((body) => {
            // Only if this is still the reader it was fetched for: a sign-out mid-flight
            // would otherwise land one reader's report under the next reader's id.
            if (fetchedFor === reader) capabilities.value = body.data;

            return body.data;
        })
        .catch(() => {
            /*
             * A failure here draws no buttons and says nothing. The reader came to this page
             * to read a record, and an error banner about an assistant they had not asked for
             * would be noise over the figures they did.
             */
            if (fetchedFor === reader) capabilities.value = NOTHING;

            return NOTHING;
        })
        .finally(() => {
            inflight = null;
        });

    return inflight;
}

// Switching language is a decision made on the page, so the report is re-read there and
// then rather than at the next navigation: the buttons are in view when the language changes.
watch(locale, () => {
    if (fetchedFor !== null) loadCapabilities();
});

/** Forget it, so the next reader asks again. */
export function forgetCapabilities() {
    capabilities.value = null;
    fetchedFor = null;
    inflight = null;
}
