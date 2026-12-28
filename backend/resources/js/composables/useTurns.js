/*
 * From one record to the next one, without going back to the list between them.
 *
 *     offerTurns(computed(() => ({ at: 3, of: 25, before, after })))     a list beside its record
 *     const turns = useTurns();                                          the head of the record
 *
 * Beside a list the neighbours are the rows over and under it, and a turn chooses that row. On the page of a record they are the
 * neighbours of the list it was opened from, as that list stood: it is held for as long as this window is open and nowhere else,
 * by the places of its rows and nothing that is in them. A record that was opened from a link has no neighbours and shows none.
 */
import { computed, inject, provide, shallowRef } from 'vue';
import { useRoute } from 'vue-router';

const TURNS = Symbol('turns');
/** The rows of the list that was seen last, as the last part of their addresses. */
const seen = shallowRef([]);

export const offerTurns = (turns) => provide(TURNS, turns);
export const rememberList = (keys) => { if (keys.length > 0) seen.value = keys.map(String); };

/** @returns {import('vue').ComputedRef<?{ at: number, of: number, before: ?(string|Function), after: ?(string|Function) }>} a function to call, or an address */
export function useTurns() {
    const beside = inject(TURNS, null);
    if (beside) return beside;
    const route = useRoute();

    return computed(() => {
        const [, home, key] = /^(.*)\/([^/]+)$/.exec(route?.path ?? '') ?? [];
        const at = seen.value.indexOf(key ?? '');
        if (at < 0 || seen.value.length < 2) return null;
        const to = (n) => (seen.value[n] === undefined ? null : `${home}/${seen.value[n]}`);

        return { at: at + 1, of: seen.value.length, before: to(at - 1), after: to(at + 1) };
    });
}
