/*
 * The lists a page about papers or letters chooses from, and the names the server gives them.
 *
 * Asked once, by whichever page needs one first. The labels come in both languages with the lists,
 * so a kind added on the server has its name here without a second copy of it to forget.
 */
import { defineStore } from 'pinia';
import { legal as api } from '../api/endpoints.js';
import { useResource } from '../composables/useResource.js';
import { useI18n } from '../i18n/index.js';

export const useLegalVocabulary = defineStore('legalVocabulary', () => {
    const { locale } = useI18n();

    const lists = {
        documents: useResource((signal) => api.documentVocabulary(signal)),
        letters: useResource((signal) => api.letterVocabulary(signal)),
        authorities: useResource((signal) => api.authorities(signal)),
        places: useResource((signal) => api.jurisdictions(signal)),
    };

    /** Ask for the lists a page needs, unless they are here or on their way. */
    function ensure(...names) {
        names.filter((name) => !['ready', 'loading'].includes(lists[name].state.value)).forEach((name) => lists[name].load());
    }

    const read = (name) => lists[name].data.value?.data ?? null;

    /** The name of one entry: `label('documents', 'category_labels', 'contract')`. Empty until the list is here. */
    const label = (name, family, key) => read(name)?.[family]?.[key]?.[locale.value] ?? '';

    /** A list as the options of a menu. */
    const options = (name, list, family) => (read(name)?.[list] ?? []).map((key) => ({ value: key, label: label(name, family, key) }));

    /** Pinia cannot put a store written this way back by itself, and sign-out asks every store to. */
    function reset() {
        Object.values(lists).forEach((list) => list.clear());
    }

    return { ensure, read, label, options, reset };
});
