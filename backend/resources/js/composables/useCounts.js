/*
 * How many rows a list holds under each of several narrowings, as the server counts them: the same address, under the filters it already
 * takes, asked for one row so that only its count comes back.
 *
 *     const { counts, load } = useCounts(records.deliveries, { late: { late: 1 }, done: { state: ['done'] } });
 *     counts.value.late      7, or null while it is not known or where this reader may not know it
 */
import { computed } from 'vue';
import { useResource } from './useResource.js';

/**
 * @param {(params: object, signal: AbortSignal) => Promise<object>} asks the call that lists them
 * @param {Record<string, object>} narrowings by name, each one what the address is asked with
 */
export function useCounts(asks, narrowings) {
    const all = Object.entries(narrowings).map(([key, params]) => [key, useResource((signal) => asks({ ...params, per_page: 1 }, signal))]);

    return {
        counts: computed(() => Object.fromEntries(all.map(([key, { data }]) => [key, data.value?.meta?.total ?? null]))),
        /** Whether one of them is on its way for the first time. */
        isComing: computed(() => all.some(([, { state, data }]) => state.value === 'loading' && data.value === null)),
        load: () => all.forEach(([, one]) => one.load()),
    };
}
