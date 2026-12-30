/*
 * What can be done with an entry of a tax register: recorded, approved by a second person, revised,
 * refused, taken back, or taken off again. Nothing counts before its approval is carried out.
 */
import { taxLedger as api } from '../../../api/endpoints.js';
import { useChoices } from '../../../composables/useChoices.js';
import { inLocale } from '../../../lib/bilingual.js';
import { formatDateRange } from '../../../lib/format.js';
import { choices as listed } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

/** What the server calls each register. */
export const REGISTERS = { credits: 'credits', provisions: 'provisions', results: 'period-results' };

/**
 * @param {{entity: import('vue').Ref, entityId: import('vue').Ref, register: import('vue').Ref, taxTypes: import('vue').Ref, abroad: import('vue').Ref}} of
 *   `abroad` is what the server says of tax paid in another country: `{ on: [], taxes: [] }`, what may
 *   have been taxed there and the taxes such a credit can come off
 */
export function useEntryActs(dialog, { entity, entityId, register, taxTypes, abroad }) {
    const { t, locale } = useI18n();
    const choices = useChoices();
    const at = () => REGISTERS[register.value];
    const step = (row, name, body) => api.step(at(), row.id, name, body);
    const word = (key) => t(`legal.taxEntry.${register.value}.${key}`);
    /** Which entry it is: its tax and where, over its days. */
    const about = (row) => ({
        about: [t(`legal.otherTax.tax.${row.tax_type}`), inLocale(row.jurisdiction, 'name', locale.value)].join(locale.value === 'ar' ? '، ' : ', '),
        note: formatDateRange(row.period.from, row.period.to, locale.value),
    });

    const income = (more) => ({ key: 'income_amount', type: 'number', label: word('incomeOf'), hint: word('incomeHint'), ...more });
    /** The figure and what it rests on, which a revision states anew. */
    const claim = () => [
        {
            key: register.value === 'results' ? 'result' : 'amount', type: 'money', currency: 'currency_code',
            startCurrency: entity.value?.functional_currency ?? '', label: word('amount'),
            hint: register.value === 'results' ? word('amountHint') : null, required: true,
        },
        ...(register.value === 'credits' ? [
            { key: 'eligibility', type: 'choice', label: word('eligibility'), options: listed(['eligible', 'uncertain', 'ineligible'], t, 'legal.taxEntry.credits.may'), required: true },
            { key: 'evidence_kind', type: 'text', label: word('evidence'), hint: word('evidenceHint') },
            { key: 'evidence_reference', type: 'text', label: word('evidenceReference') },
            choices.paper(entityId.value, { key: 'document_id', label: word('paper'), hint: word('paperHint') }),
        ] : []),
        { key: register.value === 'credits' ? 'eligibility_basis' : 'basis', type: 'bothLong', label: t('legal.taxEntry.basis'), required: true },
    ];
    /** Where the tax was paid, if that was in another country, on what, and out of how much. */
    const paidAbroad = async (places) => {
        const countries = places.filter(({ level }) => level === 'country');
        const may = (values) => abroad.value.taxes.includes(values.tax_type);
        const named = (values) => may(values) && Boolean(values.taxed_in_id);

        return countries.length === 0 ? [] : [
            await choices.place({ among: countries, key: 'taxed_in_id', label: word('paidIn'), hint: word('paidInHint'), when: may }),
            { key: 'taxed_on', type: 'choice', label: word('taxedOn'), options: listed(abroad.value.on, t, 'legal.taxEntry.credits.on'), required: true, when: named },
            income({ when: named }),
        ];
    };

    /** An act that has to be explained: `key` is what the server calls the reason. */
    const because = (row, name, { title, action, said, body = null, key = 'note', danger = true }) => dialog.ask({
        ...about(row), title: t(title), action: t(action), body: body && t(body), danger, said: t(said),
        fields: [{ key, type: 'long', label: t('legal.taxEntry.why'), hint: t('legal.taxEntry.whyHint'), required: true }],
        send: (reason) => step(row, name, reason),
    });
    const carryOut = (row, name, { action, body, said, danger = false }) => dialog.ask({
        ...about(row), title: t(action), action: t(action), body: t(body), danger, said: t(said),
        send: () => step(row, name, { approval_id: row.approval.id }),
    });

    return {
        propose: () => dialog.ask(async () => {
            const places = await choices.places();

            return {
                title: word('propose'),
                action: t('legal.shared.record'),
                body: t('legal.taxEntry.propose'),
                size: 'lg',
                fields: [
                    { key: 'tax_type', type: 'choice', label: t('legal.taxEntry.tax'), options: listed(taxTypes.value, t, 'legal.otherTax.tax'), required: true },
                    await choices.place({ among: places, label: t('legal.taxEntry.place'), start: entity.value?.jurisdiction_id ? String(entity.value.jurisdiction_id) : '', required: true }),
                    { key: 'period_from', type: 'date', label: t('legal.taxEntry.from'), required: true },
                    { key: 'period_to', type: 'date', label: t('legal.taxEntry.to'), required: true },
                    ...claim(),
                    ...(register.value === 'credits' ? await paidAbroad(places) : []),
                ],
                said: t('legal.taxEntry.proposed'),
                send: (body) => api.propose(entityId.value, at(), body),
            };
        }, 'propose'),

        revise: (row) => dialog.ask({
            ...about(row),
            title: t('legal.taxEntry.reviseTitle'),
            action: t('legal.shared.record'),
            body: t('legal.taxEntry.reviseBody'),
            size: 'lg',
            // Where it was paid stays as it is, like its period. What it was paid on may be corrected.
            fields: [...claim(), ...(row.taxed_in ? [income()] : [])],
            said: t('legal.taxEntry.revised'),
            send: (body) => api.revise(at(), row.id, body),
        }),

        askApproval: (row) => dialog.ask({
            ...about(row),
            title: t('legal.shared.askApproval'),
            action: t('legal.shared.ask'),
            body: t('legal.shared.askIntro'),
            said: t('legal.shared.asked'),
            send: () => step(row, 'approval'),
        }),
        approve: (row) => carryOut(row, 'approve', { action: 'legal.taxEntry.approve', body: 'legal.taxEntry.approveBody', said: 'legal.taxEntry.approved' }),
        reject: (row) => because(row, 'reject', { title: 'legal.taxEntry.rejectTitle', action: 'legal.taxEntry.reject', said: 'legal.taxEntry.rejected' }),
        withdraw: (row) => because(row, 'withdraw', { title: 'legal.taxEntry.withdrawTitle', action: 'legal.taxEntry.withdraw', said: 'legal.taxEntry.withdrawn' }),
        askRelease: (row) => because(row, 'release-approval', { title: 'legal.taxEntry.releaseTitle', action: 'legal.shared.ask', body: 'legal.taxEntry.releaseBody', said: 'legal.shared.asked', key: 'reason', danger: false }),
        release: (row) => carryOut(row, 'release', { action: 'legal.taxEntry.release', body: 'legal.taxEntry.releaseNow', said: 'legal.taxEntry.released', danger: true }),
    };
}
