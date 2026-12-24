/*
 * What the parts of the guardians share when something is done: whether this reader may, who could be given
 * it, and where a request that waits is read and decided.
 */
import { computed } from 'vue';
import { legal } from '../api/endpoints.js';
import { useAuthStore } from '../stores/auth.js';
import { useOpenable } from './useOpenable.js';
import { useStrategyApi, useStrategyResource } from './useStrategyView.js';

export function useGuardAct() {
    const auth = useAuthStore();
    const opens = useOpenable();

    return {
        center: useStrategyApi(),
        mayPrepare: computed(() => auth.can('strategy.prepare')),
        mayAdminister: computed(() => auth.can('strategy.administer')),
        /** Where requests are decided, for whoever opens the inbox of approvals. Anybody else is led to the decisions of the center. */
        desk: computed(() => (opens('/legal/inbox') ? legal : null)),
    };
}

/** The people an address names, as the options of a field. Asked for only where somebody can give work away. */
export function usePeople(path, may) {
    const people = useStrategyResource((ask) => ask(path()), { also: path, ready: may });

    return computed(() => (people.data.value?.data ?? []).map(({ id, name }) => ({ value: id, label: name })));
}
