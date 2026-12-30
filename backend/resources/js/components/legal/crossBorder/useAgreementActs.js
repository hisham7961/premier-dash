/*
 * What can be recorded about an agreement between related parties: its terms, what happened under
 * it, what proves it, and what is withheld when it is paid. Nothing is posted, invoiced or paid.
 */
import { crossBorder as api, legal } from '../../../api/endpoints.js';
import { useChoices } from '../../../composables/useChoices.js';
import { choices as listed, today } from '../../../lib/legalRisk.js';
import { AGREEMENT_KINDS, ALLOCATION_BASES, DAY_COUNTS, EVIDENCE_PURPOSES, PRICE_BASES, SIDES, amountText, percentText } from '../../../lib/agreements.js';
import { formatDate } from '../../../lib/format.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const TERMS = ['annual_rate_percent', 'day_count', 'allocation_basis', 'price_basis', 'price_rate_percent', 'declared_on', 'payable_on'];

/** The two ends of a day range as the server takes them, or nothing for its own twelve months. */
const within = (span) => ({ from: span.from, to: span.to });

export function useAgreementActs(dialog, entity) {
    const { t, locale } = useI18n();
    const choices = useChoices();
    const word = (key) => t(`legal.crossBorder.agreement.${key}`);

    const partyOptions = async () => (await api.parties(entity.value, {})).data
        .map((party) => ({ value: String(party.id), label: party.name ?? t('legal.crossBorder.party.withheld') }));

    /* The owners on this entity's own file: the share a lower rate may depend on is one of these. */
    const holdings = async () => (await legal.entity(entity.value)).data.facts
        .filter((fact) => fact.fact_key === 'shareholder')
        .map((fact) => ({ value: String(fact.id), label: fact.masked ? t('legal.shared.withheld') : `${asWritten(fact.value.name)} (${percentText(fact.value.percentage)})` }));

    async function terms(kindOf) {
        const is = (...kinds) => (values) => kinds.includes(kindOf(values));
        const [parties, shares] = await Promise.all([partyOptions(), holdings()]);

        return [
            { key: 'title', type: 'text', label: word('title'), required: true, wide: true },
            { key: 'related_party_id', type: 'choice', label: word('party'), options: parties },
            { key: 'our_side', type: 'choice', label: word('sideLabel'), options: listed(SIDES, t, 'legal.crossBorder.agreement.side'), required: true },
            { key: 'principal', type: 'number', label: word('term.principal'), required: true, when: is('loan') },
            { key: 'gross_amount', type: 'number', label: word('term.gross_amount'), required: true, when: is('dividend') },
            { key: 'currency_code', type: 'text', label: word('currency'), required: true },
            { key: 'annual_rate_percent', type: 'percent', label: `${word('term.annual_rate_percent')} (%)`, required: true, when: is('loan') },
            { key: 'day_count', type: 'choice', label: word('term.day_count'), options: listed(DAY_COUNTS, t, 'legal.crossBorder.agreement.dayCount'), required: true, when: is('loan') },
            { key: 'allocation_basis', type: 'choice', label: word('term.allocation_basis'), options: listed(ALLOCATION_BASES, t, 'legal.crossBorder.agreement.basis'), required: true, when: is('shared_expense') },
            { key: 'price_basis', type: 'choice', label: word('term.price_basis'), options: listed(PRICE_BASES, t, 'legal.crossBorder.agreement.price'), required: true, when: is('management_fee', 'royalty') },
            { key: 'price_rate_percent', type: 'percent', label: `${word('term.price_rate_percent')} (%)`, hint: word('priceHint'), when: (values) => is('management_fee', 'royalty')(values) && values.price_basis !== 'fixed' },
            { key: 'shareholding_fact_id', type: 'choice', label: word('term.shareholding'), options: shares, hint: shares.length === 0 ? word('noHolding') : null, when: is('dividend') },
            { key: 'declared_on', type: 'date', label: word('term.declared_on'), required: true, when: is('dividend') },
            { key: 'payable_on', type: 'date', label: word('term.payable_on'), when: is('dividend') },
            { key: 'effective_from', type: 'date', label: word('starts'), required: true },
            { key: 'effective_to', type: 'date', label: word('ends') },
            { key: 'covers', type: 'long', label: word('covers'), required: false },
        ];
    }

    const joined = (parts) => parts.filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ');
    const dayAndAmount = (row) => joined([row.on && formatDate(row.on, locale.value), row.amount && amountText(row.amount, locale.value)]);
    const line = (row) => joined([asWritten(row.name), dayAndAmount(row)]);

    return {
        /** @param {string|null} currency what its books are kept in, which most agreements are in too */
        record: (currency) => dialog.ask(async () => ({
            title: word('record'),
            body: word('recordIntro'),
            size: 'lg',
            held: { effective_from: today(), currency_code: currency ?? '', kind: 'loan' },
            fields: [
                { key: 'kind', type: 'choice', label: word('kindLabel'), options: listed(AGREEMENT_KINDS, t, 'legal.crossBorder.agreement.kind'), required: true, wide: true },
                ...await terms((values) => values.kind),
                { key: 'drawn_on', type: 'date', label: word('drawnOn'), hint: word('drawnHint'), when: ({ kind }) => kind === 'loan' },
            ],
            send: (body) => api.recordAgreement(entity.value, body),
        }), 'record'),

        change: (one) => dialog.ask(async () => ({
            title: word('change'),
            body: t('legal.folder.termsDo'),
            size: 'lg',
            held: {
                title: one.title, covers: one.covers, our_side: one.our_side, currency_code: one.currency,
                effective_from: one.effective_from, effective_to: one.effective_to,
                related_party_id: one.party ? String(one.party.id) : '',
                ...Object.fromEntries(TERMS.map((term) => [term, one.terms[term]])),
                principal: one.terms.principal?.amount,
                gross_amount: one.terms.gross_amount?.amount,
                shareholding_fact_id: one.terms.shareholding ? String(one.terms.shareholding.fact_id) : '',
            },
            // What this reader is not told stays as it is on record.
            fields: (await terms(() => one.kind)).filter(({ key }) => key !== 'title' || !one.title_withheld),
            send: (body) => api.changeAgreement(entity.value, one.id, body),
        }), 'change'),

        enter: (one) => dialog.ask(async () => {
            const parties = one.kind === 'shared_expense' ? await partyOptions() : [];
            const spans = ({ kind }) => ['pooled_cost', 'price_base', 'fixed_fee'].includes(kind);

            return {
                title: word('enter'),
                body: word('enterIntro'),
                size: 'lg',
                held: { kind: one.may_enter[0], entry_on: today() },
                fields: [
                    { key: 'kind', type: 'choice', label: word('entry'), options: listed(one.may_enter, t, 'legal.crossBorder.flow'), required: true },
                    { key: 'entry_on', type: 'date', label: t('legal.shared.date'), required: true },
                    { key: 'amount', type: 'number', label: `${t('legal.crossBorder.supply.amount')} (${one.currency})`, required: true, wide: true },
                    { key: 'period_from', type: 'date', label: t('legal.crossBorder.pricing.from'), when: spans },
                    { key: 'period_to', type: 'date', label: t('legal.crossBorder.pricing.to'), when: spans },
                    {
                        key: 'shares', type: 'rows', label: word('shares'), add: word('addShare'), required: true, when: ({ kind }) => kind === 'pooled_cost',
                        of: [
                            { key: 'who', type: 'choice', label: word('shareOf'), options: [{ value: 'ours', label: word('oursShare') }, ...parties], required: true },
                            { key: 'quantity', type: 'number', label: word('quantity'), required: true },
                        ],
                    },
                    { key: 'note', type: 'text', label: t('legal.shared.note'), wide: true },
                ],
                send: ({ shares, ...body }) => api.addToAgreement(entity.value, one.id, 'entries', {
                    ...body,
                    ...(shares ? { shares: shares.map(({ who, quantity }) => ({ related_party_id: who === 'ours' ? null : Number(who), quantity })) } : {}),
                }),
            };
        }, 'enter'),
        strike: (one, entry) => dialog.ask({
            title: word('removeTitle'),
            about: t(`legal.crossBorder.flow.${entry.kind}`),
            note: dayAndAmount(entry),
            body: word('removeIntro'),
            action: word('remove'),
            danger: true,
            send: () => api.removeFromAgreement(entity.value, one.id, 'entries', entry.id),
        }),

        /** What is attached is kept already: a paper in an archive, or a row of either set of books. */
        attach: (one, span) => dialog.ask(async () => {
            const books = one.party ? (await api.ledgers(entity.value, one.party.id, within(span))).data : null;
            const open = books?.other_side.is_open ?? false;
            const rows = (side) => (books?.flows ?? []).flatMap((flow) => flow.rows).map((row) => row[side]).filter(Boolean)
                .map((row) => ({ value: `${row.what === 'document' ? 'invoice' : 'payment'}-${row.id}`, label: line(row) }));
            const theirs = ({ side }) => side === 'theirs';
            const isPaper = ({ what }) => what !== 'entry';

            return {
                title: word('attach'),
                body: word('attachIntro'),
                size: 'lg',
                held: { purpose: one.missing[0] ?? 'contract', side: 'ours', what: 'document' },
                fields: [
                    { key: 'purpose', type: 'choice', label: word('proves'), options: listed(EVIDENCE_PURPOSES, t, 'legal.crossBorder.agreement.purpose'), required: true },
                    { key: 'what', type: 'choice', label: word('what'), options: listed(['document', 'entry'], t, 'legal.crossBorder.agreement.kept'), required: true },
                    ...(open ? [{ key: 'side', type: 'choice', label: word('whose'), options: listed(['ours', 'theirs'], t, 'legal.crossBorder.ledger'), required: true, wide: true }] : []),
                    choices.paper(entity.value, { key: 'our_paper', hint: null, required: true, when: (values) => isPaper(values) && !theirs(values) }),
                    ...(open ? [choices.paper(books.other_side.entity.id, { key: 'their_paper', hint: null, required: true, when: (values) => isPaper(values) && theirs(values) })] : []),
                    { key: 'our_entry', type: 'choice', label: word('anEntry'), options: rows('ours'), required: true, wide: true, when: (values) => !isPaper(values) && !theirs(values) },
                    { key: 'their_entry', type: 'choice', label: word('anEntry'), options: rows('theirs'), required: true, wide: true, when: (values) => !isPaper(values) && theirs(values) },
                    { key: 'note', type: 'text', label: t('legal.shared.note'), wide: true },
                ],
                send: ({ our_paper: ourPaper, their_paper: theirPaper, our_entry: ourEntry, their_entry: theirEntry, what, side = 'ours', ...body }) => {
                    const [kept, id] = what === 'entry' ? (ourEntry ?? theirEntry).split('-') : ['document', ourPaper ?? theirPaper];

                    return api.addToAgreement(entity.value, one.id, 'evidence', { ...body, side, what: kept, id: Number(id) });
                },
            };
        }, 'attach'),
        detach: (one, paper) => dialog.ask({
            title: word('detachTitle'),
            about: paper.withheld ? word('theirsWithheld') : inLocale(paper, 'name', locale.value),
            note: dayAndAmount(paper),
            body: word('detachIntro'),
            action: word('detach'),
            send: () => api.removeFromAgreement(entity.value, one.id, 'evidence', paper.id),
        }),

        withhold: (one, span) => dialog.ask({
            title: t('legal.crossBorder.withhold.work'),
            body: t('legal.crossBorder.withhold.intro'),
            action: t('legal.crossBorder.withhold.work'),
            held: { paid_on: one.terms.payable_on ?? today() },
            fields: [
                { key: 'paid_on', type: 'date', label: t('legal.crossBorder.withhold.paidOn'), required: true },
                { key: 'gross', type: 'number', label: `${t('legal.crossBorder.withhold.gross')} (${one.currency})`, hint: t('legal.crossBorder.withhold.grossHint') },
                // Only whoever receives a payment knows what it cost to earn, and only its own country asks.
                ...(one.we_pay === false ? [{ key: 'costs', type: 'number', label: t('app.inCurrency', { label: t('legal.crossBorder.withhold.costs'), currency: one.currency }), hint: t('legal.crossBorder.withhold.costsHint') }] : []),
            ],
            send: (body) => api.addToAgreement(entity.value, one.id, 'withholding', { ...body, ...within(span) }),
            said: t('legal.crossBorder.answer.asked'),
        }),
    };
}
