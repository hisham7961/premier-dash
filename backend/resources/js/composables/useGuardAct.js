/*
 * What the parts of the guardians share when something is done: whether this reader may, and who could be
 * given it. A request that waits is read and decided on the page of decisions.
 */
import { computed } from 'vue';
import { useAuthStore } from '../stores/auth.js';
import { useStrategyApi, useStrategyResource } from './useStrategyView.js';

export function useGuardAct() {
    const auth = useAuthStore();

    return {
        center: useStrategyApi(),
        mayPrepare: computed(() => auth.can('strategy.prepare')),
        mayAdminister: computed(() => auth.can('strategy.administer')),
    };
}

/** The people an address names, as the options of a field. Asked for only where somebody can give work away. */
export function usePeople(path, may) {
    const people = useStrategyResource((ask) => ask(path()), { also: path, ready: may });

    return computed(() => (people.data.value?.data ?? []).map(({ id, name }) => ({ value: id, label: name })));
}
