/*
 * The one way a page loads something: the question, the answer, and what stands there meanwhile.
 *
 * Whose figures they are is part of every question, whether or not a page thought of it: the
 * companies chosen at the top, the reader who is signed in and what they may see. When one changes, what stood there
 * goes at once, an answer still on its way is dropped, and the same thing is asked again for the
 * new ones. No figure of one company is ever on the screen under the name of another.
 *
 * The period, the currency and the tax basis are part of it as well. A page that follows them calls
 * `load()` when they move, and its former answer goes because the question is another one. Asking the
 * same question again leaves the answer where it is, so that saving a row blanks nothing.
 *
 * What a page narrows by itself, a state or a page number, it gives as `also`. Until the new answer
 * comes, `isEarlier` says that what is there answers the question before.
 */

import { computed, getCurrentScope, onScopeDispose, ref, shallowRef, watch } from 'vue';
import { ApiError } from '../api/client.js';
import { useAuthStore } from '../stores/auth.js';
import { useFilterStore } from '../stores/filters.js';

/** Whose records are being read, by whom, and with which rights. A page for somebody with a link has none of them. */
function whose() {
    try {
        const { user } = useAuthStore();

        return JSON.stringify([user?.id ?? null, user?.authority ?? null, useFilterStore().companies]);
    } catch {
        return '';
    }
}

/** The figures of which days, in which currency and with which tax. */
function which() {
    try {
        const { companies: _companies, ...rest } = useFilterStore().analyticsQuery;

        return rest;
    } catch {
        return {};
    }
}

/** What was handed to `load()`, without the press of a button that called it. */
const told = (args) => args.filter((one) => typeof one?.preventDefault !== 'function');

/**
 * @param {(signal: AbortSignal, ...args: unknown[]) => Promise<object>} loader
 * @param {object} options
 * @param {boolean} options.immediate ask as soon as it is made
 * @param {() => boolean} options.ready whether there is a question to repeat for the companies just chosen
 * @param {() => unknown} options.also what else the answer depends on, where the page asks again by itself
 */
export function useResource(loader, { immediate = false, ready = () => true, also = () => null } = {}) {
    const data = shallowRef(null);
    const state = ref('idle'); // idle | loading | ready | error | forbidden | off | offline
    const error = ref(null);
    const isEarlier = ref(false);

    let controller = null;
    let asked = null; // The arguments of the last question, or null where none was asked.
    let answers = null; // The question `data` is the answer to.

    function drop() {
        controller?.abort();
        controller = null;
        data.value = null;
        error.value = null;
        isEarlier.value = false;
        answers = null;
    }

    async function load(...args) {
        asked = told(args);
        controller?.abort();
        controller = new AbortController();
        const mine = controller;
        const question = JSON.stringify([whose(), which(), asked]);
        const narrowed = JSON.stringify(also() ?? null);

        // One that could not be refreshed would be drawn as if it had been.
        if (data.value !== null && (answers?.question !== question || error.value !== null)) data.value = null;
        isEarlier.value = data.value !== null && answers.narrowed !== narrowed;
        state.value = 'loading';
        error.value = null;

        try {
            const payload = await loader(mine.signal, ...asked);
            if (mine.signal.aborted) return null;
            data.value = payload;
            answers = { question, narrowed };
            isEarlier.value = false;
            state.value = 'ready';
            return payload;
        } catch (cause) {
            if (cause?.name === 'AbortError' || mine.signal.aborted) return null;
            error.value = cause;

            if (cause instanceof ApiError && ['not_turned_on', 'strategy_is_off', 'workforce_is_off'].includes(cause.error)) {
                // Somebody may open it, and the part of the center it is in is turned off.
                state.value = 'off';
            } else if (cause instanceof ApiError && cause.isForbidden) {
                state.value = 'forbidden';
            } else if (cause instanceof ApiError && cause.status === 0) {
                state.value = 'offline';
            } else {
                state.value = 'error';
            }
            // What may not be read any more is not left lying there, and neither is an answer to
            // another question than the one that failed.
            if (['forbidden', 'off'].includes(state.value) || isEarlier.value) {
                data.value = null;
                isEarlier.value = false;
            }
            return null;
        }
    }

    /** Forget the answer, and any still on its way: the question it belonged to has changed. */
    function clear() {
        drop();
        asked = null;
        state.value = 'idle';
    }

    const repeats = () => useAuthStore().isAuthenticated && ready();

    if (getCurrentScope()) {
        // Before anything is drawn, and before whatever the page itself does about it.
        watch(whose, () => {
            drop();
            if (asked !== null && !repeats()) asked = null;
            state.value = asked === null ? 'idle' : 'loading';
        }, { flush: 'sync' });

        // After it, so that a page that asked by itself is not asked for twice.
        watch(whose, () => {
            if (asked === null || controller !== null) return;
            if (repeats()) load(...asked);
            else state.value = 'idle';
        }, { flush: 'post' });

        onScopeDispose(() => controller?.abort());
    }

    if (immediate) load();

    return {
        data,
        state,
        error,
        load,
        clear,
        /** What is there answers the question before: another page of the list, another state. */
        isEarlier,
        isLoading: computed(() => state.value === 'loading'),
        isReady: computed(() => state.value === 'ready'),
        /** True for any state the page should render as a StateBlock rather than content. */
        blocked: computed(() => ['error', 'forbidden', 'off', 'offline'].includes(state.value)),
    };
}
