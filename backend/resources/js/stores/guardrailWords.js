/*
 * The words the guardrails are written in, as the server has them.
 *
 * It writes them into the reasons it gives, so a second copy here could only come to say something
 * else. They come in both languages at once, because switching the language does not ask again.
 */
import { defineStore } from 'pinia';
import { guardrails as api } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';

export const useGuardrailWordStore = defineStore('guardrailWords', () => {
    const { data, error, load, clear } = useResource(async (signal) => {
        const answer = await api.vocabulary(signal);

        return { ...answer.data, sentences: answer.meta.sentences };
    });

    let asked = null;

    /** Asked for once, however many parts of a page need it. Fails when it could not be read. */
    function ensure() {
        asked ??= load().then((words) => {
            if (words === null) {
                asked = null;
                throw error.value ?? new Error('The words of the guardrails could not be read.');
            }

            return words;
        });

        return asked;
    }

    function reset() {
        asked = null;
        clear();
    }

    return { data, ensure, reset };
});
