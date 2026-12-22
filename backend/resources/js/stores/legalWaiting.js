/*
 * How many requests wait for this reader's decision: the number beside the page where they are decided.
 *
 * The center's own menu asks, for the companies chosen at the top, and asks again as the reader moves
 * about in it. Where it could not be read there is no number. A nought would say that nothing waits.
 * How much waits in all, for every company the reader may open, is `legalWaiting` of the session.
 */
import { computed, watch } from 'vue';
import { defineStore } from 'pinia';
import { legal as api } from '../api/endpoints.js';
import { useAuthStore } from './auth.js';
import { useFilterStore } from './filters.js';
import { useResource } from '../composables/useResource.js';

/** An answer younger than this is not asked for again because somebody opened another page. */
const FRESH_FOR_MS = 60_000;

export const useLegalWaitingStore = defineStore('legalWaiting', () => {
    const auth = useAuthStore();
    const filters = useFilterStore();
    const answer = useResource((signal) => api.approvalsWaiting(signal));

    let isWatched = false;
    let askedAt = 0;

    async function load() {
        if (!auth.can('legal.view')) return;
        askedAt = Date.now();
        await answer.load();
    }

    /** From the center's menu, on every page of it: the first time, and then only once the answer has aged. */
    function keep() {
        if (!isWatched) {
            isWatched = true;
            // The queue holds what belongs to the chosen companies, so the number does too.
            watch(() => filters.companies, () => { if (isWatched) load(); });
        }
        if (Date.now() - askedAt > FRESH_FOR_MS) load();
    }

    /** Something was decided or asked for. Where no menu shows the number there is nothing to bring up to date. */
    const again = () => { if (isWatched) load(); };

    const yours = computed(() => answer.data.value?.data.yours ?? 0);

    function reset() {
        isWatched = false;
        askedAt = 0;
        answer.clear();
    }

    return {
        /** `3`, or `99+` where the server stopped counting. Null where none waits or nobody could say. */
        shown: computed(() => (yours.value > 0 ? `${yours.value}${answer.data.value.data.or_more ? '+' : ''}` : null)),
        yours,
        keep,
        again,
        reset,
    };
});
