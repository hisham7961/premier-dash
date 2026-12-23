/*
 * What the forms of the compliance pages choose from: people, documents, countries, places and
 * other entries of the same entity.
 *
 * Asked for when a form opens and not kept: somebody may have added the document this form is about
 * a minute ago, in another tab.
 */
import { compliance as api, legalWork } from '../../../api/endpoints.js';
import { calledApart, saidIn } from '../../../lib/bilingual.js';
import { entryChoice, forPeriod, said } from '../../../lib/compliance.js';

const named = (rows, value, key) => rows.map((row) => ({ value: String(row[value]), label: row[key], label_ar: row[`${key}_ar`] ?? row[key] }));

const LISTS = {
    person: (entity, signal, area) => legalWork.holders({ kind: 'compliance_review', entity, ...(area ? { area } : {}) }, signal)
        .then(({ data }) => data.map((person) => ({ value: String(person.id), label: calledApart(person) }))),
    place: (entity, signal) => api.places(signal).then(({ data }) => data),
    jurisdiction: (entity, signal) => api.jurisdictions(signal).then(({ data }) => named(data, 'id', 'name')),
    // A replaced copy proves nothing about today, so it is not offered.
    document: (entity, signal) => api.documents(entity, signal)
        .then(({ data }) => named(data.filter((one) => one.state === 'active' && !one.superseded_by_id), 'id', 'title')),
    control: (entity, signal) => api.controls(entity, signal).then(({ data }) => named(data, 'id', 'title')),
    duty: (entity, signal) => api.duties(entity, signal).then(({ data }) => data.map((one) => ({
        value: String(one.id), label: forPeriod(saidIn(one.title, 'en'), one, 'en'), label_ar: forPeriod(saidIn(one.title, 'ar'), one, 'ar'),
    }))),
    // A risk this reader may not read the title of is not offered: nobody can choose what they cannot see.
    risk: (entity, signal) => api.risks(entity, signal).then(({ data }) => named(data.filter((one) => !one.masked), 'id', 'title')),
    records: (entity, signal, kind) => api.records(entity, { kind, per_page: 200 }, signal).then(({ data }) => named(data, 'id', 'label')),
    // Whatever is on the registers of one area, so each says what kind of entry it is.
    entry: (entity, signal, module) => api.records(entity, { module, per_page: 200 }, signal).then(({ data }) => data.map((one) => ({
        value: String(one.id), label: entryChoice(one, 'en'), label_ar: entryChoice(one, 'ar'),
    }))),
    requirement: (entity, signal, module) => api.requirements(entity, { module }, signal).then(({ data }) => named(data, 'id', 'title')),
    workflow: (entity, signal) => api.workflows(entity, signal).then(({ data }) => named(data, 'id', 'title')),
};

const LIST_OF = {
    person: 'person', place: 'place', places: 'place', jurisdiction: 'jurisdiction', jurisdictions: 'jurisdiction',
    document: 'document', documents: 'document', control: 'control', duty: 'duty', risk: 'risk', workflow: 'workflow', steps: 'person',
};

/** The list a field chooses from, or null for one that carries its own options. */
function listOf(field) {
    if (field.type === 'record' || field.type === 'records') return `records:${field.record_kind}`;
    if (field.type === 'entry' || field.type === 'requirement') return `${field.type}:${field.module ?? ''}`;

    if (field.type === 'person' && field.area) return `person:${field.area}`;

    return LIST_OF[field.type] ?? null;
}

/** Every list these fields choose from, each asked for once. */
export async function loadChoices(entity, fields, signal) {
    const names = [...new Set(fields.map(listOf).filter(Boolean))];

    const lists = await Promise.all(names.map((name) => {
        const [list, of] = name.split(':');

        return LISTS[list](entity, signal, of || null);
    }));

    return Object.fromEntries(names.map((name, index) => [name, lists[index]]));
}

/** What one field offers, in the reader's language. */
export function optionsFor(field, lists, locale) {
    const list = listOf(field);

    return (list ? lists[list] ?? [] : field.options ?? []).map((one) => ({ value: one.value, label: said(one, locale) }));
}
