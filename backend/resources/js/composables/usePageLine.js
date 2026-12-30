/*
 * The one line under a page's name, said by whoever has something to say in it.
 *
 * What the page is for, whose books stand behind the company chosen, and what a choice leaves out were three lines over
 * the first figure. `LegalPage` keeps the line, and a choice in the command bar puts its sentence into it: what holds
 * only now stands under the name, and what the page is for goes behind its mark (`PageHeader`).
 */
import { computed, inject, onBeforeUnmount, provide, reactive, watch } from 'vue';

const LINE = Symbol('page line');

/**
 * @param {() => Array<?string>} own what the page says of itself
 * @returns what holds now, for the line under the name, and what usually holds, for the mark of the page
 */
export function keepPageLine(own) {
    const others = reactive({});
    provide(LINE, others);

    const said = (last) => Object.values(others).filter((one) => one.last === last).map((one) => one.text);

    return { now: computed(() => said(false).filter(Boolean)), usual: computed(() => [...own(), ...said(true)].filter(Boolean)) };
}

/**
 * @param {string} name who says it
 * @param {import('vue').Ref<?string>} sentence
 * @param {object} [more]
 * @param {() => boolean} [more.last] it is what usually holds, and can wait behind what the page says of itself
 * @returns {boolean} whether there is a line, or the choice has to say it itself
 */
export function usePageLine(name, sentence, { last = () => false } = {}) {
    const line = inject(LINE, null);
    if (line === null) return false;

    watch([sentence, last], ([text, isLast]) => { line[name] = { text, last: isLast }; }, { immediate: true });
    onBeforeUnmount(() => { delete line[name]; });

    return true;
}
