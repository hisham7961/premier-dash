/*
 * One field of an authority's form as the boxes that describe it hold it, and back again.
 *
 * The server keeps a form's fields as one ordered list and takes it whole, so changing a field is
 * sending the list with that field in its place.
 */
import { inLocale } from './bilingual.js';

/** What is known about an entity or a period and is a day. The rest of it is text. */
export const FACTS_THAT_ARE_DAYS = ['period.from', 'period.to', 'entity.formation_date'];
const REGISTRATION = 'registration.';

/** What the boxes open with: the field at `at`, or a new one after the last. */
export function boxesOf(fields, at = null) {
    if (at === null) {
        const last = fields.at(-1);

        return { after: last?.key, section: last?.section, section_ar: last?.section_ar, source: 'answer', type: 'text', required: true };
    }

    const { from, ...field } = fields[at];

    return { ...field, after: fields[at - 1]?.key, [field.source]: from };
}

/** Only an amount can be worked out from the books, and what is on record is of a kind already. */
const typeOf = (source, from, chosen) => ({ figure: 'money', fact: FACTS_THAT_ARE_DAYS.includes(from) ? 'date' : 'text' }[source] ?? chosen);

/** The whole list, with the field that was at `at`, or a new one, where it was asked to stand. */
export function withField(fields, at, { after, figure, fact, ...said }) {
    const from = { figure, fact }[said.source] ?? null;
    const field = {
        key: said.key, label: said.label, label_ar: said.label_ar, section: said.section ?? '', section_ar: said.section_ar ?? '',
        type: typeOf(said.source, from, said.type), source: said.source, from, required: said.required ?? true,
    };
    const others = fields.filter((_, index) => index !== at);
    const place = others.findIndex(({ key }) => key === after) + 1;

    return [...others.slice(0, place), field, ...others.slice(place)];
}

export const withoutField = (fields, at) => fields.filter((_, index) => index !== at);

/**
 * Everything a field can be filled from, or a taxonomy can have a name for, by the key it is stored
 * under: `{ value, label, group }`.
 */
export function namesOf(vocabulary, { t, locale }) {
    const named = (rows, group) => rows.map((row) => ({ value: row.key, label: inLocale(row, 'label', locale), group: group ?? inLocale(row, 'group', locale) }));

    return {
        figures: named(vocabulary.figures),
        facts: [
            ...named(vocabulary.facts, t('legal.filing.forms.onRecord')),
            ...vocabulary.registrations.map((kind) => ({
                value: REGISTRATION + kind.key,
                label: t('legal.filing.forms.registration', { kind: inLocale(kind, 'name', locale) }),
                group: t('legal.filing.forms.registrations'),
            })),
        ],
        answers: named(vocabulary.answers, t('legal.filing.forms.answers')),
    };
}

/**
 * Two boxes for one choice out of a hundred names: what it is a part of, and then which. Whoever sends
 * them sends only the second.
 */
export const twoStepChoice = (names, { key, group, label, when }) => [
    { key: `${key}_of`, type: 'choice', label: group, required: true, options: [...new Set(names.map((one) => one.group))].map((one) => ({ value: one, label: one })), when },
    { key, type: 'choice', label, required: true, options: (values) => names.filter((one) => one.group === values[`${key}_of`]), when },
];
export const groupOf = (names, key) => [...names.figures, ...names.facts, ...names.answers].find(({ value }) => value === key)?.group ?? null;

/** The name of one of them. What nobody lists any more is called by its key. */
export const nameOf = (names, key) => [...names.figures, ...names.facts, ...names.answers].find(({ value }) => value === key)?.label ?? key;
