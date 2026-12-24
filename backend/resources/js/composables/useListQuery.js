/*
 * Page, sort and filter state for a list endpoint, kept in the URL.
 *
 * In the URL rather than in memory so a figure can be shared: "look at this page of overdue
 * invoices" should survive being pasted into a message, and the back button should return
 * to the page someone was reading rather than to page 1.
 */

import { reactive, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { adoptQuery } from '../lib/listState.js';
import { useFilterStore } from '../stores/filters.js';

export function useListQuery({ defaults = {}, onChange = null } = {}) {
    const route = useRoute();
    const router = useRouter();

    const base = { page: 1, per_page: 25, sort: null, direction: null, ...defaults };

    const query = reactive({ ...base, ...adoptQuery(route.query, base) });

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

    return { query, params, setPage, setPerPage, setSort, setFilter };
}
