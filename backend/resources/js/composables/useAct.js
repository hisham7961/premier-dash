/*
 * One thing a person does on a page: whether it is under way, and why it was not done.
 */
import { ref } from 'vue';
import { refusalsOf } from '../lib/refusals.js';
import { useI18n } from '../i18n/index.js';

export function useAct() {
    const { t, locale } = useI18n();
    const busy = ref(false);
    /** Sentences for the person who tried. `error` is the answer they came from. */
    const refusals = ref([]);
    const error = ref(null);

    function forget() {
        refusals.value = [];
        error.value = null;
    }

    /** Run it once, however often the button is pressed. True when it was done. */
    async function run(act) {
        if (busy.value) return false;
        busy.value = true;
        forget();

        try {
            await act();

            return true;
        } catch (cause) {
            error.value = cause;
            refusals.value = refusalsOf(cause, t, locale.value);

            return false;
        } finally {
            busy.value = false;
        }
    }

    return { busy, refusals, error, run, forget };
}
