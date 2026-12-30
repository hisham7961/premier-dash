/*
 * Where an entity owes tax: the approved rules are asked, and an adviser's conclusion is recorded
 * once somebody with the authority has approved those very words.
 */
import { taxRegister as api } from '../../../api/endpoints.js';
import { useChoices } from '../../../composables/useChoices.js';
import { asWritten } from '../../../lib/bilingual.js';
import { PAYMENT_KINDS, conclusionText } from '../../../lib/crossBorder.js';
import { choices as listed } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

/** What is asked of a country. A treaty is asked about a supplier, from what was withheld. */
export const OF_A_COUNTRY = ['tax_residence', 'economic_nexus'];

export function useStandingActs(dialog, entity) {
    const { t } = useI18n();
    const choices = useChoices();
    const said = (answer, conclusion) => conclusionText(answer.question, conclusion, { t });

    return {
        ask: () => dialog.ask(async () => ({
            title: t('legal.taxRegister.standing.ask'),
            action: t('legal.crossBorder.answer.ask'),
            body: t('legal.taxRegister.standing.askBody'),
            fields: [
                { key: 'question', type: 'choice', label: t('legal.taxRegister.standing.question'), options: listed(OF_A_COUNTRY, t, 'legal.crossBorder.answer.question'), start: OF_A_COUNTRY[0], required: true },
                await choices.place({ required: true }),
            ],
            said: t('legal.crossBorder.answer.asked'),
            send: (body) => api.ask(entity.value, body),
        }), 'ask'),

        /** Whether a supplier may claim a treaty's rate, for what this bill was for and from its day. */
        askTreaty: ({ supplier, from, paid_for: paidFor, document }) => dialog.ask({
            title: t('legal.taxWork.withholding.ask'),
            about: from,
            action: t('legal.crossBorder.answer.ask'),
            body: t('legal.taxWork.withholding.askBody'),
            fields: [
                { key: 'payment_kind', type: 'choice', label: t('legal.taxWork.withholding.paymentKind'), options: listed(PAYMENT_KINDS, t, 'legal.crossBorder.payment'), start: paidFor?.key ?? '', required: true },
                { key: 'covers_from', type: 'date', label: t('legal.taxWork.withholding.from'), start: document.date, required: true },
            ],
            said: t('legal.crossBorder.answer.asked'),
            send: (body) => api.ask(entity.value, { question: 'treaty_entitlement', partner_id: supplier.id, ...body }),
        }),

        askConclusion: (answer) => dialog.ask({
            title: t('legal.crossBorder.presence.askConclusion'),
            body: t('legal.crossBorder.presence.askConclusionIntro'),
            action: t('legal.shared.ask'),
            fields: [
                {
                    key: 'conclusion', type: 'choice', label: t('legal.crossBorder.presence.conclusionLabel'), required: true, wide: true,
                    options: ['not_established', 'established'].map((value) => ({ value, label: said(answer, value) })),
                },
                { key: 'why', type: 'long', label: t('legal.crossBorder.presence.reasons'), required: true },
            ],
            send: (body) => api.askConclusion(entity.value, answer.id, body),
            said: t('legal.shared.asked'),
        }),

        /* The approval is for certain words, so those are recorded and nobody types them again. */
        conclude: (answer) => {
            const { id, asked } = answer.approval;

            return dialog.ask({
                title: t('legal.crossBorder.presence.conclude'),
                body: t('legal.crossBorder.presence.concludeIntro', { what: said(answer, asked.conclusion), why: asWritten(asked.why) }),
                action: t('legal.crossBorder.presence.conclude'),
                send: () => api.conclude(entity.value, answer.id, { ...asked, approval_id: id }),
            });
        },
    };
}
