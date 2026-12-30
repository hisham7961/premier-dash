/*
 * What may be done to one filing, each as the form it opens. The same act is offered beside what
 * it is about and, when it is the next thing to do, at the top of the page.
 */
import { filings as api } from '../api/endpoints.js';
import { answered } from '../lib/filings.js';
import { inLocale, inOneLine } from '../lib/bilingual.js';
import { useI18n } from '../i18n/index.js';

/** A field of a form, as the box that takes its answer. */
const BOXES = { money: 'number', number: 'number', date: 'date', text: 'text' };

/** @param {() => object} one the filing as last read */
export function useFilingActs(one) {
    const { t, locale } = useI18n();
    const word = (stage, act) => t(`legal.filing.signing.${act}${stage === 'review' ? 'Review' : 'Approval'}`);

    /** Which filing it is done to, under the name of the act: a signature says what it is under. */
    const its = () => inOneLine(['obligation', 'legal_entity', 'period'].map((key) => inLocale(one(), key, locale.value)), locale.value);

    return {
        word,

        fill() {
            const lines = answered(one());

            return {
                title: t('legal.filing.lines.fill'),
                action: t('app.save'),
                body: t('legal.filing.lines.fillBody'),
                fields: lines.map((line) => ({
                    key: line.key, type: BOXES[line.type] ?? 'text', required: line.required, wide: line.type === 'text',
                    label: inLocale(line, 'label', locale.value), hint: line.currency ?? null,
                })),
                held: Object.fromEntries(lines.map((line) => [line.key, line.value])),
                send: (answers) => api.answer(one().id, answers),
            };
        },

        ask: (stage) => ({
            title: word(stage, 'ask'),
            about: its(),
            action: word(stage, 'ask'),
            said: t('legal.filing.signing.askedSaid'),
            body: t(`legal.filing.signing.${stage}Asked`),
            send: () => api.ask(one().id, stage),
        }),

        sign: (stage) => ({
            title: word(stage, 'do'),
            about: its(),
            action: word(stage, 'do'),
            body: t(`legal.filing.signing.${stage}Body`),
            fields: [
                { key: 'qualification', type: 'text', label: t('legal.filing.signing.standing'), hint: t('legal.filing.signing.standingHint'), required: true, wide: true },
                { key: 'note', type: 'long', label: t('legal.filing.signing.note') },
            ],
            send: (body) => api.decide(one().id, stage, { decision: 'approve', seen_digest: one().waiting.digest, ...body }),
        }),

        sendBack: (stage) => ({
            title: t('legal.filing.signing.sendBack'),
            about: its(),
            action: t('legal.filing.signing.sendBack'),
            body: t('legal.filing.signing.sendBackBody'),
            fields: [{ key: 'note', type: 'long', label: t('legal.filing.signing.whyBack'), required: true }],
            send: (body) => api.decide(one().id, stage, { decision: 'refuse', seen_digest: one().waiting.digest, ...body }),
        }),
    };
}
