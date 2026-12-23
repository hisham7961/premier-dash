/*
 * What several forms of the center offer to choose from, each as one field of a form
 * (`lib/formFields.js`). One that needs a list from the server is asked for when the form opens.
 */
import { legal, legalChoices as api } from '../api/endpoints.js';
import { countryOptions, languageOptions } from '../lib/countries.js';
import { formatDate } from '../lib/format.js';
import { holderOptions } from '../lib/holders.js';
import { inLocale } from '../lib/bilingual.js';
import { placeOptions } from '../lib/legalPlaces.js';
import { useI18n } from '../i18n/index.js';

const MOST = 20;

export function useChoices() {
    const { t, locale } = useI18n();
    const named = (row) => inLocale(row, 'name', locale.value);

    return {
        /** A paper kept in this entity's archive. `among` narrows which are offered, as the archive's own filters do. */
        paper: (entity, more = {}, among = {}) => ({
            key: 'legal_document_id',
            type: 'pick',
            label: t('legal.shared.paper'),
            hint: t('legal.shared.paperHint'),
            search: async (words) => (words.length < 2 ? [] : (await api.documents(entity, { ...among, q: words })).data)
                .filter((row) => !row.withheld)
                .slice(0, MOST)
                .map((row) => ({ value: row.id, label: inLocale(row, 'title', locale.value), note: row.issued_on ? formatDate(row.issued_on, locale.value) : null })),
            ...more,
        }),

        /** An accepted version of the law: what a classification or a treaty was read in. */
        acceptedText: (more = {}) => ({
            key: 'legal_source_version_id',
            type: 'pick',
            label: t('legal.shared.acceptedText'),
            hint: t('legal.shared.acceptedTextHint'),
            search: async (words) => (await api.acceptedTexts(words)).data.map((row) => ({ value: row.id, label: named(row), note: row.version_label })),
            ...more,
        }),

        country: (more = {}) => ({ key: 'country_code', type: 'choice', label: t('legal.shared.country'), options: countryOptions(locale.value), ...more }),

        language: (more = {}) => ({ key: 'language', type: 'choice', options: languageOptions(locale.value), ...more }),

        /** A country or a part of one, as the center has them on record. */
        place: async (more = {}) => ({
            key: 'jurisdiction_id',
            type: 'choice',
            label: t('legal.shared.place'),
            // As text: a list of several is chosen from a menu, and a menu gives its values back as text.
            options: placeOptions((await api.places()).data, locale.value).map(({ value, label: name }) => ({ value: String(value), label: name })),
            ...more,
        }),

        authority: async (place, more = {}) => ({
            key: 'authority_id',
            type: 'choice',
            label: t('legal.shared.authority'),
            hint: t('legal.shared.authorityHint'),
            options: (await api.place(place)).data.authorities.map((row) => ({ value: row.id, label: named(row) })),
            ...more,
        }),

        /** Whose record it is: an entity, and which of its companies where it runs several. */
        holder: async () => {
            const options = holderOptions((await legal.entities({})).data);

            return { key: 'holder', type: 'choice', label: t('legal.shared.entity'), options, start: options.length === 1 ? options[0].value : '', required: true, wide: true };
        },
    };
}
