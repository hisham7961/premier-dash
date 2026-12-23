/*
 * What a person puts on record about the fine of a risk: that an authority decided it, that it is a fine
 * on a tax, and what was paid of it. None of it pays anything or answers an authority.
 *
 * It is reached from the page of the risk and from the case that ended with the decision, so each act is
 * told whose fine it is: `{ entity, risk, standing }`, the decision that stands or null.
 */
import { figure } from '../../figureText.js';
import { risks as api } from '../../../api/endpoints.js';
import { useChoices } from '../../../composables/useChoices.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatDateRange } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/legalDuty.js';
import { bookKey, OWN_BOOKS } from '../../../lib/legalEntities.js';
import { today } from '../../../lib/legalRisk.js';
import { decimalsOf, formatDecimal } from '../../../lib/money.js';
import { useI18n } from '../../../i18n/index.js';

export function useFineActs(dialog) {
    const { t, locale } = useI18n();
    const choices = useChoices();
    const word = (key, params) => t(`legal.risk.fine.${key}`, params);
    const day = (on) => formatDate(on, locale.value);
    const named = (row, key = 'label') => inLocale(row, key, locale.value);
    const money = (value, currency, decimals = decimalsOf(value)) => figure(formatDecimal(value, { decimals, locale: locale.value }), currency);
    const some = (codes, family) => codes.map((value) => ({ value, label: word(`${family}.${value}`) }));

    const isOnATax = ({ owed_on: on }) => on === 'tax';
    const isKnownThere = ({ owed_on: on }) => on === 'known';

    /** Which tax, or the penalty its register has already. `first` is what is offered before both. */
    function taxFields({ books, places, taxes, penalties, starts_with: start }, first = []) {
        const owedOn = [...first, 'tax', ...(penalties.length > 0 ? ['known'] : [])];
        const isTax = (said) => owedOn.length === 1 || isOnATax(said);

        return [
            owedOn.length > 1 && { key: 'owed_on', type: 'choice', label: word('on'), hint: word('onHint'), options: some(owedOn, 'ons'), start: start.tax || first.length === 0 ? 'tax' : first[0], required: true, wide: true },
            penalties.length > 0 && {
                key: 'legal_tax_liability_event_id', type: 'choice', label: word('knownPenalty'), required: true, wide: true, when: isKnownThere,
                options: penalties.map((one) => ({ value: one.id, label: inOneLine([money(one.amount, one.currency), day(one.happened_on), named(one), named(one, 'place'), one.reference && asWritten(one.reference)], locale.value) })),
            },
            { key: 'tax', type: 'choice', label: word('tax'), options: taxes.map((tax) => ({ value: tax.key, label: named(tax) })), start: start.tax ?? '', required: true, when: isTax },
            { key: 'jurisdiction_id', type: 'choice', label: word('place'), options: places.map((place) => ({ value: place.id, label: named(place, 'name') })), start: start.jurisdiction_id ?? '', required: true, when: isTax },
            { key: 'period_from', type: 'date', label: word('from'), start: start.period_from ?? '', required: true, when: isTax },
            { key: 'period_to', type: 'date', label: word('to'), start: start.period_to ?? '', required: true, when: isTax },
            books.length > 1 && { key: 'company_id', type: 'choice', label: word('book'), options: books.map((book) => ({ value: bookKey(book.id), label: named(book, 'name') })), start: start.company_id ?? '', required: true, wide: true, when: isTax },
        ].filter(Boolean);
    }

    /** The tax a form names, as the server reads it. */
    function withItsTax({ owed_on: on, tax, jurisdiction_id: place, period_from: from, period_to: to, company_id: book, ...body }, { books }) {
        return tax === undefined ? body : { ...body, tax: { tax, jurisdiction_id: place, period_from: from, period_to: to, company_id: book === OWN_BOOKS ? null : book ?? books[0].id } };
    }

    return {
        /** A decision, the first or a later one. `inCase` is the case it was decided in, `cases` those it may have been. */
        record: ({ entity, risk, standing, inCase = null, cases = [] }) => dialog.ask(async () => {
            const { data: offer } = await api.fineChoices(entity, risk);
            const mayBeOnATax = standing === null && offer.may_use_the_tax_registers && offer.books.length > 0;
            const isToldHere = (said) => !mayBeOnATax || !isKnownThere(said);

            return {
                title: word(standing === null ? 'record' : 'later'),
                action: word('save'),
                body: word(standing === null ? 'body' : 'laterBody'),
                size: 'lg',
                fields: [
                    ...(mayBeOnATax ? taxFields(offer, ['here']) : []),
                    { key: 'amount', type: 'money', label: word('amount'), currency: 'currency', startCurrency: standing?.currency ?? offer.starts_with.currency ?? '', required: true, when: isToldHere },
                    { key: 'decided_on', type: 'date', label: word('decidedOn'), required: true, when: isToldHere },
                    { key: 'due_on', type: 'date', label: word('dueOn'), hint: word('dueOnHint'), when: isToldHere },
                    { key: 'reference', type: 'text', label: word('reference'), when: isToldHere },
                    // A later decision about a fine on a tax changes what is owed there, which rests on a paper on file.
                    ...choices.proof(entity, { label: word('document'), kinds: ['document', 'letter', ...(standing?.on_a_tax ? [] : ['named'])] }),
                    ...(inCase === null && cases.length > 0 ? [{ key: 'legal_case_id', type: 'choice', label: word('inCase'), options: cases, placeholder: word('noCase'), wide: true }] : []),
                    { key: 'reason', type: 'long', label: word('reason'), hint: word('reasonHint'), required: true },
                ],
                said: word('saved'),
                send: ({ kept_as: as, ...body }) => api.recordFine(entity, risk, { ...withItsTax(body, offer), ...(inCase === null ? {} : { legal_case_id: inCase }) }),
            };
        }, `fine-${risk}`),

        /** It turns out to be a fine on a tax. It is owed there from then on, and no longer here. */
        putOnItsTax: ({ entity, risk }) => dialog.ask(async () => {
            const { data: offer } = await api.fineChoices(entity, risk);

            return {
                title: word('putOnTax'),
                action: word('put'),
                body: word('putBody'),
                fields: taxFields(offer),
                said: word('wasPut'),
                send: (body) => api.putFineOnItsTax(entity, risk, withItsTax(body, offer)),
            };
        }, 'tax'),

        /** A payment that was made, new or among the legal costs already. */
        pay: ({ entity, risk, standing }) => dialog.ask(async () => {
            const { data: { payments } } = await api.fineChoices(entity, risk);
            const isListed = ({ which }) => which === 'listed';

            return {
                title: word('pay'),
                action: word('save'),
                body: word('payBody'),
                fields: [
                    ...(payments.length > 0 ? [
                        { key: 'which', type: 'choice', label: word('which'), options: some(['unlisted', 'listed'], 'payments'), start: 'unlisted', required: true, wide: true },
                        { key: 'legal_cost_id', type: 'choice', label: word('payment'), required: true, wide: true, when: isListed, options: payments.map((one) => ({ value: one.id, label: inOneLine([money(one.amount.value, one.amount.currency, one.amount.decimals), one.on && day(one.on), one.reference && asWritten(one.reference)], locale.value) })) },
                    ] : []),
                    { key: 'amount', type: 'number', label: t('app.inCurrency', { label: word('paidAmount'), currency: standing.currency }), required: true, when: (said) => !isListed(said) },
                    { key: 'paid_on', type: 'date', label: word('paidOn'), start: today(), required: true, when: (said) => !isListed(said) },
                    { key: 'reference', type: 'text', label: word('paidReference'), hint: t('legal.taxLedger.pay.referenceHint'), wide: true, when: (said) => !isListed(said) },
                ],
                said: word('paidSaid'),
                send: ({ which, ...body }) => api.payFine(entity, risk, body),
            };
        }, 'pay'),

        /** The payment was for something else. It stays among the legal costs. */
        loosen: ({ entity, risk }, payment) => dialog.ask({
            title: word('loosen'),
            action: word('loosen'),
            body: word('loosenBody', { payment: money(payment.amount.value, payment.amount.currency, payment.amount.decimals) }),
            fields: [],
            said: word('loosened'),
            send: () => api.loosenPayment(entity, risk, payment.id),
        }, `payment-${payment.id}`),
    };
}
