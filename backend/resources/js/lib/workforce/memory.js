/*
 * What the pages of the memory have in common. An item is told as the server tells it: which state it is in,
 * whether it is out of date and what may be done with it are never worked out here.
 */
import { asWritten, inLocale } from '../bilingual.js';

/** The layers an office keeps itself. A wish of a person and what is common have pages of their own. */
export const KEPT_LAYERS = ['company', 'work', 'employee'];
export const KINDS = ['fact', 'instruction', 'observation', 'inference', 'draft', 'correction', 'lesson'];
export const COMMON_KINDS = ['law', 'concept', 'observation', 'template'];
export const VISIBILITIES = ['office', 'department', 'close'];
export const CONFIDENCES = ['high', 'medium', 'low'];
export const STANDS = ['holds', 'coming', 'waiting', 'outdated', 'past', 'forgotten', 'all'];

/** A word of the memory, and the general one where the server names something newer than this client. */
export const wordOf = (t, group, key) => t(`workforce.memory.${group}.${key}`, {}, '') || t(`workforce.memory.${group}.other`);

/** Whose an item is: the whole company, a department or one employee, by name. */
export function placeOf(item, t, locale) {
    const its = { work: item.department, employee: item.employee }[item.layer];

    return its ? t(`workforce.memory.list.of.${item.layer}`, { name: asWritten(inLocale(its, 'name', locale)) }) : t(item.layer === 'company' ? 'workforce.memory.list.of.company' : `workforce.memory.layer.${item.layer}`);
}

/** What stands in the place of a title where the words are not told. */
export const calledOf = (item, t) => item.about ?? t(`workforce.memory.list.${item.withheld === 'forgotten' ? 'removed' : 'closed'}`);

/** What a reader has to know before relying on it, the one that matters most: it waits, was corrected, is out of date or reads like an order. Null where nothing stands between. */
export const whatStandsBetween = (item) => (item.state === 'proposed' ? 'waits' : item.replaced_by_id !== null ? 'replaced' : item.out_of_date ? 'late' : item.flags.length > 0 && !item.withheld ? 'flagged' : null);

/**
 * What is known in the order it was told, with what contradicts one another side by side.
 *
 * @param {Array<{key: string, says_otherwise: string[]}>} known
 * @returns {Array<{key: string, items: object[]}>} a group of one is something nothing speaks against
 */
export function besideWhatDisagrees(known) {
    const byKey = new Map(known.map((one) => [one.key, one]));
    const groups = [];

    for (const one of known) {
        if (!byKey.has(one.key)) continue;
        const items = [];
        const next = [one.key];

        while (next.length > 0) {
            const key = next.shift();
            const its = byKey.get(key);
            if (!its) continue;
            byKey.delete(key);
            items.push(its);
            next.push(...its.says_otherwise);
        }
        groups.push({ key: one.key, items });
    }

    return groups;
}
