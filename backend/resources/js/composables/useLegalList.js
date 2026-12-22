/*
 * A list about the chosen legal entity whose filters live in the address.
 *
 * In the address, so that a link from a colleague opens on the same rows and the back button returns
 * to them. What is true of the whole list, such as how many letters are overdue, stays on screen
 * while a filter brings other rows.
 */
import { computed, shallowRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useEntityResource, useLegalEntity } from './useLegalScope.js';

/**
 * @param {(entity: number, params: object, signal: AbortSignal) => Promise<object>} loader
 * @param {string[]} names the filters this list understands
 */
export function useLegalList(loader, names) {
    const route = useRoute();
    const router = useRouter();
    const { entityId } = useLegalEntity();

    const here = route.path;
    const known = [...names, 'page', 'per_page'];

    // Following a link out of the list changes the address before the list is gone. That is not a
    // new question to ask of it.
    const asked = computed((before) => (route.path !== here && before
        ? before
        : Object.fromEntries(known.filter((name) => route.query[name]).map((name) => [name, String(route.query[name])]))));

    const resource = useEntityResource(
        (entity, signal) => loader(entity, asked.value, signal),
        () => JSON.stringify(asked.value),
    );

    const meta = shallowRef(null);
    watch(resource.data, (answer) => { if (answer) meta.value = answer.meta; });
    watch(entityId, () => { meta.value = null; });

    /** The address with these filters changed. Another filter starts again from the first page. */
    function address(changes, { alone = false } = {}) {
        const kept = alone ? { entity: route.query.entity, per_page: route.query.per_page } : route.query;
        const query = { ...kept, ...('page' in changes ? {} : { page: undefined }), ...changes };

        return { path: here, query: Object.fromEntries(Object.entries(query).filter(([, value]) => value !== undefined && value !== null && value !== '')) };
    }

    const filters = computed(() => Object.fromEntries(names.map((name) => [name, asked.value[name] ?? ''])));

    return {
        resource,
        meta,
        filters,
        rows: computed(() => resource.data.value?.data ?? []),
        /** How many filters narrow the list, among these or among all of them. */
        narrowed: (among = names) => among.filter((name) => asked.value[name]).length,
        address,
        set: (changes) => router.replace(address(changes)),
        clear: () => router.replace(address({}, { alone: true })),
    };
}
