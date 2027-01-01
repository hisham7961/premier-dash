/* A colleague as `GET people` and `GET colleagues/{user}` tell them, in the shapes the parts of the center read. */
import { formatDateTime } from '../format.js';
import { inLocale } from '../bilingual.js';
import { whoOf } from './staff.js';

/** Somebody with a part here, as the `who` the shared parts draw. */
export const whoIs = (one) => whoOf({ ...one.person, title: one.title ?? null, title_ar: one.title_ar ?? null, look: one.look, department: one.department, kind: 'person' });

/** How each standing is drawn. Said by the person, so none of them is an alarm. */
export const STANDING = { available: 'positive', busy: 'info', away: 'warning', off: 'neutral' };

/** What a colleague said of themselves, or null where they have not said. */
export function standingOf(one, t, locale) {
    if (!one.standing) return null;
    const until = one.standing_until && t('workforce.people.standing.until', { when: formatDateTime(one.standing_until, locale) });

    return { tone: STANDING[one.standing] ?? 'neutral', label: t(`workforce.people.standing.${one.standing}`), until: until || null };
}

export const partOf = (one, t) => t(`workforce.people.parts.${one.part}`);
export const nameOf = (one, locale) => inLocale(one, 'name', locale) ?? null;

/**
 * The people of an office as they work for each other: whoever has no manager among them begins a branch, those who work for them stand
 * in its `team`, and so on down. Branches with people under them come first. Nobody stands twice, whatever the names say of each other.
 */
export function branchesOf(people) {
    const byId = new Map(people.map((one) => [one.person?.id, one]));
    const above = (one) => (one.manager?.id !== one.person?.id ? byId.get(one.manager?.id) ?? null : null);
    const placed = new Set();
    const branch = (one) => {
        placed.add(one);

        return { one, team: people.filter((other) => !placed.has(other) && above(other) === one).map((other) => (placed.has(other) ? null : branch(other))).filter(Boolean) };
    };
    const roots = people.filter((one) => above(one) === null).map(branch);
    // Two who name each other have no beginning: the first of them is one.
    for (const one of people) if (!placed.has(one)) roots.push(branch(one));

    return [...roots.filter(({ team }) => team.length > 0), ...roots.filter(({ team }) => team.length === 0)];
}
