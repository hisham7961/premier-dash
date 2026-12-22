/*
 * What the page of the acts outside asks for, from the list of acts the server sends.
 */
import { inLocale } from './bilingual.js';
import { said } from './legalDuty.js';

/** The kinds of record an act can be about. Each is chosen in a box of its own, so a number never goes out under another kind. */
const RECORDS = ['duty', 'filing', 'letter', 'document', 'record'];

export const ALLOWED_TONES = { waiting: 'info', allowed: 'positive', expired: 'warning' };

/** Asking for approval: which act, which record, and what that act has to say about itself. */
export function askFields({ operations, search, currency = '' }, { t, locale }) {
    const words = (key) => t(`legal.outside.field.${key}`);
    const here = operations.filter((one) => one.asked_for_here);
    const kindsOf = ({ operation }) => here.find(({ key }) => key === operation)?.can_be_about ?? [];
    const isAbout = (kind) => (values) => {
        const kinds = kindsOf(values);

        return (kinds.length === 1 ? kinds[0].code : values.subject_kind) === kind;
    };
    const on = (...acts) => ({ operation }) => acts.includes(operation);

    return [
        { key: 'operation', type: 'choice', label: words('what'), required: true, wide: true, options: here.map((one) => ({ value: one.key, label: inLocale(one, 'label', locale) })) },
        {
            key: 'subject_kind', type: 'choice', label: words('about'), required: true,
            when: (values) => kindsOf(values).length > 1,
            options: (values) => kindsOf(values).map((kind) => ({ value: kind.code, label: said(kind, locale) })),
        },
        ...RECORDS.map((kind) => ({ key: `${kind}_id`, type: 'pick', label: words('record'), hint: words('recordHint'), required: true, when: isAbout(kind), search: (typed) => search(kind, typed) })),

        { key: 'amount', type: 'money', currency: 'currency', startCurrency: currency, label: words('amount'), required: true, when: on('pay') },
        { key: 'pay_to', type: 'text', label: words('payTo'), required: true, when: on('pay') },
        { key: 'reference', type: 'text', label: words('reference'), when: on('pay') },

        { key: 'recipient', type: 'text', label: words('recipient'), required: true, when: on('share_a_document') },
        { key: 'until', type: 'date', label: words('until'), required: true, when: on('share_a_document') },
        { key: 'purpose', type: 'long', label: words('purpose'), required: true, when: on('share_a_document') },
        { key: 'as_privileged', type: 'yes_no', label: words('privileged'), hint: words('privilegedHint'), when: on('share_a_document') },

        { key: 'what', type: 'long', label: words('act'), hint: words('actHint'), required: true, when: on('act_for_the_company') },
        { key: 'with_whom', type: 'text', label: words('withWhom'), required: true, when: on('act_for_the_company') },
        { key: 'due_on', type: 'date', label: words('payBy'), when: on('pay') },
        { key: 'by', type: 'date', label: words('by'), when: on('act_for_the_company') },

        { key: 'note', type: 'long', label: words('note'), when: ({ operation }) => Boolean(operation) },
    ];
}

/** The request the server reads: one record under its own kind, and one day whichever box it was typed in. */
export function askBody(filled) {
    const { by, ...body } = filled;
    const kind = RECORDS.find((one) => `${one}_id` in body);

    if (kind !== undefined) {
        body.subject_kind = kind;
        body.subject_id = body[`${kind}_id`];
        delete body[`${kind}_id`];
    }

    return by === undefined ? body : { ...body, due_on: by };
}
