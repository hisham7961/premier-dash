/*
 * The parts of the Legal & Compliance Center: which are on, and what each needs from outside.
 *
 * Asked for once, by the first page that shows any of it. That a part is off reaches the menu and
 * the pages with who is signed in and with each entity, so that nothing waits for this.
 */
import { computed, markRaw } from 'vue';
import { defineStore } from 'pinia';
import { legalParts as api } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useAuthStore } from './auth.js';
import { useLegalEntityStore } from './legalEntities.js';

export const useLegalPartStore = defineStore('legalParts', () => {
    const list = useResource((signal) => api.all(signal));
    let coming = null;

    const parts = computed(() => list.data.value?.data ?? []);
    const part = (key) => parts.value.find((one) => one.key === key) ?? null;

    const load = () => (coming = list.load());
    const ensure = () => coming ?? load();

    /** Turned one on or off. The menu and the entities say it from then on. */
    async function decide(key, body) {
        list.data.value = await api.decide(key, body);
        await Promise.all([useAuthStore().refresh(), useLegalEntityStore().load()]);
    }

    function reset() {
        coming = null;
        list.clear();
    }

    // A store unwraps what it holds, and `ResourceState` reads the refs of a resource themselves.
    return { parts, part, state: list.state, resource: markRaw(list), load, ensure, decide, reset };
});
