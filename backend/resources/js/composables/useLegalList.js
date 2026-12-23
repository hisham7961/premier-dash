/*
 * A list about the chosen legal entity, or about every one the reader may open, whose filters live
 * in the address.
 *
 * In the address, so that a link from a colleague opens on the same rows and the back button returns
 * to them. What is true of the whole list, such as how many letters are overdue, stays on screen
 * while a filter brings other rows.
 */
import { computed, shallowRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { followed, useEveryEntity, useLegalEntity, useLegalView } from './useLegalScope.js';
import { EVERY } from '../lib/everyCompany.js';

/**
 * @param {(entity: number|'all', params: object, signal: AbortSignal) => Promise<object>} loader
 * @param {string[]} names the filters this list understands
 * @param {Array<'place'|'activity'|'day'|'form'>} follows what the whole center is narrowed to that this list follows
 * @param {object} [more]
 * @param {boolean} [more.several] it can be read over every company at once, as `LegalPage` is told with the same word
 * @param {() => unknown} [more.also] whatever else its answer depends on, such as the filing period
 */
export function useLegalList(loader, names, follows = [], { several = false, also = () => null } = {}) {
    const route = useRoute();
    const router = useRouter();
    const { entityId } = useLegalEntity();
    const over = useEveryEntity();
    const every = computed(() => several && over.every.value);
    const whose = computed(() => (every.value ? EVERY : entityId.value));
    const { view, viewed, forget } = useLegalView(follows, () => every.value);

    const here = route.path;
    const known = [...names, 'page', 'per_page'];

    // Following a link out of the list changes the address before the list is gone. That is not a
    // new question to ask of it.
    const asked = computed((before) => (route.path !== here && before
        ? before
        : Object.fromEntries(known.filter((name) => route.query[name]).map((name) => [name, String(route.query[name])]))));

    const resource = followed(
        () => whose.value !== null,
        (signal) => loader(whose.value, { ...view.value, ...asked.value }, signal),
        [whose, () => JSON.stringify([view.value, asked.value]), also],
    );

    // The third page of one country's letters is no page of another's.
    watch(() => JSON.stringify(view.value), () => { if (route.path === here && route.query.page) router.replace(address({})); });

    const meta = shallowRef(null);
    watch(resource.data, (answer) => { if (answer) meta.value = answer.meta; });
    watch(whose, () => { meta.value = null; });

    /** The address with these filters changed. Another filter starts again from the first page. */
    function address(changes, { alone = false } = {}) {
        const kept = alone ? { entity: route.query.entity, per_page: route.query.per_page } : route.query;
        const query = { ...kept, ...('page' in changes ? {} : { page: undefined }), ...changes };

        return { path: here, query: Object.fromEntries(Object.entries(query).filter(([, value]) => value !== undefined && value !== null && value !== '')) };
    }

    const filters = computed(() => Object.fromEntries(names.map((name) => [name, asked.value[name] ?? ''])));

    return {
        resource,
        /** It is of every company the reader may open: each row names its own, and nothing is counted for all of them. */
        every,
        /** What the whole center is narrowed to, for what else the page asks. */
        view,
        viewed,
        meta,
        filters,
        rows: computed(() => resource.data.value?.data ?? []),
        /** How many filters narrow the list, among these or among all of them. */
        narrowed: (among = null) => (among ?? names).filter((name) => asked.value[name]).length + (among === null ? Object.keys(view.value).length : 0),
        address,
        set: (changes) => router.replace(address(changes)),
        clear() {
            forget();

            return router.replace(address({}, { alone: true }));
        },
    };
}
