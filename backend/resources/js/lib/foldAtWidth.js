/**
 * The widths at which a bar folded, and whether there is more room now.
 *
 * A bar as wide as what is in it may be wider folded, with its chips, than open. So each width it was opened again at is kept as well
 * once it has fallen under itself there: otherwise it would unfold and fold again without end, and the page with it.
 *
 * All of it holds for what stood in the bar then. Where something else stands in it now, a stage less or a shorter name, it is tried anew.
 *
 * @returns {{ fold: (width: number, held?: string) => void, hasRoom: (width: number, held?: string) => boolean, stood: () => void }}
 *          `hasRoom` is asked while it is folded, and `stood` told once what was opened again holds in one line: what falls later is not held against it
 */
export function foldAtWidth() {
    const tooNarrow = new Map();
    const note = (held, width) => tooNarrow.set(held, Math.max(tooNarrow.get(held) ?? 0, width));
    let tried = null;

    return {
        fold(width, held) {
            note(held, width);
            if (tried) note(tried.held, tried.width);
            tried = null;
        },
        hasRoom(width, held) {
            if (width <= (tooNarrow.get(held) ?? 0)) return false;
            tried = { width, held };

            return true;
        },
        stood() {
            tried = null;
        },
    };
}
