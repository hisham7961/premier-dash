/*
 * What the forms of the compliance pages choose from: people, documents, countries, places and
 * other entries of the same entity.
 *
 * Asked for when a form opens and not kept: somebody may have added the document this form is about
 * a minute ago, in another tab.
 */
import { compliance as api } from '../../../api/endpoints.js';
import { said, together } from '../../../lib/compliance.js';
import { formatDateRange } from '../../../lib/format.js';

const named = (rows, value, key) => rows.map((row) => ({ value: String(row[value]), label: row[key], label_ar: row[`${key}_ar`] ?? row[key] }));

const LISTS = {
    person: (entity, signal) => api.people(entity, signal).then(({ data }) => named(data, 'id', 'name')),
    place: (entity, signal) => api.places(signal).then(({ data }) => data),
    jurisdiction: (entity, signal) => api.jurisdictions(signal).then(({ data }) => named(data, 'id', 'name')),
    // A replaced copy proves nothing about today, so it is not offered.
    document: (entity, signal) => api.documents(entity, signal)
        .then(({ data }) => named(data.filter((one) => one.state === 'active' && !one.superseded_by_id), 'id', 'title')),
    control: (entity, signal) => api.controls(entity, signal).then(({ data }) => named(data, 'id', 'title')),
    duty: (entity, signal) => api.duties(entity, signal).then(({ data }) => data.map((one) => ({
        value: String(one.id), label: forPeriod(one.rule_title, one, 'en'), label_ar: forPeriod(one.rule_title_ar, one, 'ar'),
    }))),
    // A risk this reader may not read the title of is not offered: nobody can choose what they cannot see.
    risk: (entity, signal) => api.risks(entity, signal).then(({ data }) => named(data.filter((one) => !one.masked), 'id', 'title')),
};

/** The same duty falls due every quarter, so its period is part of its name. */
function forPeriod(title, { period_start: from, period_end: to }, locale) {
    return from && to ? together([title, formatDateRange(from, to, locale)], locale) : title;
}

const LIST_OF = {
    person: 'person', place: 'place', places: 'place', jurisdiction: 'jurisdiction', jurisdictions: 'jurisdiction',
    document: 'document', documents: 'document', control: 'control', duty: 'duty', risk: 'risk',
};

/** The list a field chooses from, or null for one that carries its own options. */
function listOf(field) {
    if (field.type === 'record' || field.type === 'records') return `records:${field.record_kind}`;

    return LIST_OF[field.type] ?? null;
}

/** Every list these fields choose from, each asked for once. */
export async function loadChoices(entity, fields, signal) {
    const names = [...new Set(fields.map(listOf).filter(Boolean))];

    const lists = await Promise.all(names.map((name) => {
        const [list, kind] = name.split(':');

        return kind
            ? api.records(entity, { kind, per_page: 200 }, signal).then(({ data }) => named(data, 'id', 'label'))
            : LISTS[list](entity, signal);
    }));

    return Object.fromEntries(names.map((name, index) => [name, lists[index]]));
}

/** What one field offers, in the reader's language. */
export function optionsFor(field, lists, locale) {
    const list = listOf(field);

    return (list ? lists[list] ?? [] : field.options ?? []).map((one) => ({ value: one.value, label: said(one, locale) }));
}
