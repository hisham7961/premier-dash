/*
 * The library of skills as its pages read it: which state the server's reason is told as, and how the
 * list is narrowed. The whole library is one answer, so it is narrowed here and nothing is asked again.
 */
export const SHELVES = ['finance', 'trade', 'law', 'strategy', 'connected', 'work'];
export const EFFECTS = ['none', 'draft', 'task', 'notice'];

const TOLD = {
    something_is_missing: 'missing', not_permitted: 'refused', its_piece_is_not_there: 'elsewhere',
    waits_for_review: 'waiting', changed_since_review: 'waiting', did_not_pass: 'failed', skill_is_off: 'off',
};

/**
 * The state of `StateMark of="skill"` for a skill of an office (`ready`) or of the library (`on`). A reason
 * this client does not know is told as not known, and never as ready.
 */
export function standingOf({ ready, on, why }) {
    if (ready ?? on) return ready === undefined ? 'on' : 'ready';

    return TOLD[why] ?? 'unknown';
}

/** What a reader narrows by: what they could mend, what somebody else would have to give, and what is not on. */
export const STANDS = { ready: ['ready'], missing: ['missing', 'elsewhere', 'unknown'], refused: ['refused'], closed: ['waiting', 'failed', 'off'] };

export const standsAmong = (skill, stands) => !stands || (STANDS[stands] ?? []).includes(standingOf(skill));

/** Without marks and small letters, so that a word is found as it is typed. */
const plain = (text) => String(text ?? '').normalize('NFKD').replace(/[\u0300-\u036f\u064b-\u0652\u0640]/g, '').replace(/[أإآ]/g, 'ا').toLowerCase();

/** @param {{q?: string, shelf?: string, field?: string, leaves?: string}} by each left out where it is empty */
export function narrowed(skills, { q = '', shelf = '', field = '', leaves = '' }) {
    const words = plain(q).split(/\s+/).filter(Boolean);

    return skills.filter((one) => (!shelf || one.shelf === shelf)
        && (!field || one.departments.includes(field))
        && (!leaves || one.effect === leaves)
        && words.every((word) => [one.name, one.name_ar, one.purpose, one.purpose_ar].some((text) => plain(text).includes(word))));
}

/** The shelves in their order, each with what stands on it. One of a name this client does not know comes last. */
export const byShelf = (skills) => [...new Set([...SHELVES, ...skills.map(({ shelf }) => shelf)])]
    .map((key) => ({ key, skills: skills.filter(({ shelf }) => shelf === key) }))
    .filter(({ skills: held }) => held.length > 0);
