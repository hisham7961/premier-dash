/* A colleague as `GET people` and `GET colleagues/{user}` tell them, in the shapes the parts of the center read. */
import { formatDateTime } from '../format.js';
import { inLocale } from '../bilingual.js';
import { whoOf } from './staff.js';

/** Somebody with a part here, as the `who` the shared parts draw. */
export const whoIs = (one) => whoOf({ ...one.person, title: one.title ?? null, title_ar: one.title_ar ?? null, look: one.look, department: one.department, kind: 'person' });

/** How each standing is drawn. Said by the person, so none of them is an alarm. */
export const STANDING = { available: 'positive', busy: 'accent', away: 'warning', off: 'neutral' };

/** What a colleague said of themselves, or null where they have not said. */
export function standingOf(one, t, locale) {
    if (!one.standing) return null;
    const until = one.standing_until && t('workforce.people.standing.until', { when: formatDateTime(one.standing_until, locale) });

    return { tone: STANDING[one.standing] ?? 'neutral', label: t(`workforce.people.standing.${one.standing}`), until: until || null };
}

export const partOf = (one, t) => t(`workforce.people.parts.${one.part}`);
export const nameOf = (one, locale) => inLocale(one, 'name', locale) ?? null;
