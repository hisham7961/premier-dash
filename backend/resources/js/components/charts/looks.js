/*
 * How the things of one drawing are told apart: by hue, and by dash and mark as well, because a page may be printed.
 *
 * A colour is a matter (docs/design/CHARTS.md): violet sold and earned, azure money in hand, coral owed and late, orchid people,
 * teal in order, amber goods, sky the world outside, graphite the rest. Where the things of a drawing have no matter of their
 * own the hues are an order that never changes, measured for eyes that do not tell red from green. A mark runs through the
 * three steps of its hue. More than eight nobody tells apart; `lib/series.js` puts the rest together before that.
 */
import { shallowRef, triggerRef } from 'vue';
import { ORDER } from '../../lib/designTokens.js';

export const HUES = [...ORDER, 'graphite'];
const DASHES = ['none', '9 5', '2 5', '14 5 2 5', 'none', '9 5', '2 5', '14 5 2 5'];
const wrap = (position, length) => ((position % length) + length) % length;

/** What stands for the rest of a whole: a residue and not one more of the parts. */
export const REST = 'var(--text-3)';

export const hueAt = (position) => HUES[wrap(position, 8)];
/** The hue as one colour: a line, a key, a word's mark. */
export const hueOf = (position) => `var(--${hueAt(position)}-hue)`;
export const dashOf = (position) => DASHES[wrap(position, 8)];
/** A mark of its own for each line: round, square, on its corner, and the same three empty. */
export const markOf = (position) => ['round', 'square', 'corner', 'ring', 'frame', 'diamond'][wrap(position, 6)];

const NAMED = { in: 'azure', out: 'coral', third: 'violet', fourth: 'amber', critical: 'coral', good: 'teal', watch: 'amber', gold: 'amber', sand: 'amber', ember: 'coral', mute: 'graphite', 'text-3': 'graphite', body: 'graphite', now: 'lime', signal: 'lime' };
const ALL = [...HUES, 'lime', 'aqua', 'petrol'];

/** The hue a colour belongs to, or null: `teal`, `var(--teal-b)`, `var(--teal-hue)`, `var(--in)`. */
export function nameOf(colour) {
    if (!colour) return null;
    const [, name] = /^var\(--([a-z0-9-]+?)(?:-(?:[abc]|lit|hue|deep|ink))?\)$/.exec(colour) ?? [null, colour];
    const hue = NAMED[name] ?? name;

    return ALL.includes(hue) ? hue : null;
}

/** The ink of a small figure in the foot of a mark, where it is darkest (`--foot-…` of marks.css). */
export const footOf = (hue) => `var(--${`foot-${hue}`}, white)`;

/** The three steps a mark runs through, as a style: from the name of a hue, a colour that belongs to one, or any other colour. */
export function toneOf(colour) {
    if (!colour) return null;
    const hue = nameOf(colour);
    if (hue) return { '--a': `var(--${hue}-lit)`, '--b': `var(--${hue}-hue)`, '--c': `var(--${hue}-deep)`, '--foot': footOf(hue), '--ink-b': `var(--${hue}-on)` };

    return { '--a': `color-mix(in oklab, ${colour} 60%, white)`, '--b': colour, '--c': `color-mix(in oklab, ${colour} 70%, black)` };
}

/*
 * What a mark of a picture (SVG) is filled with besides its plain hue stands once in the document (`HueDefs.vue`): `hue-` from head to foot,
 * `run-` along the row, `fade-` that thins out, `hatch-` for what did not happen or is not known, `wave-` for what stands now. Only what a
 * drawing has asked for is there. All of them for all of the hues would be a tenth of what a page is made of, and styled again with each.
 */
const DEFINED = new Set(['violet', 'azure', 'coral', 'orchid', 'teal', 'aqua', 'amber', 'sky', 'petrol', 'graphite', 'lime', 'gold', 'sand', 'ember', 'mute']);
const definitions = [];
const named = new Set();
/** What `HueDefs.vue` writes: `{ id, way, hue }`. */
export const asked = shallowRef(definitions);

/** The fill of a mark in a hue, by its way: `fillOf('hatch', 'teal')`. */
export function fillOf(way, hue) {
    const id = `${way}-${hue}`;
    if (DEFINED.has(hue) && !named.has(id)) {
        named.add(id);
        definitions.push({ id, way, hue });
        triggerRef(asked);
    }

    return `url(#${id})`;
}

/**
 * What a mark is filled with where a small figure lies on it: the hue, and where the ink of that hue would be too faint on it the step beside it
 * (`--ground-…` of marks.css). Every one of them holds 4.5 to 1 with its `--{hue}-on` in both themes; marks.test.mjs measures it.
 */
export const groundOf = (colour) => { const hue = nameOf(colour) ?? 'graphite'; return `var(--${`ground-${hue}`}, var(--${hue}-hue))`; };
