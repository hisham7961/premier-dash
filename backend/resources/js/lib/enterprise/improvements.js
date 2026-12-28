/* What of an improvement brings it on, and how what came of it is coloured. A colour never stands without its word. */

export const OUTCOME_TONES = { won: 'positive', nothing: 'neutral', lost: 'danger' };

/** In the order of the road. The first of them that a reader may do now is the one to offer first. */
const ROAD = ['read_lesson', 'write_lesson', 'verify', 'carry_out', 'ask', 'recommend', 'find'];

/** @param {{stage: string, found: string|null, values: object[], may: string[]}|null} one */
export function nextOf(one) {
    if (one === null) return null;
    const isMeasured = one.values.some(({ kind, version }) => kind === 'measured' && version);
    if (one.stage === 'carried_out' && !isMeasured && one.may.includes('measure')) return 'measure';

    return ROAD.find((act) => one.may.includes(act) && !(act === 'recommend' && !one.found)) ?? null;
}
