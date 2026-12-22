/*
 * Load something from the API into the five states every panel must handle.
 *
 * Requests are aborted when a newer one starts, so dragging the date range across several
 * presets cannot leave an older response landing last and showing the wrong period.
 */

import { ref, shallowRef, computed } from 'vue';
import { ApiError } from '../api/client.js';

export function useResource(loader, { immediate = false } = {}) {
    const data = shallowRef(null);
    const state = ref('idle'); // idle | loading | ready | error | forbidden | off | offline
    const error = ref(null);

    let controller = null;

    async function load(...args) {
        controller?.abort();
        controller = new AbortController();
        const mine = controller;

        state.value = 'loading';
        error.value = null;

        try {
            const payload = await loader(mine.signal, ...args);
            if (mine.signal.aborted) return null;
            data.value = payload;
            state.value = 'ready';
            return payload;
        } catch (cause) {
            if (cause?.name === 'AbortError' || mine.signal.aborted) return null;
            error.value = cause;

            if (cause instanceof ApiError && cause.error === 'not_turned_on') {
                // Somebody may open it, and the part of the center it is in is turned off.
                state.value = 'off';
            } else if (cause instanceof ApiError && cause.isForbidden) {
                state.value = 'forbidden';
            } else if (cause instanceof ApiError && cause.status === 0) {
                state.value = 'offline';
            } else {
                state.value = 'error';
            }
            return null;
        }
    }

    /** Forget the answer, and any still on its way: the question it belonged to has changed. */
    function clear() {
        controller?.abort();
        controller = null;
        data.value = null;
        error.value = null;
        state.value = 'idle';
    }

    if (immediate) load();

    return {
        data,
        state,
        error,
        load,
        clear,
        isLoading: computed(() => state.value === 'loading'),
        isReady: computed(() => state.value === 'ready'),
        /** True for any state the page should render as a StateBlock rather than content. */
        blocked: computed(() => ['error', 'forbidden', 'off', 'offline'].includes(state.value)),
    };
}
