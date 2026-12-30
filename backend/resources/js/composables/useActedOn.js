import { computed, inject, provide } from 'vue';

/*
 * What an act is done to, by its name, so that the window that asks about it can say so.
 *
 *     giveName(() => props.name);            the page of a record, and the head of one that is read beside its list
 *     const actedOn = useActedOn();          whatever asks under them: the nearest name, or null
 */
const NAMED = Symbol('acted.on');

export const giveName = (name) => provide(NAMED, computed(name));
export const useActedOn = () => inject(NAMED, null);
