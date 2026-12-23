/*
 * The countries, their parts and the activities the Legal & Compliance Center can be narrowed to.
 *
 * Only what there is to choose from, asked for once per selection of companies, because the places
 * the reader's own entities have something in come first. What was chosen is scope, and is kept
 * with the rest of the scope in `filters`.
 */
import { computed } from 'vue';
import { defineStore } from 'pinia';
import { legalChoices as api } from '../api/endpoints.js';
import { useAuthStore } from './auth.js';
import { useResource } from '../composables/useResource.js';
import { useFilterStore } from './filters.js';

export const useLegalPlaceStore = defineStore('legalPlaces', () => {
    const filters = useFilterStore();
    const list = useResource((signal) => api.view(signal));

    let askedFor = null;
    let coming = null;

    const places = computed(() => list.data.value?.data.places ?? []);
    const activities = computed(() => list.data.value?.data.activities ?? []);
    /** The legal forms of the companies the reader may open, as they were written down. */
    const forms = computed(() => list.data.value?.data.forms ?? []);
    const byId = computed(() => new Map(places.value.map((place) => [place.id, place])));

    const scope = () => [...filters.companies].sort((a, b) => a - b).join(',');

    async function load() {
        // Somebody from outside reads one entity, and is given no list of places to narrow it by.
        if (useAuthStore().isFromOutside) return;

        askedFor = scope();
        coming = list.load();
        await coming;

        // A place taken off the register, an activity off the list or a form no company has is no longer a choice.
        if (list.state.value !== 'ready') return;
        if (filters.jurisdiction !== null && !byId.value.has(filters.jurisdiction)) filters.setLegalView({ jurisdiction: null });
        if (filters.activity !== null && !activities.value.some(({ code }) => code === filters.activity)) filters.setLegalView({ activity: null });
        if (filters.legalForm !== null && !forms.value.includes(filters.legalForm)) filters.setLegalView({ legalForm: null });
    }

    /** Asks once per selection of companies. The names on hand stay while the next ones come. */
    const ensure = () => (askedFor === scope() ? coming : load());

    const place = (id) => byId.value.get(id) ?? null;

    /** The country a place is in, which for a country is itself. */
    function countryOf(id) {
        let at = place(id);
        while (at !== null && at.level !== 'country' && place(at.parent_id) !== null) at = place(at.parent_id);

        return at;
    }

    /** A place and everything inside it, by id: what the server makes of a chosen country too. */
    function within(id) {
        const found = new Set([id]);
        let grew = true;
        while (grew) {
            const more = places.value.filter((one) => !found.has(one.id) && found.has(one.parent_id));
            more.forEach((one) => found.add(one.id));
            grew = more.length > 0;
        }

        return found;
    }

    function reset() {
        askedFor = null;
        coming = null;
        list.clear();
    }

    return { places, activities, forms, state: list.state, load, ensure, place, countryOf, within, reset };
});
