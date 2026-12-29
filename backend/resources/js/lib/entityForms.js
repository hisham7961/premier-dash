/*
 * The forms a company's record is written with, made from the list of fields the server keeps.
 *
 * Nothing here knows what a shareholder or a licence is: the server names each kind of record, each
 * field of it and what may be chosen, in both languages, and refuses what does not fit. So a field
 * added there appears on every form by itself.
 */
import { calledApart } from './bilingual.js';
import { countryOptions } from './countries.js';
import { placeName } from './legalPlaces.js';
import { inLanguage } from './legalRisk.js';

const nameOf = (row, locale) => inLanguage(locale, row?.name, row?.name_ar);

/** What a box asks for, by the server's word for it. */
const BOXES = {
    amount: 'number', date: 'date', day: 'number', long_text: 'long', percentage: 'percent', whole: 'number', yes_no: 'yes_no',
};

const byName = (locale) => (a, b) => a.label.localeCompare(b.label, locale);

export function monthOptions(locale) {
    const name = new Intl.DateTimeFormat(locale === 'ar' ? 'ar-EG' : 'en-GB', { month: 'long', timeZone: 'UTC' });

    return Array.from({ length: 12 }, (_, month) => ({ value: String(month + 1), label: name.format(new Date(Date.UTC(2024, month, 1))) }));
}

/** Every currency by name, those named in `first` before the rest. */
export function currencyOptions(locale, first = []) {
    const names = new Intl.DisplayNames([locale], { type: 'currency' });
    const one = (code) => ({ value: code, label: `${names.of(code)} (${code})` });
    const known = [...new Set(first.filter(Boolean))];

    return [...known.map(one), ...Intl.supportedValuesOf('currency').filter((code) => !known.includes(code)).map(one).sort(byName(locale))];
}

/** Places by the code a record names them with. */
const placesByCode = (places, locale) => (places ?? [])
    .map((place) => ({ value: place.code, label: placeName(place, locale) })).sort(byName(locale));

const saysOneCountry = ({ where }) => where === 'in_one_country';

/** What is asked only once another answer calls for it: which country, where it is said of one. */
const CALLED_FOR = {
    has_none: {
        country: { required: true, when: saysOneCountry },
        jurisdiction_code: { when: (values) => saysOneCountry(values) && Boolean(values.country), within: 'country' },
    },
};

/**
 * The boxes for one kind of record, as `lib/formFields.js` describes them.
 *
 * A reference nobody could type, such as the version of a rule, has no box. What it holds is kept by
 * `kept()` when the rest of the record is changed.
 *
 * @param {{fields: Array<object>}} kind a row of `/legal/fact-keys`
 * @param {{locale: string, places?: object[], entities?: object[], people?: object[], currencies?: string[]}} known
 */
export function boxesFor(kind, { locale, places, entities, people, currencies }) {
    return kind.fields.flatMap((field) => {
        const { within, ...called } = CALLED_FOR[kind.key]?.[field.key] ?? {};
        const box = { key: field.key, label: nameOf(field, locale), required: field.required, ...called };

        switch (field.type) {
            case 'choice': return [{ ...box, type: 'choice', options: field.choices.map((one) => ({ value: one.key, label: nameOf(one, locale) })) }];
            case 'country': return [{ ...box, type: 'choice', options: countryOptions(locale) }];
            case 'currency': return [{ ...box, type: 'choice', options: currencyOptions(locale, currencies) }];
            case 'jurisdiction': return [{
                ...box, type: 'choice',
                options: within ? (values) => placesByCode((places ?? []).filter((place) => place.country_code === values[within]), locale) : placesByCode(places, locale),
            }];
            case 'month': return [{ ...box, type: 'choice', options: monthOptions(locale) }];
            case 'entity': return [{
                ...box, type: 'choice', when: (values) => values.is_entity === undefined || values.is_entity === 'yes',
                options: (entities ?? []).map((one) => ({ value: String(one.id), label: nameOf(one, locale) })),
            }];
            case 'user': return (people ?? []).length === 0 ? [] : [{
                ...box, type: 'choice', options: people.map((one) => ({ value: String(one.id), label: calledApart(one) })),
            }];
            case 'rule_version': return [];
            default: return [{ ...box, type: BOXES[field.type] ?? 'text' }];
        }
    });
}

/** Of what a record holds, the part no box shows. A change that left it out would take it away. */
export function kept(kind, boxes, held) {
    const shown = new Set(boxes.map(({ key }) => key));

    return Object.fromEntries(kind.fields.map(({ key }) => key)
        .filter((key) => !shown.has(key) && held?.[key] !== undefined && held[key] !== null)
        .map((key) => [key, held[key]]));
}

/** What a record holds, as its boxes open: a menu gives its values back as text, and is asked in it. */
export const opened = (boxes, held) => Object.fromEntries(boxes.flatMap(({ key, type }) => (type === 'both' ? [key, `${key}_ar`] : [key])
    .filter((name) => held?.[name] !== null && held?.[name] !== undefined)
    .map((name) => [name, type === 'choice' ? String(held[name]) : held[name]])));

/** References are chosen from a menu, which gives its values back as text. */
const REFERENCES = ['holder_entity_id', 'user_id', 'evidence_document_id', 'caused_by_act_id', 'jurisdiction_id', 'authority_id', 'warehouse_id', 'company_id'];

const numbered = (body) => Object.fromEntries(Object.entries(body).map(([key, value]) => [
    key, REFERENCES.includes(key) && value !== null && value !== '' ? Number(value) : value,
]));

/** What a form gave, as the body of a fact: its own fields in `value`, and what stands behind it. */
export function factBody(kind, sent, more = {}) {
    const own = new Set(kind.fields.map(({ key }) => key));
    const body = numbered(sent);
    const value = Object.fromEntries(Object.entries({ ...more, ...body }).filter(([key, held]) => own.has(key) && held !== null));

    return { fact_key: kind.key, value, ...Object.fromEntries(Object.entries(body).filter(([key]) => !own.has(key))) };
}

export const plainBody = numbered;

/**
 * Whether what is being entered is a change or the mending of a mistake, and what each then asks.
 *
 * "It changed" keeps the earlier record for the days it held. "It was written down wrong" says it
 * never held, and has to say why.
 *
 * These boxes stand among the record's own, so `how_differs` and `held_since` are names no record
 * uses: a market has a day of its own called `since`.
 */
export function howItDiffers({ t, date, held }) {
    return [
        {
            key: 'how_differs', type: 'choice', label: t('legal.record.how.label'), required: true, wide: true, cards: true, start: 'changed',
            options: [['changed', 'legal.folder.howChanged'], ['wrong', 'legal.folder.howWrong']].map(([value, body]) => ({ value, label: t(`legal.record.how.${value}`), body: t(body) })),
        },
        { key: date, type: 'date', label: t('legal.record.changedOn'), required: true, when: ({ how_differs: how }) => how === 'changed' },
        { key: 'held_since', as: date, type: 'date', label: t('legal.record.trueFrom'), start: held ?? '', required: true, when: ({ how_differs: how }) => how === 'wrong' },
        { key: 'reason', type: 'text', label: t('legal.record.whyWrong'), required: true, wide: true, when: ({ how_differs: how }) => how === 'wrong' },
    ];
}

/** The answers of `howItDiffers()` as the server reads them. */
export function asChange({ how_differs: how, held_since: since, reason, ...sent }, date) {
    return how === 'wrong' ? { ...sent, [date]: since, correction: true, reason } : sent;
}
