/*
 * The legal entities this reader may choose between, for the companies they are looking at.
 *
 * Every page of the center that answers for one entity asks here, so the list is fetched once per
 * selection of companies and the entity chosen on one page is still the one on the next. The
 * choice itself is scope, and is kept with the rest of the scope in `filters`.
 */
import { computed, watch } from 'vue';
import { defineStore } from 'pinia';
import { legal as api } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { companiesBehind, entityToShow } from '../lib/legalEntities.js';
import { useFilterStore } from './filters.js';

export const useLegalEntityStore = defineStore('legalEntities', () => {
    const filters = useFilterStore();
    // Asked again below and not by itself, so that whoever waits for it waits for the right list.
    const directory = useResource((signal) => api.entities({}, signal), { ready: () => false });

    /** The selection of companies the list on hand was asked for, and the list on its way for it. */
    let askedFor = null;
    let coming = null;

    const rows = computed(() => directory.data.value?.data ?? []);

    /** The entity on show, or null while the list is on its way and where there is none. */
    const entity = computed(() => entityToShow(rows.value, filters.entity));

    /** How many the reader may open, whichever companies are chosen at the top of the page. */
    const mayOpen = computed(() => directory.data.value?.meta?.scope?.may_open ?? rows.value.length);

    /** Every company behind it. What somebody may do at one entity takes the permission for all of them. */
    const companies = computed(() => companiesBehind(entity.value));

    const scope = () => [...filters.companies].sort((a, b) => a - b).join(',');

    /** Asks again: a company was linked, an entity was recorded, or the last attempt failed. */
    function load() {
        askedFor = scope();
        coming = directory.load();

        return coming;
    }

    /** Asks once per selection of companies, and drops the last selection's entities first. */
    function ensure() {
        if (askedFor === scope() && directory.state.value !== 'idle') return coming;

        directory.clear();

        return load();
    }

    // A name read out of it stands on pages that asked for it once.
    watch(() => filters.companies, () => { if (askedFor !== null) ensure(); });

    function reset() {
        askedFor = null;
        coming = null;
        directory.clear();
    }

    return { rows, entity, mayOpen, companies, state: directory.state, load, ensure, reset };
});
