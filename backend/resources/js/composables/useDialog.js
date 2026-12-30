/*
 * The one form a page has open, by its description: `<LegalDialog :dialog="dialog" />` hands it to
 * `ActForm`, whose props the description is written in.
 *
 * `ask` takes the description, or a function that fetches what the form offers and then returns it.
 * `opening` names the button that is waiting for that. `tell` asks nothing: it says what the reader
 * has to know about something that was done, and they close it themselves.
 *
 * `verdict` is a form whose answer is given to what was read when it was opened. Where that changed
 * meanwhile the server refuses (409): the form is closed, the page is read again by whoever sends, and
 * what was typed stands in the form when it is opened over what is there now.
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
        // The form this comes of closes first, however long it takes to: what is told follows it.
        told = { title, tells: lines };
        if (spec.value === null || spec.value.tells) await showTold();
    }

    let told = null;
    async function showTold() {
        await nextTick();
        if (told !== null) spec.value = told;
        told = null;
    }

    /** What was typed into a verdict that was not taken, by its name. */
    const typed = new Map();

    /**
     * @param {string} name one of the forms of this page
     * @param {(error: Error) => unknown} refused says on the page why it was not taken
     */
    function verdict(name, form, refused) {
        return {
            ...form,
            held: { ...form.held, ...typed.get(name) },
            async send(body) {
                try {
                    const answer = await form.send(body);
                    typed.delete(name);

                    return answer;
                } catch (error) {
                    if (error.status === 409) {
                        typed.set(name, body);
                        close();
                        refused(error);
                    }
                    throw error;
                }
            },
        };
    }

    const close = () => {
        spec.value = null;
        if (told !== null) showTold();
    };
    const done = (answer) => (spec.value?.after ?? after)(answer);

    return { spec, opening, ask, tell, verdict, close, done };
}
