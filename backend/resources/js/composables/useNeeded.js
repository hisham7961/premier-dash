/*
 * What a form still needs, said at each empty box until something stands in it. The sentence at its foot, which names them all,
 * is the form's own.
 *
 *     const { errors, ask } = useNeeded(() => fields.value, values);
 *     if (ask()) return;                          the press, where something is missing
 *     <FormFields :errors="errors" … />
 */
import { ref, watch } from 'vue';
import { keysNeeded } from '../lib/formFields.js';
import { useI18n } from '../i18n/index.js';

let isLed = false;
/** Puts the keyboard into a box that says why it was not taken. One press leads to one box: the first of all the lists of boxes on a page. */
export function leadTo(box) {
    if (!box?.focus || isLed) return;
    isLed = true;
    setTimeout(() => { isLed = false; });
    box.focus();
}

/**
 * @param {() => Array} fields the boxes as they stand now
 * @param {import('vue').Ref<object>} values what they hold
 * @param {import('vue').Ref<object>} [errors] where the reasons stand, for a form that has others beside these
 */
export function useNeeded(fields, values, errors = ref({})) {
    const { t } = useI18n();
    let asked = [];
    const say = () => { errors.value = Object.fromEntries(asked.map((key) => [key, t('legal.compliance.form.needed')])); };

    watch(values, () => {
        if (asked.length === 0) return;
        const lacks = keysNeeded(fields(), values.value);
        const still = asked.filter((key) => lacks.includes(key));
        if (still.length < asked.length) { asked = still; say(); }
    }, { deep: true });

    return {
        errors,
        /** @returns {boolean} whether anything is missing, which is then said */
        ask() { asked = keysNeeded(fields(), values.value); say(); return asked.length > 0; },
        forget() { asked = []; errors.value = {}; },
    };
}
