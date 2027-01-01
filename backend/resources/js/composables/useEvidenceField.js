/*
 * The field of a form that names what something rests on: evidence that is kept for the company already, found by
 * its words. `useEvidenceField()(known)` is the field, `idsOf(body.evidence_ids)` what is sent.
 */
import { dayOn } from '../lib/format.js';
import { daysOf, sentenceOf } from '../lib/strategy/words.js';
import { useI18n } from '../i18n/index.js';
import { useStrategyApi } from './useStrategyView.js';

export const evidenceOption = (one, locale) => ({
    value: one.id,
    label: sentenceOf(one.said, locale) ?? one.quote ?? sentenceOf(one.source, locale) ?? String(one.id),
    note: daysOf(one.happened_to ?? one.published_on ?? (one.observed_at ? dayOn(one.observed_at) : null), locale),
});

export const idsOf = (rows) => [...new Set((rows ?? []).map(({ id }) => Number(id)))];

export function useEvidenceField() {
    const { t, locale } = useI18n();
    const center = useStrategyApi();
    const word = (key) => t(`strategy.parts.evidence.choose.${key}`);

    return (known = []) => ({
        key: 'evidence_ids', type: 'rows', label: word('label'), hint: word('hint'), add: word('add'),
        of: [{
            key: 'id', type: 'pick', label: word('one'), options: known,
            search: async (words) => (await center.get('/plan-evidence', { words })).data.map((one) => evidenceOption(one, locale.value)),
        }],
    });
}
