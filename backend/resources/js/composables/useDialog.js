/*
 * The one form a page has open, by its description: `<LegalDialog :dialog="dialog" />` hands it to
 * `ActForm`, whose props the description is written in.
 *
 * `ask` takes the description, or a function that fetches what the form offers and then returns it.
 * `opening` names the button that is waiting for that. `tell` asks nothing: it says what the reader
 * has to know about something that was done, and they close it themselves.
 */
import { nextTick, ref, shallowRef } from 'vue';
import { refusalsOf } from '../lib/refusals.js';
import { useI18n } from '../i18n/index.js';
import { useUiStore } from '../stores/ui.js';

export function useDialog(after = () => {}) {
    const { t, locale } = useI18n();
    const spec = shallowRef(null);
    const opening = ref(null);

    async function ask(make, name = 'form') {
        if (opening.value !== null) return;
        opening.value = name;

        try {
            spec.value = typeof make === 'function' ? await make() : make;
        } catch (error) {
            useUiStore().toast(refusalsOf(error, t, locale.value)[0], 'danger');
        } finally {
            opening.value = null;
        }
    }

    /** @param {string[]} lines sentences, each on a line of its own */
    async function tell(title, lines) {
        // The form this comes of closes first.
        await nextTick();
        spec.value = { title, tells: lines };
    }

    const close = () => { spec.value = null; };
    const done = (answer) => (spec.value?.after ?? after)(answer);

    return { spec, opening, ask, tell, close, done };
}
