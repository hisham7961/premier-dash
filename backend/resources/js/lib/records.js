/*
 * Dated records as a page words them: who stands behind one, and for how long it holds.
 */
import { formatDate, formatDateRange } from './format.js';
import { today } from './legalRisk.js';

/** The word for who stands behind a record, as a key of `legal.shared`. */
export function provenanceOf({ is_confirmed: confirmed, provenance }) {
    if (confirmed) return 'confirmed';

    return provenance === 'ai_proposed' ? 'suggested' : 'stated';
}

export const provenanceTone = (record) => ({ confirmed: 'positive', suggested: 'info', stated: 'warning' })[provenanceOf(record)];

/** "Since 1 Jan 2025", "From" a day still to come, or the days it began and stopped. */
export function periodText({ effective_from: from, effective_to: to }, { t, locale }) {
    const language = locale.value ?? locale;

    return to ? formatDateRange(from, to, language) : t(`legal.shared.${from > today() ? 'starting' : 'since'}`, { on: formatDate(from, language) });
}
