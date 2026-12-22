/*
 * Filters kept in the address, so that Back and a link somebody sent open a list as it was.
 *
 * Two lists on one page each keep their own. What a name here does not cover belongs to the other
 * one and is left as it stands.
 */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';

const set = (query) => Object.fromEntries(Object.entries(query).filter(([, value]) => value !== undefined && value !== null && value !== ''));

/** @param {string[]} names the filters this list understands */
export function useAddressFilters(names) {
    const route = useRoute();
    const router = useRouter();
    const here = route.path;

    // Following a link out of the page changes the address before the page is gone. That is not a
    // new question to ask of it.
    const query = computed((before) => (route.path !== here && before ? before : route.query));
    const asked = computed(() => set(Object.fromEntries(names.map((name) => [name, query.value[name] && String(query.value[name])]))));

    const address = (changes) => ({ path: here, query: set({ ...query.value, ...changes }) });

    return {
        /** Only those that are set. */
        asked,
        /** Every one of them, an empty string where it is not set. */
        filters: computed(() => Object.fromEntries(names.map((name) => [name, asked.value[name] ?? '']))),
        address,
        set: (changes) => router.replace(address(changes)),
        clear: () => router.replace(address(Object.fromEntries(names.map((name) => [name, null])))),
    };
}
