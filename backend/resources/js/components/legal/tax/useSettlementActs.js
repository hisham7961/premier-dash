/*
 * What a person writes down about a tax: that it was paid, that an authority assessed, charged or
 * cancelled some of it, that some of it was asked back and what came of that, and which entry carries
 * it in the books. None of it moves money or reaches an authority.
 */
import { taxLedger as api } from '../../../api/endpoints.js';
import { useChoices } from '../../../composables/useChoices.js';
import { inLocale } from '../../../lib/bilingual.js';
import { formatDateRange } from '../../../lib/format.js';
import { today } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

/** @param {{entityId: import('vue').Ref, book: import('vue').Ref, period: import('vue').Ref, taxes: import('vue').Ref, kinds: import('vue').Ref}} of */
export function useSettlementActs(dialog, { entityId, book, period, taxes, kinds }) {
    const { t, locale } = useI18n();
    const choices = useChoices();
    const named = (row) => inLocale(row, 'label', locale.value);
    /** Which tax a form is about, and its days, under the name of the form. */
    const days = (row) => (row ? formatDateRange(row.period.from, row.period.to, locale.value) : null);
    const of = (row) => ({ about: named(row), note: days(row) });
    const why = { key: 'reason', type: 'long', label: t('legal.taxLedger.pay.why'), hint: t('legal.taxLedger.pay.whyHint'), required: true };

    /** Which tax, where and for which days: the row's own, or what the reader says of the period on show. */
    const about = (row) => ({
        company_id: book.value.id,
        ...(row ? { jurisdiction_id: row.place.id, tax: row.tax } : {}),
        period_from: row?.period.from ?? period.value.from,
        period_to: row?.period.to ?? period.value.to,
    });
    const whichTax = async (row) => (row ? [] : [
        { key: 'tax', type: 'choice', label: t('legal.taxLedger.pay.tax'), options: taxes.value.map((tax) => ({ value: tax.key, label: named(tax) })), required: true },
        await choices.place({ required: true }),
    ]);
    const amount = (label) => ({ key: 'amount', type: 'money', currency: 'currency', startCurrency: book.value.currency ?? '', label, required: true });
    const paper = () => choices.paper(entityId.value, { key: 'document_id' });

    return {
        pay: (row = null) => dialog.ask(async () => ({
            title: row ? t('legal.taxLedger.pay.recordOf', { tax: named(row) }) : t('legal.taxLedger.pay.record'),
            note: days(row),
            action: t('legal.taxLedger.pay.record'),
            body: t('legal.taxLedger.pay.body'),
            fields: [
                ...await whichTax(row),
                amount(t('legal.taxLedger.pay.amount')),
                { key: 'paid_on', type: 'date', label: t('legal.taxLedger.pay.on'), start: today(), required: true },
                { key: 'reference', type: 'text', label: t('legal.taxLedger.pay.reference'), hint: t('legal.taxLedger.pay.referenceHint'), required: true, wide: true },
                paper(),
            ],
            said: t('legal.taxLedger.pay.recorded'),
            send: (body) => api.pay(entityId.value, { ...about(row), ...body }),
        }), 'pay'),

        takeBack: (payment) => dialog.ask({
            about: payment.reference,
            title: t('legal.taxLedger.pay.takeBack'),
            action: t('legal.taxLedger.pay.takeBack'),
            body: t('legal.taxLedger.pay.takeBackBody'),
            danger: true,
            fields: [why],
            said: t('legal.taxLedger.pay.takenBack'),
            send: ({ reason }) => api.takeBackPayment(payment.id, reason),
        }),

        addProof: (payment) => dialog.ask({
            about: payment.reference,
            title: t('legal.taxLedger.pay.addProof'),
            action: t('app.save'),
            fields: [{ ...paper(), hint: t('legal.shared.proof.search'), required: true }],
            said: t('legal.taxLedger.pay.proofAdded'),
            send: ({ document_id: document }) => api.addPaper(payment.id, document),
        }),

        /** What changed it without a payment. All but a penalty needs its document and waits for somebody else. */
        change: (row = null) => dialog.ask(async () => {
            const kindOf = ({ kind }) => kinds.value.find(({ key }) => key === kind) ?? {};

            return {
                title: row ? t('legal.taxLedger.event.recordOf', { tax: named(row) }) : t('legal.taxLedger.event.record'),
                note: days(row),
                action: t('legal.taxLedger.event.record'),
                body: t('legal.taxLedger.event.body'),
                fields: [
                    ...await whichTax(row),
                    { key: 'kind', type: 'choice', label: t('legal.taxLedger.event.what'), options: kinds.value.map((kind) => ({ value: kind.key, label: named(kind) })), required: true, wide: true },
                    { ...amount(t('legal.taxLedger.event.amount')), hint: t('legal.taxLedger.event.amountHint') },
                    { key: 'happened_on', type: 'date', label: t('legal.taxLedger.event.on'), start: today(), required: true },
                    { key: 'due_on', type: 'date', label: t('legal.taxLedger.event.dueOn'), hint: t('legal.taxLedger.event.dueOnHint'), when: (said) => kindOf(said).takes_off === false },
                    { key: 'reference', type: 'text', label: t('legal.taxLedger.pay.reference'), hint: t('legal.taxLedger.event.referenceHint') },
                    { ...paper(), when: (said) => kindOf(said).needs_a_paper !== false, required: true },
                    { ...paper(), when: (said) => kindOf(said).needs_a_paper === false },
                    { key: 'reason', type: 'long', label: t('legal.taxLedger.event.why'), hint: t('legal.taxLedger.event.whyHint'), required: true },
                ],
                said: t('legal.taxLedger.event.recorded'),
                send: (body) => api.recordEvent(entityId.value, { ...about(row), ...body }),
            };
        }, 'change'),

        takeBackChange: (event) => dialog.ask({
            about: event.reference,
            title: t('legal.taxLedger.event.takeBack'),
            action: t('legal.taxLedger.event.takeBack'),
            body: t(event.take_back_needs_approval ? 'legal.taxLedger.event.takeBackAsks' : 'legal.taxLedger.event.takeBackBody'),
            danger: true,
            fields: [why],
            said: t('legal.taxLedger.event.takenBack'),
            send: ({ reason }) => api.takeBackEvent(event.id, reason),
        }),

        askBack: () => dialog.ask(async () => ({
            title: t('legal.taxLedger.refund.record'),
            action: t('legal.shared.record'),
            body: t('legal.taxLedger.refund.body'),
            fields: [
                ...await whichTax(null),
                amount(t('legal.taxLedger.refund.amount')),
                { key: 'basis', type: 'long', label: t('legal.taxLedger.refund.basis'), hint: t('legal.taxLedger.refund.basisHint'), required: true },
            ],
            said: t('legal.taxLedger.refund.recorded'),
            send: (body) => api.claim(entityId.value, { ...about(null), ...body }),
        }), 'refund'),

        /** What became of a refund. Which boxes there are follows from what happened. */
        step(claim) {
            const next = (state) => claim.may_become.find((one) => one.state === state);

            return dialog.ask({
                title: t('legal.taxLedger.refund.step'),
                action: t('legal.shared.record'),
                fields: [
                    { key: 'state', type: 'choice', label: t('legal.taxLedger.refund.what'), options: claim.may_become.map((one) => ({ value: one.state, label: named(one) })), required: true },
                    { key: 'happened_on', type: 'date', label: t('legal.taxLedger.refund.on'), start: today(), required: true },
                    { key: 'amount', type: 'number', label: t('app.inCurrency', { label: t('legal.taxLedger.refund.stepAmount'), currency: claim.currency }), required: true, when: ({ state }) => next(state)?.needs_an_amount === true },
                    { key: 'reference', type: 'text', label: t('legal.taxLedger.pay.reference'), hint: t('legal.taxLedger.pay.referenceHint') },
                    paper(),
                    { key: 'note', type: 'long', label: t('legal.taxLedger.refund.stepNote'), hint: t('legal.taxLedger.refund.stepNoteHint') },
                ],
                said: t('legal.taxLedger.refund.stepped'),
                send: (body) => api.addStep(claim.id, body),
            });
        },

        nameEntry: (row) => dialog.ask({
            ...of(row),
            title: t('legal.taxLedger.entry.name'),
            action: t('app.save'),
            body: t('legal.taxLedger.entry.body'),
            fields: [
                // The one it may be, where the books hold one. Whoever names it says that it is.
                { key: 'number', type: 'text', label: t('legal.taxLedger.entry.number'), hint: t('legal.taxLedger.entry.numberHint'), start: row.entries_offered?.[0]?.number ?? '', required: true, wide: true },
                { key: 'share', type: 'number', label: t('app.inCurrency', { label: t('legal.taxLedger.entry.share'), currency: book.value.currency ?? '' }), hint: t('legal.taxLedger.entry.shareHint') },
                paper(),
            ],
            said: t('legal.taxLedger.entry.named'),
            send: (body) => api.nameEntry(entityId.value, { ...about(row), ...body }),
        }),

        proveEntry: (row) => dialog.ask({
            ...of(row),
            title: t('legal.taxLedger.entry.addPaper'),
            action: t('app.save'),
            fields: [{ ...paper(), hint: t('legal.shared.proof.search'), required: true }],
            said: t('legal.taxLedger.entry.paperAdded'),
            send: ({ document_id: document }) => api.proveEntry(row.in_books.id, document),
        }),

        forgetEntry: (row) => dialog.ask({
            ...of(row),
            title: t('legal.taxLedger.entry.forget'),
            action: t('legal.taxLedger.entry.forget'),
            body: t('legal.taxLedger.entry.forgetBody'),
            danger: true,
            fields: [why],
            said: t('legal.taxLedger.entry.forgotten'),
            send: ({ reason }) => api.forgetEntry(row.in_books.id, reason),
        }),
    };
}
