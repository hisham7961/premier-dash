/*
 * How close the rows of the tables stand: with room, or close for a long list. It is one choice for every table of this browser, kept in it
 * and sent nowhere.
 */
import { ref } from 'vue';

const KEY = 'premier.rows.close';
const isClose = ref(read());

function read() {
    try { return globalThis.localStorage?.getItem(KEY) === '1'; } catch { return false; }
}

export function useCloseRows() {
    return { isClose, turn: () => {
        isClose.value = !isClose.value;
        try { globalThis.localStorage?.setItem(KEY, isClose.value ? '1' : '0'); } catch { /* A browser that keeps nothing keeps the choice for this window. */ }
    } };
}
