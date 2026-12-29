/*
 * The one state most of a list's rows share, said once under the list and not on every row.
 *
 *     const { isSaid, usual } = useUsualState(() => props.rows);
 *     <StatusChip v-if="isSaid(row)" … />   <ListNotes :notes="usual" />
 *
 * A page of many short lists says the usual state once for all of them: it provides `USUAL_OF_THE_PAGE` (`usualOfAll`), and each
 * list under it leaves that word out and writes no line of its own.
 *
 * What is wrong is never the usual state: a row in the colour of danger keeps its word wherever it stands. Whoever hears
 * the page hears the state on every row, so a row whose word is left out carries it unseen.
 */
import { computed, inject } from 'vue';
import { theUsual } from '../lib/sameForAll.js';
import { useI18n } from '../i18n/index.js';

/** Fewer rows than this are read one by one, and a line under them would cost more than it spares. */
const FEW = 4;

/** What a page provides where it says the usual state of all its lists once: a ref of `{ state, tone }`, or of null. */
export const USUAL_OF_THE_PAGE = Symbol('the usual state of every list of a page');

/**
 * The state more than half the rows of several lists share, for the page to say once. Each of its lists is too short to have a usual
 * state of its own, and together they repeat one word down the whole page: so here a plain majority is enough.
 *
 * @param {object[]} rows of all of them
 */
export function usualOfAll(rows) {
    const states = rows.filter(({ state }) => state).map(({ state, tone }) => JSON.stringify([state, tone ?? 'neutral']));
    if (states.length < FEW) return null;
    const times = new Map();
    for (const one of states) times.set(one, (times.get(one) ?? 0) + 1);
    const [usual, said] = [...times.entries()].sort((a, b) => b[1] - a[1])[0];
    const [state, tone] = JSON.parse(usual);

    return said * 2 <= states.length || tone === 'danger' ? null : { state, tone };
}

/** @param {() => object[]} rows each with `state`, the word, and `tone` */
export function useUsualState(rows) {
    const { t } = useI18n();
    const ofThePage = inject(USUAL_OF_THE_PAGE, null);
    const shared = computed(() => {
        if (ofThePage?.value) return { ...ofThePage.value, every: false, isSaidAbove: true };

        const states = rows().map(({ state, tone }) => (state ? JSON.stringify([state, tone ?? 'neutral']) : null));
        const usual = states.length < FEW ? null : theUsual(states);
        if (usual === null) return null;
        const [state, tone] = JSON.parse(usual);

        return tone === 'danger' ? null : { state, tone, every: states.every((one) => one === usual) };
    });

    return {
        isSaid: (row) => Boolean(row.state) && !(shared.value && row.state === shared.value.state && (row.tone ?? 'neutral') === shared.value.tone),
        usual: computed(() => (shared.value && !shared.value.isSaidAbove ? [t(shared.value.every ? 'legal.frame.everyRow' : 'legal.frame.mostRows', { state: shared.value.state })] : [])),
    };
}
