/*
 * Keeping a figure whole when the sentence around it runs the other way.
 *
 * Arabic prose runs right to left and a figure runs left to right. Where the two meet, the
 * bidirectional algorithm decides where each character lands, and for a figure it decides
 * wrong: a European number that follows an Arabic letter is reclassified as an Arabic
 * number, which leaves the per-cent sign and the minus sign as neutrals that drift to the
 * far end of the run. "40.8%" is painted "%40.8"; "−300,000" is painted "300,000−", which
 * is not a typo so much as a different number.
 *
 * The fix is one pair of invisible characters — U+2066 LEFT-TO-RIGHT ISOLATE and U+2069 POP
 * DIRECTIONAL ISOLATE — around the whole figure. They say "this much is one left-to-right
 * thing", and both ends of it stay where they were written. It is the same pair the server
 * already puts around money in `App\Domain\Support\Figures::inline()`; this module is that
 * rule on the client, for the figures the server never sees — a chart's axis labels, a
 * tooltip, a table cell — and for prose that arrived without it.
 *
 * `direction: ltr; unicode-bidi: isolate` in CSS does the same job and is preferred wherever
 * the figure has an element of its own (see `MoneyText.vue`). A chart axis is painted into a
 * canvas by ECharts, where there is no element and no CSS, so there the characters are the
 * only tool there is.
 */

/** LEFT-TO-RIGHT ISOLATE. */
export const LRI = '\u2066';

/** POP DIRECTIONAL ISOLATE. */
export const PDI = '\u2069';

/*
 * Written as escapes, never as the characters themselves: an unbalanced isolate sitting in
 * a source file reorders the source when somebody reads it.
 */
const OPENERS = ['\u2066', '\u2067', '\u2068'];

/*
 * One figure: an optional sign, digits with whatever groups and separates them, an optional
 * per-cent sign, and an optional ISO currency code. It has to end on a digit or on one of
 * those two suffixes, or the full stop that ends the sentence is read as part of the number.
 */
const FIGURE = /[+\-−]?\d(?:[\d.,:\/–-]*\d)?(?:\s?%)?(?:\s[A-Z]{3})?/;

/* A word in Latin letters. With a digit in it, it is a reference such as "CR-1001", whose hyphen is no minus sign. */
const WORD = /[A-Za-z][A-Za-z\d]*(?:[-\/._][A-Za-z\d]+)*/;
/*
 * A name of several Latin words, or one that ends in an abbreviation: "Cedarline Medical Supplies Trading Company W.L.L.". Its
 * last full stop belongs to nobody in a line that runs the other way, and is painted before the name. A number alone ends the
 * name, for what follows a name in a sentence is as often an amount; a number with its measure ("Bright Serum 30 ml") is the size
 * of the thing named and stays in it, or the line shows "ml 30 Bright Serum". A currency code is no measure.
 * The short form of what a business is ("Cedarline Medical Supplies Co.") is written with its stop, which is no end of a sentence.
 * After "of" a number alone is a part of it too, as in "Box of 24".
 * A question asked in Latin letters keeps its mark: Arabic has one of its own, and this one would be painted at the far end.
 */
const PART = /[A-Za-z\d]*[A-Za-z][A-Za-z\d'’]*(?:[-\/._][A-Za-z\d]+)*/;
const SHORT = /(?:[A-Za-z]\.){2,}|(?<![A-Za-z\d])(?:Co|Ltd|Inc|Corp|Est|Bros|Pvt|Pte)\.(?![A-Za-z\d])/;
const SIZE = / \d[\d.,]*(?: \d[\d.,]*)* (?:[A-Za-z][a-z]+|[glmL])(?![A-Za-z])/;
const NAME = new RegExp(`(?:${SHORT.source}|(?<![A-Za-z\\d])[A-Za-z][A-Za-z\\d'’]*(?:[-\\/._][A-Za-z\\d]+)*(?:[?!]?[,:;]? (?:& )?(?:${SHORT.source}|${PART.source}|(?<= of )\\d+)|${SIZE.source})+[?!]?)`);
/* A whole address, or the beginning of one: its strokes and its colon stay on the side they were written on. */
const ADDRESS = /https?:\/\/(?:[^\s\u0590-\u08ff\u2066-\u2069«»"']*[A-Za-z\d\/])?/;
const WORD_OR_FIGURE = new RegExp(`${ADDRESS.source}|${WORD.source}|${FIGURE.source}`, 'g');
const NAME_WORD_OR_FIGURE = new RegExp(`${ADDRESS.source}|${NAME.source}|${WORD_OR_FIGURE.source}`, 'g');
const RUNS_THE_OTHER_WAY = /[\u0590-\u08ff]/;

/*
 * WORD JOINER, after a hyphen between two digits. A browser may end a line there, and it left
 * "2026-12-" on one line and "22" on the next.
 */
export const WJ = '\u2060';

const fence = (piece) => {
    if (piece.includes('://')) return LRI + piece + PDI;
    if (/^[A-Za-z]/.test(piece) && (piece.includes(' ') || piece.endsWith('.'))) return LRI + piece + PDI;
    if (/^[A-Za-z]/.test(piece)) return /\d/.test(piece) ? LRI + piece + PDI : piece;

    return LRI + piece.replace(/(\d)-(?=\d)/g, `$1-${WJ}`) + PDI;
};

/**
 * A figure, fenced off from the sentence around it.
 *
 * Idempotent: a figure the server already isolated is handed back untouched, so a value that
 * passes through both `Figures::inline()` and this one is wrapped once.
 *
 * @param {string|null|undefined} figure
 * @returns {string|null|undefined}
 */
export function isolate(figure) {
    if (typeof figure !== 'string' || figure === '') return figure;
    if (figure.startsWith(LRI) && figure.endsWith(PDI)) return figure;
    return LRI + figure + PDI;
}

/**
 * An amount and its currency code as one figure.
 *
 * The code goes after the amount — `463,332.392 KWD` — which is how the server writes it in
 * `Figures::money()` and how `MoneyText` paints it, in both languages. It is a unit, not a
 * word of the sentence, so it does not swap ends when the layout does.
 *
 * @param {string} amount   already formatted for the reader
 * @param {string|null} code
 * @returns {string}
 */
export function figure(amount, code) {
    return isolate(code ? `${amount} ${code}` : amount);
}

/**
 * Every bare figure in a sentence, and in an Arabic one every Latin name of several words, isolated; one that is already isolated is left alone.
 *
 * Used for prose composed somewhere else — a detector's finding, say — where the figures are
 * inside the string by the time the client sees it and there is no element to put CSS on.
 * Anything already inside an isolate is skipped rather than wrapped twice, because the
 * server isolates the money it writes and double-wrapping a figure is noise in a string that
 * a reader can select and copy.
 *
 * @param {string|null|undefined} text
 * @returns {string|null|undefined}
 */
export function isolateFigures(text) {
    if (typeof text !== 'string' || text === '') return text;

    const pieces = RUNS_THE_OTHER_WAY.test(text) ? NAME_WORD_OR_FIGURE : WORD_OR_FIGURE;
    let out = '';
    let plain = '';
    let depth = 0;
    let inside = '';

    for (const character of text) {
        if (OPENERS.includes(character)) {
            if (depth === 0) {
                out += plain.replace(pieces, fence);
                plain = '';
            }
            depth += 1;
            inside += character;
            continue;
        }

        if (character === PDI && depth > 0) {
            depth -= 1;
            inside += character;
            if (depth === 0) {
                // "30 of 31" in Arabic, fenced off as if it were one figure, is read from its wrong end: each figure in it stands by itself.
                out += inside.startsWith(LRI) && RUNS_THE_OTHER_WAY.test(inside) ? isolateFigures(inside.slice(1, -1)) : inside;
                inside = '';
            }
            continue;
        }

        if (depth === 0) plain += character;
        else inside += character;
    }

    // One that was opened and never closed is handed back as it came.
    out += inside;

    return out + plain.replace(pieces, fence);
}

const ARABIC_NAME = /[\u0600-\u06ff][\u0600-\u06ff'’]*(?:[ \d.,\-]*[\u0600-\u06ff][\u0600-\u06ff'’]*)*/g;

/**
 * A whole sentence in the reader's language, whatever script the names in it have and whichever of them it begins with. In a
 * line that runs to the right the Arabic names are set apart and not the words around them: fencing « has a new channel » would
 * leave two Arabic names with nothing but a space between them, and the line would read from its end.
 */
export function sentenceIn(text, locale) {
    if (typeof text !== 'string' || text === '') return text;
    if (locale === 'ar') return `\u200F${isolateFigures(text)}`;

    return `\u200E${RUNS_THE_OTHER_WAY.test(text) && !/[\u2066-\u2068]/.test(text) ? text.replace(ARABIC_NAME, (name) => `\u2067${name}${PDI}`) : text}`;
}
