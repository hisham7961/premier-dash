/*
 * What a mandate of the strategy adviser says beside its duties, line by line: who answers for it, until when, its
 * limits, its quiet hours and who is reminded. The usual one, which nobody set, has only the last of these.
 */
import { asWritten } from '../lib/bilingual.js';
import { formatDate, formatDateTime, formatNumber } from '../lib/format.js';
import { inOneLine } from '../lib/legalDuty.js';
import { useI18n } from '../i18n/index.js';

export function useMandateFacts() {
    const { t, locale } = useI18n();
    const word = (key, values) => t(`strategy.cso.officer.mandate.${key}`, values);
    const by = (who, when) => (who ? word('decided', { who: asWritten(who), when: formatDateTime(when, locale.value) }) : null);

    /** `mandate` is null for the usual one. */
    return (terms, mandate) => [
        ...(mandate === null ? [] : [
            { key: 'responsible', label: word('responsible'), value: asWritten(mandate.responsible.name ?? ''), note: mandate.responsible.may_answer_for_it || !['proposed', 'in_force'].includes(mandate.state.key) ? null : word('responsibleGone') },
            { key: 'until', label: word('until'), value: mandate.until ? formatDate(mandate.until, locale.value) : word('untilOpen'), sentence: true },
        ]),
        ...Object.entries(terms.limits).map(([key, most]) => ({ key, label: word(`limits.${key}`), value: formatNumber(most, { locale: locale.value }) })),
        { key: 'quiet', label: word('quiet'), value: terms.quiet ? word('quietHours', terms.quiet) : word('neverQuiet'), sentence: true },
        { key: 'hears', label: word('hears'), value: mandate?.hears.length ? inOneLine(mandate.hears.map(({ name }) => asWritten(name)), locale.value) : word('administrators'), sentence: true },
        ...(mandate === null ? [] : [
            { key: 'proposed', label: word('proposedBy'), value: by(mandate.proposed_by, mandate.proposed_at), sentence: true },
            { key: 'approved', label: word('approved'), value: mandate.state.key === 'refused' ? null : by(mandate.decided_by, mandate.decided_at), sentence: true },
            { key: 'because', label: word('because'), value: asWritten(mandate.because ?? '') },
            { key: 'refused', label: word('refusedBy'), value: mandate.state.key === 'refused' ? by(mandate.decided_by, mandate.decided_at) : null, sentence: true },
            { key: 'refusedBecause', label: word('refusedBecause'), value: asWritten(mandate.refused_because ?? '') },
        ]),
    ];
}
