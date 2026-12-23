/*
 * A decision as a form: what every kind of it asks, what one kind asks besides, and the answers as
 * the server keeps them.
 *
 * The details of each kind come from the server with their names, so nothing here says what a
 * capital change holds.
 */
import { currencyOptions } from './entityForms.js';
import { nameOf } from './entityWords.js';
import { placeName } from './legalPlaces.js';

const BOXES = { amount: 'number', date: 'date', long_text: 'long', whole: 'number' };

/** A list in the record, and the rows it is asked for in. */
const LISTS = {
    lines: { rows: (held) => held.map((line) => ({ line })), kept: (rows) => rows.map(({ line }) => line) },
    documents: { rows: (held) => held.map((id) => ({ id })), kept: (rows) => rows.map(({ id }) => Number(id)) },
    attendance: {
        rows: (held) => held.map((row) => ({ ...row, holding_id: row.holding_id ? String(row.holding_id) : '' })),
        // Somebody on the register is named by their holding, and the name is not written down again.
        kept: (rows) => rows.map(({ holding_id: holding, name, ...row }) => ({ ...(holding ? { holding_id: Number(holding) } : { name }), ...row })),
    },
};

/**
 * One detail as a box of the form, or nothing where no form can ask for it.
 *
 * @param {{t: Function, locale: string, places: object[], currencies: string[], holders: object[], paper: Function}} known
 */
function boxFor(field, { t, locale, places, currencies, holders, paper }) {
    const box = { key: field.key, label: nameOf(field, locale), required: field.required };
    const text = (key, more = {}) => ({ key, type: 'text', label: t(`legal.decision.row.${key}`), ...more });
    const rows = (of, add) => ({ ...box, type: 'rows', of, add: t(`legal.decision.addRow.${add}`) });

    switch (field.type) {
        case 'choice': return { ...box, type: 'choice', options: field.choices.map((one) => ({ value: one.key, label: nameOf(one, locale) })) };
        case 'currency': return { ...box, type: 'choice', options: currencyOptions(locale, currencies) };
        case 'jurisdiction': return { ...box, type: 'choice', options: places.map((place) => ({ value: place.code, label: placeName(place, locale) })).sort((a, b) => a.label.localeCompare(b.label, locale)) };
        case 'lines': return rows([text('line', { wide: true })], 'line');
        case 'people': return rows([text('name'), text('capacity')], 'person');
        case 'documents': return rows([paper({ key: 'id', hint: null })], 'paper');
        case 'changes': return rows([
            { ...text('field'), type: 'choice', options: field.choices.map((one) => ({ value: one.key, label: nameOf(one, locale) })) }, text('to'),
        ], 'change');
        case 'attendance': return rows([
            ...(holders.length > 0 ? [{ ...text('holding_id'), type: 'choice', placeholder: t('legal.decision.row.notAHolder'), options: holders }] : []),
            text('name', { when: (row) => !row.holding_id }), text('represented_by'),
        ], 'attendance');
        case 'study': return null;
        default: return { ...box, type: BOXES[field.type] ?? 'text' };
    }
}

/** Whether a later answer of an authority took the place of this one. One that was taken back since gives the place back. */
export const isReplaced = (proof, proofs) => proofs.some((later) => later.supersedes_registration_id === proof.id && !later.withdrawn_at);

/** The boxes for the details of one kind of decision, with those that may stand beside any. */
export const detailBoxes = (kind, lists, known) => [...kind.fields, ...(lists.on_any ?? [])].map((field) => boxFor(field, known)).filter(Boolean);

/** What a draft holds, as its boxes open. */
export function detailsOpened(kind, lists, particulars) {
    return Object.fromEntries([...kind.fields, ...(lists.on_any ?? [])]
        .filter(({ key }) => particulars?.[key] !== undefined && particulars[key] !== null)
        .map(({ key, type }) => [key, LISTS[type] ? LISTS[type].rows(particulars[key]) : particulars[key]]));
}

/**
 * The whole draft, from what the form gave.
 *
 * @param {object} before the particulars it had: what no box asks for stays as it was
 */
export function draftBody(kind, lists, sent, before = {}) {
    const fields = [...kind.fields, ...(lists.on_any ?? [])];
    const own = new Set(fields.map(({ key }) => key));
    const rest = Object.fromEntries(Object.entries(sent).filter(([key]) => !own.has(key)));
    const unasked = fields.filter(({ key, type }) => type === 'study' && before?.[key]).map(({ key }) => [key, before[key]]);
    const said = fields.filter(({ key }) => sent[key] !== undefined && sent[key] !== null)
        .map(({ key, type }) => [key, LISTS[type] ? LISTS[type].kept(sent[key]) : sent[key]]);

    return { ...rest, kind: kind.key, particulars: Object.fromEntries([...unasked, ...said]) };
}
