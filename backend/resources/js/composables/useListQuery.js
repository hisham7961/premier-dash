/*
 * Page, sort and filter state for a list endpoint, kept in the URL.
 *
 * In the URL rather than in memory so a figure can be shared: "look at this page of overdue
 * invoices" should survive being pasted into a message, and the back button should return
 * to the page someone was reading rather than to page 1.
 */

import { reactive, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';

export function useListQuery({ defaults = {}, onChange = null } = {}) {
    const route = useRoute();
    const router = useRouter();

    const base = { page: 1, per_page: 25, sort: null, direction: null, ...defaults };

    const query = reactive({ ...base, ...coerce(route.query, base) });

    function coerce(source, shape) {
        const out = {};
        Object.keys(shape).forEach((key) => {
            if (!(key in source)) return;
            const value = source[key];
            out[key] = typeof shape[key] === 'number' ? Number(value) || shape[key] : value;
        });
        return out;
    }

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

    if (onChange) {
        watch(() => ({ ...query }), onChange, { deep: true });
    }

    return { query, params, setPage, setPerPage, setSort, setFilter };
}
