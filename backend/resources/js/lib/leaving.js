/*
 * Whether somebody may go from what they have written. The question stands on a sheet of ours (`LeaveSheet`), and whoever
 * wants to go waits for the answer.
 */
import { shallowRef } from 'vue';

/** `{ from, answer, said }` while it is asked: what is left behind by its name, and where the answer goes. */
export const leaving = shallowRef(null);

/**
 * @param {string|null} from the page or the dialog that holds what was written
 * @returns {Promise<boolean>} whether to go. Asked twice at once, it is one question.
 */
export function askToLeave(from = null) {
    if (leaving.value) return leaving.value.said;

    let answer;
    const said = new Promise((resolve) => { answer = resolve; });
    leaving.value = { from, said, answer: (goes) => { leaving.value = null; answer(goes); } };

    return said;
}
