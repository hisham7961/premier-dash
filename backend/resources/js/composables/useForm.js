/*
 * One form: what its boxes hold, sending them, and why each was not taken.
 *
 * A reason that names a box is said under it, what is still needed as well, and everything else at the foot of the form. What was
 * typed stays on screen when the server refuses. `ActForm` draws it in a dialog and `PlainForm` on
 * the page.
 */
import { ref } from 'vue';
import { formatList } from '../lib/format.js';
import { inLocale } from '../lib/bilingual.js';
import { notChosen, openWith, sendable, shownFields, stillNeeded } from '../lib/formFields.js';
import { refusedFields } from '../lib/refusals.js';
import { useAct } from './useAct.js';
import { useI18n } from '../i18n/index.js';
import { useNeeded } from './useNeeded.js';
import { useUiStore } from '../stores/ui.js';

/** What stands in the boxes, one line for each thing, a row by what it holds and not by its place. An empty box or row holds nothing. */
const written = (value, at = '') => {
    if (value === null || value === undefined || value === '' || typeof value === 'symbol') return [];
    if (Array.isArray(value)) return value.flatMap((one) => written(one, `${at}[]`));
    if (Object.getPrototypeOf(value) === Object.prototype) return Object.entries(value).flatMap(([key, one]) => written(one, `${at}.${key}`));

    return [`${at} ${typeof value === 'object' ? value.name ?? '' : value}`];
};

/** How often each of them stands there. */
const counted = (values) => written(values).reduce((times, one) => times.set(one, (times.get(one) ?? 0) + 1), new Map());

/** @param {{fields: Array, held: object, send: Function, said: string|Function|null}} form a component's props */
export function useForm(form) {
    const { t, locale } = useI18n();
    const { busy, refusals, error, run, forget } = useAct();
    const values = ref({});
    const errors = ref({});
    let opened = '{}', stood = new Map();
    const needed = useNeeded(() => form.fields, values, errors);

    function open() {
        forget();
        needed.forget();
        values.value = openWith(form.fields, form.held);
        opened = JSON.stringify(values.value);
        stood = counted(values.value);
    }

    /** @returns {Promise<{answer: unknown}|null>} null when it was not done */
    async function submit() {
        needed.forget();
        const lacks = [['needed', stillNeeded(form.fields, values.value, t('legal.frame.inEnglish'))], ['unchosen', notChosen(form.fields, values.value)]].filter(([, labels]) => labels.length > 0);

        if (lacks.length > 0) {
            needed.ask();
            refusals.value = lacks.map(([why, labels]) => t(`legal.form.${why}`, { fields: formatList(labels, locale.value) }));

            return null;
        }

        let answer = null;
        const done = await run(async () => { answer = await form.send(sendable(form.fields, values.value, form.held)); });

        if (!done) {
            const said = refusedFields(error.value, shownFields(form.fields, values.value), locale.value);
            errors.value = said.fields;
            if (Object.keys(said.fields).length > 0) refusals.value = said.rest;

            return null;
        }

        // A change that waits for somebody else has not happened, so it is never called saved.
        const waits = answer?.meta?.waits;
        if (waits) useUiStore().toast(inLocale(waits, 'text', locale.value), 'info');
        else {
            // A form that has a second one behind it says nothing yet: `said` is then asked with the answer.
            const said = typeof form.said === 'function' ? form.said(answer) : form.said;
            if (said) useUiStore().toast(said, 'success');
        }

        return { answer };
    }

    /** The boxes are no longer as they were opened. */
    const changed = () => JSON.stringify(values.value) !== opened;
    /** Somebody filled something in that would be lost. A window asks for this alone: what was taken out in it, or a row still empty, is as it was once it closes. */
    const wrote = () => [...counted(values.value)].some(([one, times]) => times > (stood.get(one) ?? 0));

    return { values, errors, busy, refusals, changed, wrote, open, submit };
}
