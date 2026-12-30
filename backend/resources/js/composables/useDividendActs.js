/*
 * What a person may write down about a dividend that was declared: that an owner was paid, and that
 * an entry was a mistake. Neither pays anybody.
 */
import { entityRecord as api } from '../api/endpoints.js';
import { amountText } from '../lib/agreements.js';
import { isAvailable } from '../lib/metric.js';
import { ownerOf } from '../lib/dividendWords.js';
import { useEntityRecord } from './useEntityRecord.js';
import { useI18n } from '../i18n/index.js';

export function useDividendActs() {
    const { dialog, entityId, paper } = useEntityRecord();
    const { t, locale } = useI18n();

    /** An owner, and what is on record as still to come, so that nobody has to look it up on the page behind. */
    const choice = (owner) => ({
        value: String(owner.holding.id),
        label: isAvailable(owner.left)
            ? t('legal.dividend.payment.ownerLeft', { who: ownerOf(owner, { t }), amount: amountText({ ...owner.left, amount: owner.left.value }, locale.value) })
            : ownerOf(owner, { t }),
    });

    const writePayment = (act) => dialog.ask({
        title: t('legal.dividend.payment.add'), body: t('legal.dividend.payment.addBody'), action: t('app.save'), said: t('legal.dividend.payment.saved'),
        fields: [
            { key: 'holding_id', type: 'choice', label: t('legal.dividend.payment.to'), required: true, wide: true, options: act.dividend.owners.map(choice) },
            { key: 'paid_on', type: 'date', label: t('legal.dividend.payment.on'), required: true },
            { key: 'amount', type: 'number', label: t('legal.dividend.payment.reached', { currency: act.dividend.total.currency }), required: true },
            { key: 'tax_withheld', type: 'number', label: t('legal.dividend.payment.tax', { currency: act.dividend.total.currency }), hint: t('legal.dividend.payment.taxHint') },
            { key: 'reference', type: 'text', label: t('legal.dividend.payment.reference'), hint: t('legal.dividend.payment.referenceHint'), required: true },
            paper(),
        ],
        send: ({ holding_id: holding, evidence_document_id: file, ...sent }) => api.dividendPaid(entityId.value, act.id, {
            ...sent, holding_id: Number(holding), ...(file ? { evidence_document_id: Number(file) } : {}),
        }),
    });

    /** Kept under the decision it was written down for, which another may have replaced since. */
    const takeBackPayment = (payment, row) => dialog.ask({
        title: t('legal.dividend.payment.back'), about: row.name, note: row.about, body: t('legal.dividend.payment.backBody'), action: t('legal.dividend.payment.back'), danger: true,
        fields: [{ key: 'reason', type: 'long', label: t('legal.shared.why'), required: true }],
        send: (sent) => api.takeBackDividendPayment(entityId.value, payment.legal_governance_act_id, payment.id, sent),
    });

    return { dialog, writePayment, takeBackPayment };
}
