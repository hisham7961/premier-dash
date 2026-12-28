/*
 * Words inside a drawing. SVG turns no line by itself, and a name of ours is never cut off: it turns, or it stands where there is
 * room for it, or it is said by pointing and in the words for those who hear the page.
 */
import { wideAs } from '../charts/scale.js';

/**
 * A name over as many lines as it needs in this room.
 *
 * @param {string} name
 * @param {number} room in pixels
 * @param {{each?: number, most?: number}} options `each` is how wide a letter is
 * @returns {string[]|null} null where it does not fit, so that whoever draws it can leave it out whole
 */
export function turned(name, room, { each = 6.6, most = 2 } = {}) {
    const lines = [''];
    for (const word of String(name ?? '').split(/\s+/)) {
        const longer = lines[lines.length - 1] ? `${lines[lines.length - 1]} ${word}` : word;
        if (wideAs(longer, each) <= room) lines[lines.length - 1] = longer;
        else if (lines[lines.length - 1] && lines.length < most && wideAs(word, each) <= room) lines.push(word);
        else return null;
    }

    return lines;
}
