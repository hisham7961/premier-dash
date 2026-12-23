/*
 * What several forms of the center offer to choose from, each as one field of a form
 * (`lib/formFields.js`). One that needs a list from the server is asked for when the form opens.
 */
import { legal, legalChoices as api } from '../api/endpoints.js';
import { countryOptions, languageOptions } from '../lib/countries.js';
import { formatDate, formatDateRange } from '../lib/format.js';
import { holderOptions } from '../lib/holders.js';
import { inLocale, saidIn } from '../lib/bilingual.js';
import { placeOptions } from '../lib/legalPlaces.js';
import { useI18n } from '../i18n/index.js';

const MOST = 20;

export function useChoices() {
    const { t, locale } = useI18n();
    const named = (row) => inLocale(row, 'name', locale.value);
    const dayOf = (on) => (on ? formatDate(on, locale.value) : null);

    /** A paper kept in this entity's archive. `among` narrows which are offered, as the archive's own filters do. */
    const paper = (entity, more = {}, among = {}) => ({
        key: 'legal_document_id',
        type: 'pick',
        label: t('legal.shared.paper'),
        hint: t('legal.shared.paperHint'),
        search: async (words) => (words.length < 2 ? [] : (await api.documents(entity, { ...among, q: words })).data)
            .filter((row) => !row.withheld)
            .slice(0, MOST)
            .map((row) => ({ value: row.id, label: inLocale(row, 'title', locale.value), note: dayOf(row.issued_on) })),
        ...more,
    });

    /** A letter on record with this entity. One whose words this reader may not see is not offered. */
    const letter = (entity, more = {}) => ({
        key: 'correspondence_id',
        type: 'pick',
        label: t('legal.shared.letter'),
        hint: t('legal.shared.letterHint'),
        search: async (words) => (words.length < 2 ? [] : (await api.letters(entity, { q: words, per_page: MOST })).data)
            .filter((row) => !row.withheld && !row.masked)
            .map((row) => ({ value: row.id, label: inLocale(row, 'subject', locale.value), note: dayOf(row.issued_on ?? row.received_on) })),
        ...more,
    });

    return {
        paper,
        letter,

        /**
         * The paper behind an act: one in the archive, a letter, or one that is not on file here yet and goes by its
         * name. `kept_as` only says which of them is asked for and is no part of the request.
         */
        proof(entity, { kinds = ['document', 'letter', 'named'], label = t('legal.shared.proof.paper'), when = () => true } = {}) {
            const is = (kind) => (said) => when(said) && said.kept_as === kind;

            return [
                { key: 'kept_as', type: 'choice', label: t('legal.shared.proof.where'), options: kinds.map((kind) => ({ value: kind, label: t(`legal.shared.proof.kept.${kind}`) })), start: kinds[0], required: true, wide: true, when },
                paper(entity, { key: 'document_id', label, hint: t('legal.shared.proof.search'), required: true, when: is('document') }),
                letter(entity, { required: true, when: is('letter') }),
                ...(kinds.includes('named') ? [{ key: 'paper', type: 'text', label: t('legal.shared.proof.name'), hint: t('legal.shared.proof.nameHint'), required: true, wide: true, when: is('named') }] : []),
            ];
        },

        /** A duty of this entity, by what it is called. The same one falls due again and again, so each says for when. */
        duty: (entity, more = {}) => ({
            key: 'legal_obligation_id',
            type: 'pick',
            label: t('legal.shared.duty'),
            hint: t('legal.shared.dutyHint'),
            search: async (words) => (words.length < 2 ? [] : (await api.duties(entity, { q: words, per_page: MOST })).data)
                .map((row) => ({ value: row.id, label: saidIn(row.title, locale.value), note: row.period_start && row.period_end ? formatDateRange(row.period_start, row.period_end, locale.value) : dayOf(row.due_on) })),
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

        /** Every place on record, for a form that names more than one and is to ask for them once. */
        places: async () => (await api.places()).data,

        /** A country or a part of one, as the center has them on record. `among` are those to choose from, where they are at hand. */
        place: async ({ among = null, ...more } = {}) => ({
            key: 'jurisdiction_id',
            type: 'choice',
            label: t('legal.shared.place'),
            // As text: a list of several is chosen from a menu, and a menu gives its values back as text.
            options: placeOptions(among ?? (await api.places()).data, locale.value).map(({ value, label: name }) => ({ value: String(value), label: name })),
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
