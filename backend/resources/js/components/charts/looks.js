/*
 * How the series of one drawing are told apart: by hue, and by dash and mark as well, because a page may be printed.
 *
 * Four hues of the tokens, and four more that are the same ones laid thinner over the ground. More than eight nobody
 * tells apart; `lib/series.js` puts the rest together before it comes to that. The colours are names of the
 * stylesheet, so a change of the theme changes them with everything else and nothing has to be drawn again.
 */
const HUES = ['--in', '--out', '--third', '--fourth'];
const DASHES = ['none', '7 4', '2 4', '12 4 2 4', 'none', '7 4', '2 4', '12 4 2 4'];

/** What stands for the rest of a whole: a residue and not one more of the parts. */
export const REST = 'var(--text-3)';

export const hueOf = (position) => {
    const at = ((position % 8) + 8) % 8;

    return at < 4 ? `var(${HUES[at]})` : `color-mix(in oklab, var(${HUES[at - 4]}) 52%, var(--behind))`;
};
export const dashOf = (position) => DASHES[((position % 8) + 8) % 8];
/** A mark of its own for each line: round, square, on its corner, and the same three empty. */
export const markOf = (position) => ['round', 'square', 'corner', 'ring', 'frame', 'diamond'][((position % 6) + 6) % 6];
