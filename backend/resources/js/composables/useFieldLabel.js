/*
 * The label of a field, for the control that stands in it.
 *
 * A page ties the two by giving both one id. Where it gave none, the control takes its name from the
 * label here: a screen reader that comes to it would say "edit text" and nothing of what is asked.
 */
import { inject, provide, useId } from 'vue';

const LABEL = Symbol('label of the field');

/** The id the label stands under. `isTied` is said where the page has tied the two itself. */
export function sayFieldLabel(isTied) {
    const id = useId();
    provide(LABEL, isTied ? null : id);

    return id;
}

/** The label that names this control, or nothing where the page has seen to it. */
export const useFieldLabel = () => inject(LABEL, null);
