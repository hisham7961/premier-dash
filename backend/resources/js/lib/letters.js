/*
 * The letters of the product, there before the first page is drawn.
 *
 * A page would be written again once they come, but a chart is a canvas: it keeps the letters it was drawn in. They are
 * files of the build and asked for in the head of the page, so this waits for next to nothing, and never for long.
 */
import { FACE } from './designTokens.js';

const AT_MOST = 1500;

/** Both scripts, or whatever has come when nobody should wait any longer. */
export function lettersCome(fonts = globalThis.document?.fonts, atMost = AT_MOST) {
    if (!fonts?.load) return Promise.resolve();

    return Promise.race([
        Promise.allSettled(['ا', '0'].map((letter) => fonts.load(`400 13px ${FACE}`, letter))),
        new Promise((done) => { setTimeout(done, atMost); }),
    ]);
}
