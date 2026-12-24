/*
 * A list that opens narrowed ("in use and waiting") and finds nothing asks once more without that, so
 * that it never says there is nothing while its own opening hides something. Both questions are the
 * same but for the narrowing: whatever holds for the reader on the first holds on the second.
 */

const lead = (opens) => (typeof opens === 'function' ? opens() : opens);

/** Whether the list stands as it opens: none of what would widen it was asked for. */
const isAsItOpens = (asked, opens) => Object.keys(opens).every((name) => !asked[name]);

/**
 * @param {(ask: Function, asked: object, signal: AbortSignal) => Promise<object>} loader
 * @param {object|(() => object|null)|null} opens the filters that bring what the opening leaves out, `{ state: 'all' }`
 * @returns {typeof loader} whose answer has `meta.hidden`, how many the opening hides, where it found nothing
 */
export function withWhatIsHidden(loader, opens) {
    return async (ask, asked, signal) => {
        const answer = await loader(ask, asked, signal);
        const wider = lead(opens);

        if (!wider || !Array.isArray(answer?.data) || answer.data.length > 0 || !isAsItOpens(asked, wider)) {
            return answer;
        }

        const whole = await loader(ask, { ...asked, ...wider, page: undefined }, signal);

        return { ...answer, meta: { ...answer.meta, hidden: whole.data?.length > 0 ? whole.meta?.total ?? whole.data.length : 0 } };
    };
}
