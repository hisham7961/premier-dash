/*
 * The form a statement about the company is written with, new or in the place of one that holds.
 */
import { heldOf, statementBody, statementFields } from '../lib/strategy/knowForms.js';
import { useI18n } from '../i18n/index.js';
import { useStrategyApi } from './useStrategyView.js';

/** @param {ReturnType<import('./useKnow.js').useKnow>} know */
export function useStatementForm(know) {
    const { t, locale } = useI18n();
    const api = useStrategyApi();
    const words = () => ({ t, locale: locale.value, optionsOf: know.optionsOf });
    /** The papers somebody brought, for a statement that is written in one of them. */
    const papers = async () => (await api.get('/papers')).data.map((one) => ({ id: one.id, title: one.title ?? one.file_name })).filter(({ title }) => title);

    /** Fields and sending, for a form on the page itself. */
    const about = ({ section = null, key = null, fact = null, held = [] } = {}) => ({
        fields: statementFields(words(), { section, key, papers: held }),
        send: (sent) => api.post('/facts', statementBody(sent, { ...(section ? { section } : {}), key, fact })),
    });

    return {
        about,
        papers,
        /** A description for `useDialog().ask`. */
        add: ({ section = null, key = null } = {}) => async () => ({
            title: t('strategy.know.form.addTitle'), action: t('strategy.know.form.add'), said: t('strategy.know.form.added'), size: 'lg', ...about({ section, key, held: await papers() }),
        }),
        correct: (fact) => async () => ({
            title: t('strategy.know.form.correctTitle'), action: t('strategy.know.form.correct'), said: t('strategy.know.form.corrected'), size: 'lg', body: t('strategy.know.form.correctBody'),
            ...about({ section: fact.section, key: fact.key, fact, held: await papers() }), held: heldOf(fact),
        }),
    };
}
