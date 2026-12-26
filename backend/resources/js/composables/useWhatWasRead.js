/*
 * What is pressed goes out with what was read.
 *
 * A record renews itself behind an open question. Whoever answers it says yes to the record as it stood when they were
 * asked, so its number is taken then, and not when they press. Where it has moved on the server does nothing (409):
 * it is read again, the refusal stays with the question and so does what was typed, and the next press is about what
 * was read last.
 */

/**
 * @param {() => number|undefined} number the `seen` or `lock_version` of the record in view
 * @param {() => unknown} again reads the record anew
 */
export function useWhatWasRead(number, again) {
    let read = null;

    return {
        /** A question about the record is opened now. Gives back the form it is asked in. */
        asked(form = null) {
            read = number();

            return form;
        },
        /** @param {(seen: number) => Promise<unknown>} act sent with the number of what was read */
        async send(act) {
            try {
                return await act(read ?? number());
            } catch (error) {
                if (error.status === 409) {
                    await again();
                    read = number();
                }
                throw error;
            }
        },
    };
}
