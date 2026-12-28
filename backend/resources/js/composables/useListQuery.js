/*
 * Page, sort and filter state for a list endpoint, kept in the URL.
 *
 * In the URL rather than in memory so a figure can be shared: "look at this page of overdue
 * invoices" should survive being pasted into a message, and the back button should return
 * to the page someone was reading rather than to page 1.
 */

import { computed, reactive, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { adoptQuery } from '../lib/listState.js';
import { useFilterStore } from '../stores/filters.js';

/**
 * @param {object} options
 * @param {object} options.defaults the page's own page size, sort and filters
 * @param {?Function} options.onChange called when any of them moves
 * @param {string[]} options.aside words of the address that belong to somebody else — which row of the register is
 *   open beside it (`useInAddress`) — and are neither adopted as filters nor sent to the endpoint. Without this the
 *   list would send them as filters and write back the one it read when the page opened, long after another row was
 *   chosen. Narrowing or turning the page drops them, because the row that was open is not in the list any more.
 */
export function useListQuery({ defaults = {}, onChange = null, aside = [] } = {}) {
    const route = useRoute();
    const router = useRouter();

    const base = { page: 1, per_page: 25, sort: null, direction: null, ...defaults };

    const adopted = adoptQuery(route.query, base);
    aside.forEach((key) => { delete adopted[key]; });

    const query = reactive({ ...base, ...adopted });

    function push() {
        const next = {};
        Object.entries(query).forEach(([key, value]) => {
            if (value === null || value === undefined || value === '' || value === base[key]) return;
            next[key] = String(value);
        });
        router.replace({ query: next });
    }

    function setPage(page) {
        query.page = page;
        push();
    }

    function setPerPage(perPage) {
        query.per_page = perPage;
        query.page = 1;
        push();
    }

    function setSort({ sort, direction }) {
        query.sort = sort;
        query.direction = direction;
        query.page = 1;
        push();
    }

    function setFilter(key, value) {
        query[key] = value === '' ? null : value;
        query.page = 1;
        push();
    }

    /** Whether anything but the page and the order says which rows are here, and how to let them all in again. */
    const narrows = (key) => !['page', 'per_page', 'sort', 'direction'].includes(key) && !aside.includes(key) && (query[key] ?? '') !== '' && query[key] !== base[key];
    const isNarrowed = computed(() => Object.keys(query).some(narrows));
    function letAll() {
        Object.keys(query).filter(narrows).forEach((key) => { query[key] = base[key] ?? null; });
        setPage(1);
    }

    /** What the API should be called with: nulls dropped. */
    function params(extra = {}) {
        const out = { ...extra };
        Object.entries(query).forEach(([key, value]) => {
            if (value === null || value === undefined || value === '') return;
            out[key] = value;
        });
        return out;
    }

    // The third page of one company's list is no page of another's, and neither is what stood in
    // one of its warehouses.
    const filters = useFilterStore();
    watch(() => filters.companies, () => {
        const itsOwn = Object.keys(query).filter((key) => key.endsWith('_id') && query[key] !== base[key]);
        if (query.page === 1 && itsOwn.length === 0) return;
        itsOwn.forEach((key) => { query[key] = base[key]; });
        setPage(1);
    });

    if (onChange) {
        watch(() => ({ ...query }), onChange, { deep: true });
    }

    return { query, params, setPage, setPerPage, setSort, setFilter, isNarrowed, letAll };
}
