/*
 * A list about the chosen legal entity, or about every one the reader may open, whose filters live
 * in the address.
 *
 * In the address, so that a link from a colleague opens on the same rows and the back button returns
 * to them. What is true of the whole list, such as how many letters are overdue, stays on screen
 * while a filter brings other rows. Where a page has several lists, each keeps its filters there
 * under its own name.
 */
import { computed, shallowRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { followed, fromTheFirstPage, useEveryEntity, useLegalEntity, useLegalView } from './useLegalScope.js';
import { EVERY } from '../lib/everyCompany.js';
import { withWhatIsHidden } from '../lib/opening.js';

/**
 * @param {(entity: number|'all', params: object, signal: AbortSignal) => Promise<object>} loader
 * @param {string[]} names the filters this list understands
 * @param {Array<'place'|'activity'|'day'|'form'>} follows what the whole center is narrowed to that this list follows
 * @param {object} [more]
 * @param {boolean} [more.several] it can be read over every company at once, as `LegalPage` is told with the same word
 * @param {() => unknown} [more.also] whatever else its answer depends on, such as the filing period
 * @param {string} [more.under] what its filters stand under in the address of a page with several lists
 * @param {object} [more.opens] for a list that opens narrowed: the filters that bring the rest too,
 *        `{ show: 'all' }`. `HiddenByOpening` says then what the opening hides, and leads there
 */
export function useLegalList(loader, names, follows = [], { several = false, also = () => null, under = '', opens = null } = {}) {
    const route = useRoute();
    const router = useRouter();
    const { entityId } = useLegalEntity();
    const over = useEveryEntity();
    const every = computed(() => several && over.every.value);
    const whose = computed(() => (every.value ? EVERY : entityId.value));
    const { view, viewed, forget } = useLegalView(follows, () => every.value);

    const here = route.path;
    const known = [...names, 'page', 'per_page'];
    const called = (name) => (under !== '' && known.includes(name) ? `${under}.${name}` : name);

    // Following a link out of the list changes the address before the list is gone. That is not a
    // new question to ask of it.
    const asked = computed((before) => (route.path !== here && before
        ? before
        : Object.fromEntries(known.filter((name) => route.query[called(name)]).map((name) => [name, String(route.query[called(name)])]))));

    const told = withWhatIsHidden(loader, opens);
    const resource = followed(
        () => whose.value !== null,
        (signal) => told(whose.value, { ...view.value, ...asked.value }, signal),
        [whose, () => JSON.stringify([view.value, asked.value]), also],
    );

    watch(() => JSON.stringify(view.value), () => {
        const query = fromTheFirstPage(route.query);

        if (route.path === here && Object.keys(query).length < Object.keys(route.query).length) router.replace({ path: here, query });
    });

    const meta = shallowRef(null);
    watch(resource.data, (answer) => { if (answer) meta.value = answer.meta; });
    watch(whose, () => { meta.value = null; });

    /** The address with these filters changed. Another filter starts again from the first page. */
    function address(changes, { alone = false } = {}) {
        const kept = alone ? { entity: route.query.entity, per_page: route.query.per_page } : route.query;
        const query = {
            ...kept,
            ...('page' in changes ? {} : { [called('page')]: undefined }),
            ...Object.fromEntries(Object.entries(changes).map(([name, value]) => [called(name), value])),
        };

        return { path: here, query: Object.fromEntries(Object.entries(query).filter(([, value]) => value !== undefined && value !== null && value !== '')) };
    }

    const filters = computed(() => Object.fromEntries(names.map((name) => [name, asked.value[name] ?? ''])));

    const rows = computed(() => resource.data.value?.data ?? []);
    /** How many filters narrow the list, among these or among all of them. */
    const narrowed = (among = null) => (among ?? names).filter((name) => asked.value[name]).length + (among === null ? Object.keys(view.value).length : 0);
    const hidden = computed(() => resource.data.value?.meta?.hidden ?? 0);

    return {
        resource,
        /** There is nothing in it at all, however it is read: no count, no filter and no lens has anything to say, and the page begins here. */
        isFirst: computed(() => resource.data.value !== null && rows.value.length === 0 && narrowed() === 0 && hidden.value === 0 && !asked.value.page),
        /** It is of every company the reader may open: each row names its own, and nothing is counted for all of them. */
        every,
        /** What the whole center is narrowed to, for what else the page asks. */
        view,
        viewed,
        meta,
        filters,
        rows,
        narrowed,
        /** How many the way it opens leaves out, where it finds nothing. */
        hidden,
        showHidden: () => router.replace(address(opens)),
        address,
        set: (changes) => router.replace(address(changes)),
        clear() {
            // What the whole center is narrowed to is not one of several lists' to undo.
            if (under !== '') return router.replace(address(Object.fromEntries(names.map((name) => [name, undefined]))));

            forget();

            return router.replace(address({}, { alone: true }));
        },
    };
}
