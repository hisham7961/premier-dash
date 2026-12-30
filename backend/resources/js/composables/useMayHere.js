/*
 * What a reader may do here is said by the server with its answer. Until that is there, whoever has the right by their role finds the
 * step in its place, not to be pressed yet, so that the page under it stands still when the answer comes. What the server says holds.
 *
 *     const { may, waits } = useMayHere(list.resource, () => list.meta.value?.may?.write, 'workforce.knowledge');
 *
 *     <template v-if="may" #actions><UiButton :disabled="waits">…
 *
 * Without the name of a right the step is everybody's who may open the page.
 */
import { computed } from 'vue';
import { useAuthStore } from '../stores/auth.js';
import { useComing } from './useComing.js';

export function useMayHere(resource, said, right = null) {
    const auth = useAuthStore();
    const waits = useComing(resource);

    return { waits, may: computed(() => (waits.value ? right === null || auth.can(right) : Boolean(said()))) };
}
