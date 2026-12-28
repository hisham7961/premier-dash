/*
 * Whether the window is a small one. `useNarrow()` is where the command bar holds the name of the page and no controls of
 * it; `useNarrow('row')` is where a table is read as a list.
 */
import { ref } from 'vue';

function watched(width) {
    const query = globalThis.window?.matchMedia?.(`(max-width: ${width}px)`);
    const narrow = ref(query?.matches ?? false);
    query?.addEventListener?.('change', ({ matches }) => { narrow.value = matches; });

    return narrow;
}

const widths = { bar: watched(899), row: watched(640) };

export const useNarrow = (what = 'bar') => widths[what];
