/*
 * How something stands, as a block says it: `good`, `watch`, `act`, `unknown`, or nothing.
 *
 * A tone is always a shape and a word beside its colour.
 */
export const TONES = {
    good: { glyph: '✓', chip: 'positive' },
    watch: { glyph: '▲', chip: 'warning' },
    act: { glyph: '■', chip: 'danger' },
    unknown: { glyph: '?', chip: 'neutral' },
};

export const chipOf = (tone) => TONES[tone]?.chip ?? 'neutral';

/** How well a source carries an answer, as a tone. */
export const CARRIES = {
    verified: 'good', complete: 'good', partial: 'watch', stale: 'watch', estimated: 'watch', conflicting: 'act', unavailable: 'unknown',
};

/** The states of an answer that its reader has to know of before any figure on it. */
export const NOT_ALL = { partial: 'watch', stale: 'watch' };

/** How grave a finding is, in the words the guardians have for it. */
export const GRAVE = { critical: 'act', high: 'act', medium: 'watch', low: null, info: null };
