/*
 * What a company's record may hold, and what a form about it may offer: the kinds of fact with
 * their fields, the places a law belongs to, and the kinds of decision.
 *
 * None of it is about one company, so it is asked for once and kept while the reader is signed in.
 */
import { computed, watch } from 'vue';
import { defineStore } from 'pinia';
import { entityRecord as api, legal } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';

const answered = ({ state }) => new Promise((resolve) => {
    const stop = watch(state, (now) => {
        if (now === 'loading') return;
        stop();
        resolve();
    }, { flush: 'sync' });
});

/**
 * Wait for an answer that may be here already, or on its way: asking again would drop that request,
 * and whoever waits for it with it. A form that cannot offer its choices does not open.
 */
export async function need(resource) {
    if (!['ready', 'loading'].includes(resource.state.value)) resource.load();
    if (resource.state.value === 'loading') await answered(resource);
    if (resource.state.value !== 'ready') throw resource.error.value;
}

export const useLegalCatalogue = defineStore('legalCatalogue', () => {
    const kinds = useResource((signal) => api.factKinds(signal));
    const places = useResource((signal) => api.places(signal));
    const decisions = useResource((signal) => legal.governanceActKinds(signal));

    const once = (resource) => () => (['idle', 'error', 'offline'].includes(resource.state.value) ? resource.load() : null);

    return {
        /** For a page that draws with them: they are asked for, and the page does not wait. */
        ensureKinds: once(kinds), ensureDecisions: once(decisions),
        /** How far that has come, for a page that may not say "none" before it knows what there could be. */
        kindsState: computed(() => kinds.state.value),
        /** For a form that offers them. */
        needRecords: () => Promise.all([kinds, places].map(need)),
        needDecisions: () => Promise.all([kinds, places, decisions].map(need)),

        /** The kinds of fact by their key. */
        factKinds: computed(() => Object.fromEntries((kinds.data.value?.data ?? []).map((kind) => [kind.key, kind]))),
        /** What else a form offers: kinds of place and registration, and the decisions each change can come of. */
        offered: computed(() => kinds.data.value?.meta ?? {}),
        placeRows: computed(() => places.data.value?.data ?? []),
        decisionKinds: computed(() => decisions.data.value?.data ?? []),
        /** The details that may stand beside any kind of decision, and the lists its form chooses from. */
        decisionLists: computed(() => decisions.data.value?.meta ?? {}),

        reset() {
            [kinds, places, decisions].forEach((resource) => resource.clear());
        },
    };
});
