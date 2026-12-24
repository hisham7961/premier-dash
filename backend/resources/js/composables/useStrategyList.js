/*
 * A list of the center whose filters and page stand in the address, so that a link opens on the same
 * rows and the way back returns to them. Whom it is about and what the frame narrows by come with it.
 *
 *     const list = useStrategyList((ask, params) => ask('/parties', params), ['state', 'q']);
 *     <DataTable :rows="list.rows.value" … />
 *     <TablePager :meta="list.meta.value" @page="(page) => list.set({ page })" @per-page="(size) => list.set({ per_page: size })" />
 */
import { computed, shallowRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useStrategyResource, useStrategyView } from './useStrategyView.js';
import { withWhatIsHidden } from '../lib/opening.js';

/**
 * @param {(ask: Function, params: object, signal: AbortSignal) => Promise<object>} loader
 * @param {string[]} names the filters of the list itself. None may be called as one of the frame
 * @param {object} [more]
 * @param {() => unknown} [more.also] whatever else its answer depends on
 * @param {string} [more.under] what its filters stand under in the address of a page with several lists
 * @param {string} [more.of] as `useStrategyView` has it
 * @param {object|(() => object|null)} [more.opens] for a list that opens narrowed: the filters that bring the
 *        rest too, `{ state: 'all' }`. `NothingHere` says then what the opening hides, and leads there
 */
export function useStrategyList(loader, names = [], { also = () => null, under = '', of = null, opens = null } = {}) {
    const route = useRoute();
    const router = useRouter();
    const { scope } = useStrategyView(of);
    const here = route.path;
    const known = [...names, 'page', 'per_page'];
    const called = (name) => (under === '' ? name : `${under}.${name}`);

    // Following a link out of the list changes the address before the list is gone, and is no new question.
    const asked = computed((before) => (route.path !== here && before
        ? before
        : Object.fromEntries(known.filter((name) => route.query[called(name)]).map((name) => [name, String(route.query[called(name)])]))));

    const told = withWhatIsHidden(loader, opens);
    const resource = useStrategyResource((ask, signal) => told(ask, asked.value, signal), { also: () => [asked.value, also()], of });

    /** What is true of the whole list stays on screen while a filter brings other rows, and goes with its company. */
    const meta = shallowRef(null);
    watch(resource.data, (answer) => { if (answer) meta.value = answer.meta ?? null; });
    watch(() => JSON.stringify(scope.value), () => { meta.value = null; });

    /** The address with these filters changed. Another filter begins again at the first page. */
    function address(changes) {
        const query = {
            ...route.query,
            ...('page' in changes ? {} : { [called('page')]: undefined }),
            ...Object.fromEntries(Object.entries(changes).map(([name, value]) => [called(name), value])),
        };

        return { path: here, query: Object.fromEntries(Object.entries(query).filter(([, value]) => value !== undefined && value !== null && value !== '').map(([name, value]) => [name, String(value)])) };
    }

    return {
        resource,
        meta,
        rows: computed(() => resource.data.value?.data ?? []),
        filters: computed(() => Object.fromEntries(names.map((name) => [name, asked.value[name] ?? '']))),
        /** One of the list's own filters leaves something out. */
        isNarrowed: computed(() => names.some((name) => asked.value[name])),
        /** How many the way it opens leaves out, where it finds nothing. */
        hidden: computed(() => resource.data.value?.meta?.hidden ?? 0),
        showHidden: () => router.replace(address(typeof opens === 'function' ? opens() : opens)),
        address,
        set: (changes) => router.replace(address(changes)),
        clear: () => router.replace(address(Object.fromEntries(names.map((name) => [name, undefined])))),
    };
}
