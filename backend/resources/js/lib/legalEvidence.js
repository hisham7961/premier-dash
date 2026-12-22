/*
 * The boxes somebody fills in to say what a rule would read, and what they send.
 *
 * Used to try a rule out and to write the cases it has to pass. What is typed here is supposed: it
 * is about nobody, and it is never read from anybody's records.
 */
import { countryOptions } from './countries.js';
import { offered } from './legalLaw.js';
import { said } from './legalDuty.js';

const WHOLE = 'the_caller_states_it_is_the_whole_list';
const OPEN = 'the_record_is_open';

/** The name of a box beside the one it belongs to. */
const beside = (name, what) => `${name}__${what}`;

/** What can be chosen from: the list the rule closes, or the countries. */
const choicesOf = (input, locale) => (input.type.code === 'country_code' ? countryOptions(locale) : offered(input.values, locale));

/**
 * @param {Array<object>} reads what the rule reads, as its page lists it
 * @returns {Array<object>} fields as `lib/formFields.js` describes them. None has to be filled in: what is left empty is what nobody knows
 */
export function evidenceFields(reads, { t, locale }) {
    return reads.flatMap((input) => {
        const field = { key: input.name, label: said(input.label, locale) };
        const choices = choicesOf(input, locale);

        if (input.reads.code === 'ordered_set') {
            return [{
                ...field,
                type: 'rows',
                add: t('legal.law.addOne'),
                of: [
                    choices.length > 0
                        ? { key: 'member', type: 'choice', label: t('legal.law.which'), options: choices }
                        : { key: 'member', type: 'text', label: t('legal.law.which') },
                    { key: 'position', type: 'number', label: t('legal.law.howLarge'), hint: input.order_unit_name ? said(input.order_unit_name, locale) : undefined },
                ],
            }, ...wholeOf(input, t)];
        }

        if (input.reads.code === 'set') return [{ ...field, type: 'words', options: choices }, ...wholeOf(input, t)];

        return [{
            ...field,
            ...({
                boolean: { type: 'yes_no' },
                date: { type: 'date' },
                decimal: { type: 'number', hint: input.unit_name ? said(input.unit_name, locale) : undefined },
                integer: { type: 'number' },
            }[input.type.code] ?? (choices.length > 0 ? { type: 'choice', options: choices } : { type: 'text' })),
        }];
    });
}

/** Whether a list is the whole of it is asked only where the rule takes somebody's word for that. */
const wholeOf = (input, t) => (input.may_be_whole
    ? [{ key: beside(input.name, 'whole'), type: 'yes_no', label: t('legal.law.wholeList'), hint: t('legal.law.wholeListHint') }]
    : []);

/** What those boxes hold, as the rule reads it. */
export function evidenceOf(body, reads) {
    const evidence = {};

    for (const input of reads) {
        const given = body[input.name];
        if (given === undefined || given === null) continue;

        const completeness = body[beside(input.name, 'whole')] === true ? WHOLE : OPEN;

        if (input.reads.code === 'ordered_set') evidence[input.name] = { members: given, completeness, unit: input.order_unit };
        else if (input.reads.code === 'set') evidence[input.name] = { members: given, completeness };
        else if (input.type.code === 'decimal') evidence[input.name] = { value: given, unit: input.unit };
        else evidence[input.name] = input.type.code === 'integer' && /^-?\d+$/.test(given) ? Number(given) : given;
    }

    return evidence;
}

/** And the other way about: evidence on record, as the boxes show it. */
export function evidenceHeld(evidence, reads) {
    const held = {};

    for (const { name } of reads) {
        const given = evidence?.[name];
        if (given === undefined) continue;

        if (given?.members) {
            held[name] = given.members;
            held[beside(name, 'whole')] = given.completeness === WHOLE;
        } else held[name] = given !== null && typeof given === 'object' ? given.value : given;
    }

    return held;
}
