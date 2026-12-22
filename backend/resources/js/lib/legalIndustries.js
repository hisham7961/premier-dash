/*
 * What a business does and what that asks of it, as both the page and its forms read the answer.
 */
import { formatList } from './format.js';
import { inLocale } from './bilingual.js';

export const STANDING_TONES = {
    licensed_and_carried_on: 'positive',
    no_licence_on_record: 'warning',
    licensed_only: 'neutral',
    not_confirmed: 'warning',
};

export const APPLICABILITY_TONES = { yes: 'info', unknown: 'warning', exempt: 'neutral', no: 'neutral' };

export const COVERAGE_TONES = { rules_approved: 'positive', rules_recorded_and_not_in_force: 'warning', no_rules_researched: 'neutral' };

/** Because of what it does, whatever it does, and the ones about something it has not recorded. */
export const GROUPS = ['brought_by_activity', 'regardless', 'asks_about_another_activity'];

/** Activity codes by their names, in a sentence. A code no list knows is shown as it is. */
export function activityNames(codes, listed, locale) {
    return formatList((codes ?? []).map((code) => {
        const known = listed.find((one) => one.code === code);

        return known ? inLocale(known, 'label', locale) : code;
    }), locale);
}

/** How many requirements stand each way: `{ brought, regardless, exempt, unknown }`. */
export function requirementCounts(requirements) {
    const held = { brought: 0, regardless: 0, exempt: 0, unknown: 0 };

    for (const { group, applicability } of requirements ?? []) {
        if (applicability === 'exempt' || applicability === 'unknown') held[applicability] += 1;
        else if (applicability === 'yes') held[group === 'brought_by_activity' ? 'brought' : 'regardless'] += 1;
    }

    return held;
}
