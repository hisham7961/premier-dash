/*
 * The legal entities this reader may choose between, for the companies they are looking at.
 *
 * Every page of the center that answers for one entity asks here, so the list is fetched once per
 * selection of companies and the entity chosen on one page is still the one on the next. The
 * choice itself is scope, and is kept with the rest of the scope in `filters`.
 */
import { computed } from 'vue';
import { defineStore } from 'pinia';
import { legal as api } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { entityToShow } from '../lib/legalEntities.js';
import { useFilterStore } from './filters.js';

export const useLegalEntityStore = defineStore('legalEntities', () => {
    const filters = useFilterStore();
    const directory = useResource((signal) => api.entities({}, signal));

    /** The selection of companies the list on hand was asked for, and the list on its way for it. */
    let askedFor = null;
    let coming = null;

    const rows = computed(() => directory.data.value?.data ?? []);

    /** The entity on show, or null while the list is on its way and where there is none. */
    const entity = computed(() => entityToShow(rows.value, filters.entity));

    const scope = () => [...filters.companies].sort((a, b) => a - b).join(',');

    /** Asks again: a company was linked, an entity was recorded, or the last attempt failed. */
    function load() {
        askedFor = scope();
        coming = directory.load();

        return coming;
    }

    /** Asks once per selection of companies, and drops the last selection's entities first. */
    function ensure() {
        if (askedFor === scope()) return coming;

        directory.clear();

        return load();
    }

    function reset() {
        askedFor = null;
        coming = null;
        directory.clear();
    }

    return { rows, entity, state: directory.state, load, ensure, reset };
});
